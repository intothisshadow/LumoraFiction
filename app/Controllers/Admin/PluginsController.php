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
use LumoraFiction\Core\Plugin\PluginCatalog;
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

        return $this->view->render('plugins', [
            'plugins' => $this->plugins->listing(),
            'csrfToken' => Csrf::token('admin_plugins'),
            'activateAction' => AdminUrl::to(self::PATH . '/activate'),
            'deactivateAction' => AdminUrl::to(self::PATH . '/deactivate'),
            'bulkAction' => AdminUrl::to(self::PATH . '/bulk'),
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
