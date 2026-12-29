<?php

/**
 * Maintenance › Plugins: the installed plugins, turning them on and off.
 *
 * @package LumoraFiction
 * @subpackage Admin
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later
 * @link https://coding.unloved-heart.net/scripts/lumorafiction
 * @source https://github.com/intothisshadow/LumoraFiction
 * @since 0.1.0
 */

declare(strict_types=1);

namespace LumoraFiction\Controllers\Admin;

use LumoraFiction\Core\Admin\AdminUrl;
use LumoraFiction\Core\Admin\AdminView;
use LumoraFiction\Core\Admin\BulkResult;
use LumoraFiction\Core\Package\PackageArchive;
use LumoraFiction\Core\Package\PackageReadme;
use LumoraFiction\Core\Plugin\PluginCatalog;
use LumoraFiction\Core\Plugin\PluginInstallException;
use LumoraFiction\Core\Update\ReleaseNotes;
use LumoraFiction\Models\User;
use LumoraFiction\Core\Http\FlashMessages;
use LumoraFiction\Core\Http\Request;
use LumoraFiction\Core\Http\Response;
use LumoraFiction\Core\Security\Csrf;
use LumoraFiction\Models\Capability;
use LumoraFiction\Services\AuthService;
use LumoraFiction\Services\PluginManager;

final class PluginsController extends AdminController
{
    private const PATH = 'maintenance/plugins';

    public function __construct(
        AuthService $auth,
        AdminView $view,
        FlashMessages $flash,
        private readonly PluginManager $plugins,
    ) {
        parent::__construct($auth, $view, $flash);
    }

    /**
     * @param array<string, string> $params
     */
    public function index(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageSite, self::PATH);

        if ($user instanceof Response) {
            return $user;
        }

        $readmes = new PackageReadme();
        $plugins = array_map(
            // The panel sits under the row's <h2>.
            static fn (array $row): array => $row + ['readme' => $row['info'] === null ? null : $readmes->read(dirname($row['info']->mainFile), 3)],
            $this->plugins->listing(),
        );

        return $this->view->render('plugins', [
            'plugins' => $plugins,
            'csrfToken' => Csrf::token('admin_plugins'),
            'activateAction' => AdminUrl::to(self::PATH . '/activate'),
            'deactivateAction' => AdminUrl::to(self::PATH . '/deactivate'),
            'bulkAction' => AdminUrl::to(self::PATH . '/bulk'),
            'installAction' => AdminUrl::to(self::PATH . '/install'),
            'checkAction' => AdminUrl::to(self::PATH . '/check-updates'),
            'updateAction' => AdminUrl::to(self::PATH . '/update'),
            'canInstall' => $this->plugins->canInstall(),
            'updates' => $this->plugins->availableUpdates(),
            'maxUploadMegabytes' => intdiv(PackageArchive::MAX_ARCHIVE_BYTES, 1048576),
        ], $user, 'Plugins', self::PATH, $this->flash->pull($request->cookies));
    }

    /**
     * Turn on, turn off or delete the ticked plugins, one at a time. Deleting asks first, naming each plugin, because the
     * files cannot be brought back from here.
     *
     * @param array<string, string> $params
     */
    public function bulk(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageSite, self::PATH);

        if ($user instanceof Response) {
            return $user;
        }

        $back = AdminUrl::to(self::PATH);
        $action = (string) $request->input('bulk_action');
        $posted = $request->inputList('plugins');
        $slugs = array_values(array_unique(array_filter($posted, static fn (string $slug): bool => PluginCatalog::isValidSlug($slug))));
        $problem = null;

        if (!$this->validToken($request, 'admin_plugins')) {
            $problem = 'Your session expired, so nothing was changed. Please try again.';
        } elseif (!in_array($action, ['activate', 'deactivate', 'delete'], true)) {
            $problem = 'Choose what to do with the selected plugins.';
        } elseif (count($posted) > PluginManager::BULK_LIMIT) {
            $problem = 'Too many plugins were selected at once.';
        } elseif ($slugs === []) {
            $problem = 'Tick at least one plugin first.';
        }

        if ($problem !== null) {
            $this->flash->add('error', $problem);

            return Response::redirect($back, 303);
        }

        if ($action === 'delete' && $request->input('confirmed') !== '1') {
            return $this->confirmDelete($request, $user, $slugs, $back);
        }

        $outcome = $this->plugins->bulk($action, $slugs, $user, $request->ip());
        $result = new BulkResult();

        foreach ($outcome['done'] as $ignored) {
            $result->done();
        }

        foreach ($outcome['skipped'] as $reason) {
            $result->skip($reason);
        }

        $what = ['activate' => 'turned on', 'deactivate' => 'turned off', 'delete' => 'deleted'][$action];
        $this->flash->add($result->flashType(), $result->summary($what, 'plugin'));

        return Response::redirect($back, 303);
    }

    /**
     * Installs a plugin from an uploaded ZIP, or updates the installed one of the same name.
     *
     * @param array<string, string> $params
     */
    public function install(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageSite, self::PATH);

        if ($user instanceof Response) {
            return $user;
        }

        if ($request->post === [] && (int) ($request->server['CONTENT_LENGTH'] ?? 0) > 0) {
            $this->flash->add('error', 'That file is larger than this server accepts, so nothing was changed.');
        } elseif (!$this->validToken($request, 'admin_plugins')) {
            $this->flash->add('error', 'Your session expired, so nothing was changed. Please try again.');
        } else {
            $file = $request->upload('plugin_zip');

            try {
                if (!$this->plugins->canInstall()) {
                    throw new PluginInstallException('Plugins cannot be installed from here on this site. Copy the plugin folder into the plugins folder instead.');
                }

                if ($file === null || !$file->wasSent()) {
                    throw new PluginInstallException('Choose a ZIP file first.');
                }

                if ($file->problem() !== '') {
                    throw new PluginInstallException($file->problem());
                }

                $this->flash->add('success', $this->describe($this->plugins->installZip($file->path, $request->checked('allow_older'), $user, $request->ip())));
            } catch (PluginInstallException $exception) {
                $this->flash->add('error', $exception->getMessage() . ' Nothing was changed.');
            }
        }

        return Response::redirect(AdminUrl::to(self::PATH), 303);
    }

    /**
     * Asks GitHub about newer releases of the plugins that say where theirs come from. Nothing is installed.
     *
     * @param array<string, string> $params
     */
    public function checkUpdates(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageSite, self::PATH);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->validToken($request, 'admin_plugins')) {
            $this->flash->add('error', 'Your session expired, so nothing was changed. Please try again.');
        } else {
            $result = $this->plugins->checkForUpdates();

            foreach ($result['errors'] as $message) {
                $this->flash->add('warning', 'Could not check ' . $message);
            }

            if ($result['checked'] === 0) {
                $this->flash->add('info', 'No installed plugin says where its updates come from, so there was nothing to check.');
            } elseif ($result['updates'] !== []) {
                $this->flash->add('success', count($result['updates']) . ' ' . (count($result['updates']) === 1 ? 'update is' : 'updates are') . ' available. Press Update on the plugin to review it.');
            } elseif ($result['errors'] === []) {
                $this->flash->add('success', 'Every plugin that can be checked is up to date.');
            }
        }

        return Response::redirect(AdminUrl::to(self::PATH), 303);
    }

    /**
     * Updates one plugin from its GitHub release. The first post only shows what would change; the download happens after
     * the Administrator confirms.
     *
     * @param array<string, string> $params
     */
    public function updateFromGitHub(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageSite, self::PATH);

        if ($user instanceof Response) {
            return $user;
        }

        $back = AdminUrl::to(self::PATH);
        $slug = (string) $request->input('plugin');

        if (!$this->validToken($request, 'admin_plugins')) {
            $this->flash->add('error', 'Your session expired, so nothing was changed. Please try again.');

            return Response::redirect($back, 303);
        }

        $available = $this->plugins->availableUpdates()[$slug] ?? null;
        $info = $this->plugins->catalog()->find($slug);

        if ($available === null || $info === null) {
            $this->flash->add('error', 'There is no update waiting for that plugin. Check for updates first.');

            return Response::redirect($back, 303);
        }

        if ($request->input('confirmed') !== '1') {
            $notes = (new ReleaseNotes())->toHtml($available['notes'] ?? '');

            return $this->view->render('package-update', [
                'heading' => 'Update ' . $info->name . '?',
                'name' => $info->name,
                'installed' => $info->version,
                'available' => $available['version'] ?? '',
                'notesHtml' => $notes,
                'notesText' => $notes === null ? ($available['notes'] ?? '') : '',
                'releaseUrl' => $available['url'] ?? '',
                'note' => 'The plugin\'s files are replaced with the new release, which is downloaded from its GitHub repository and checked like an uploaded ZIP. Its saved settings and data are kept. If it is on, it stays on and starts with the new files on the next page. A plugin that cannot start is skipped and the reason is shown on the dashboard.',
                'bundled' => in_array($slug, PluginManager::BUNDLED, true),
                'csrfToken' => Csrf::token('admin_plugins'),
                'action' => AdminUrl::to(self::PATH . '/update'),
                'fields' => ['plugin' => $slug],
                'backUrl' => $back,
            ], $user, 'Update plugin', self::PATH, $this->flash->pull($request->cookies));
        }

        try {
            $this->flash->add('success', $this->describe($this->plugins->updateFromGitHub($slug, $user, $request->ip())));
        } catch (PluginInstallException $exception) {
            $this->flash->add('error', $exception->getMessage() . ' The plugin was left as it was.');
        }

        return Response::redirect($back, 303);
    }

    /**
     * @param array{slug: string, name: string, from: string|null, to: string, bundled: bool, wasActive: bool} $done
     */
    private function describe(array $done): string
    {
        if ($done['from'] === null) {
            return '"' . $done['name'] . '" version ' . $done['to'] . ' was installed. It is turned off until you turn it on.';
        }

        $text = $done['from'] === $done['to']
            ? '"' . $done['name'] . '" was reinstalled at version ' . $done['to'] . '. Its saved settings and data were kept.'
            : '"' . $done['name'] . '" was changed from version ' . $done['from'] . ' to ' . $done['to'] . '. Its saved settings and data were kept.';

        if ($done['wasActive']) {
            $text .= ' It stays on and starts with the new files on the next page.';
        }

        return $done['bundled'] ? $text . ' It comes with Lumora Fiction: updating the whole site keeps this copy only while its version is higher than the one that release ships.' : $text;
    }

    /**
     * @param list<string> $slugs
     */
    private function confirmDelete(Request $request, User $user, array $slugs, string $back): Response
    {
        $rows = [];
        $anyBundled = false;

        foreach ($this->plugins->listing() as $row) {
            if (in_array($row['slug'], $slugs, true) && !$row['active']) {
                $rows[] = ['slug' => $row['slug'], 'name' => $row['info']?->name ?? $row['slug'], 'bundled' => $row['bundled']];
                $anyBundled = $anyBundled || $row['bundled'];
            }
        }

        return $this->view->render('plugins-delete', [
            'rows' => $rows,
            'anyBundled' => $anyBundled,
            'csrfToken' => Csrf::token('admin_plugins'),
            'action' => AdminUrl::to(self::PATH . '/bulk'),
            'backUrl' => $back,
        ], $user, 'Delete plugins', self::PATH, $this->flash->pull($request->cookies));
    }

    /**
     * @param array<string, string> $params
     */
    public function activate(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageSite, self::PATH);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->validToken($request, 'admin_plugins')) {
            $this->flash->add('error', 'Your session expired, so nothing was changed. Please try again.');
        } else {
            $problem = $this->plugins->activate((string) $request->input('plugin'), $user, $request->ip());

            if ($problem === null) {
                $this->flash->add('success', 'The plugin was turned on.');
            } else {
                $this->flash->add('error', $problem);
            }
        }

        return Response::redirect(AdminUrl::to(self::PATH), 303);
    }

    /**
     * @param array<string, string> $params
     */
    public function deactivate(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageSite, self::PATH);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->validToken($request, 'admin_plugins')) {
            $this->flash->add('error', 'Your session expired, so nothing was changed. Please try again.');
        } elseif ($this->plugins->deactivate((string) $request->input('plugin'), $user, $request->ip())) {
            $this->flash->add('success', 'The plugin was turned off.');
        } else {
            $this->flash->add('error', 'That plugin is not turned on.');
        }

        return Response::redirect(AdminUrl::to(self::PATH), 303);
    }
}
