<?php

/**
 * Which plugins are active, loading them, and turning them on and off.
 *
 * @package LumoraFiction
 * @subpackage Services
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later
 * @link https://coding.unloved-heart.net/scripts/lumorafiction
 * @source https://github.com/intothisshadow/LumoraFiction
 * @since 0.1.0
 */

declare(strict_types=1);

namespace LumoraFiction\Services;

use LumoraFiction\Core\Configuration;
use LumoraFiction\Core\Errors\ErrorHandler;
use LumoraFiction\Core\Hooks\HookManager;
use LumoraFiction\Core\Package\GitHubPackageSource;
use LumoraFiction\Core\Plugin\PluginCatalog;
use LumoraFiction\Core\Plugin\PluginInstaller;
use LumoraFiction\Core\Plugin\PluginInstallException;
use LumoraFiction\Core\Update\UpdateException;
use LumoraFiction\Core\Plugin\PluginInfo;
use LumoraFiction\Core\Plugin\PluginLoadFailure;
use LumoraFiction\Core\Plugin\PluginLoader;
use LumoraFiction\Models\User;
use Throwable;

/**
 * A plugin that fails to load stays in the active list, so a fix to its files brings it back on the next request,
 * but it is skipped, noted once in the error log and the audit log, and kept in a failure list the dashboard reads.
 * Writing the notes only when the message changes keeps a broken plugin from filling the log on every page view.
 */
final class PluginManager
{
    public const DEFAULTS = ['plugins.active' => [], 'plugins.failures' => [], 'plugins.updates' => []];

    /** The plugins that ship with the application, which a full update puts back if one is deleted. */
    public const BUNDLED = ['dummy-content', 'efiction-importer', 'sweep', 'visitor-stats'];

    /** The most plugins one request handles; a request naming more was not made by the screen. */
    public const BULK_LIMIT = 50;

    public function __construct(
        private readonly Configuration $config,
        private readonly PluginCatalog $catalog,
        private readonly PluginLoader $loader,
        private readonly AuditLogService $audit,
        private readonly HookManager $hooks,
        private readonly ErrorHandler $errors,
        private readonly string $appVersion,
        private readonly ?PluginInstaller $installer = null,
        private readonly ?GitHubPackageSource $source = null,
    ) {
    }

    /** Whether ZIPs can be installed and updated at all, which needs the plugins folder to be writable. */
    public function canInstall(): bool
    {
        return $this->installer !== null && $this->installer->isWritable() && $this->config->get('plugin_uploads', true) !== false;
    }

    /**
     * Installs a plugin from a ZIP, or updates the installed one of the same name. A new plugin is left off. A plugin that
     * was on is switched off while its files are swapped and put back exactly as it was; its new code is not run in this
     * request (the old copy may already be loaded, and loading the same code twice would redeclare it), so it starts on
     * the next page, and one that cannot start is skipped with its reason like any plugin that breaks.
     *
     * @return array{slug: string, name: string, from: string|null, to: string, bundled: bool, wasActive: bool}
     * @throws PluginInstallException
     */
    public function installZip(string $zipPath, bool $reinstall, User $actor, string $ipAddress): array
    {
        if ($this->installer === null || $this->config->get('plugin_uploads', true) === false) {
            throw new PluginInstallException('Installing plugins is switched off on this site.');
        }

        $package = $this->installer->peek($zipPath);
        $before = $this->activeSlugs();
        $wasActive = in_array($package->slug, $before, true);

        if ($wasActive) {
            $this->config->setSetting('plugins.active', array_values(array_diff($before, [$package->slug])));
        }

        try {
            $result = $this->installer->apply($zipPath, $reinstall);
        } finally {
            if ($wasActive) {
                $this->config->setSetting('plugins.active', $before);
            }
        }

        $this->forget($package->slug);
        $updated = $result['from'] !== null;
        $this->audit->record($actor->id, $updated ? 'plugin.update' : 'plugin.install', 'plugin', $package->slug, ['version' => $package->version, 'from' => $result['from']], $ipAddress);
        $this->hooks->doAction($updated ? 'plugin_updated' : 'plugin_installed', $package->slug);

        return [
            'slug' => $package->slug,
            'name' => $package->name,
            'from' => $result['from'],
            'to' => $package->version,
            'bundled' => in_array($package->slug, self::BUNDLED, true),
            'wasActive' => $wasActive,
        ];
    }

    /**
     * Asks GitHub whether the plugins that declare a repository have a newer release. Called only when an Administrator
     * presses the button, and never installs anything. A failure is kept as a plain message for that plugin.
     *
     * @return array{updates: array<string, array<string, string>>, errors: array<string, string>, checked: int}
     */
    public function checkForUpdates(): array
    {
        $updates = [];
        $errors = [];
        $checked = 0;

        if ($this->source === null) {
            return ['updates' => [], 'errors' => [], 'checked' => 0];
        }

        foreach ($this->catalog->installed() as $slug => $info) {
            $repository = GitHubPackageSource::repositoryFrom($info->updateUri);

            if ($repository === null) {
                continue;
            }

            $checked++;

            try {
                $release = $this->source->latest($repository, $slug);
            } catch (UpdateException $exception) {
                $errors[$slug] = $info->name . ': ' . $exception->getMessage();

                continue;
            }

            if ($release !== null && version_compare($release['version'], $info->version, '>')) {
                $updates[$slug] = ['version' => $release['version'], 'notes' => $release['notes'], 'url' => $release['url'], 'published' => $release['published']];
            }
        }

        $this->config->setSetting('plugins.updates', $updates);

        return ['updates' => $updates, 'errors' => $errors, 'checked' => $checked];
    }

    /**
     * The newer versions the last check found, by slug, for the cards. Only a slug that is still installed and still
     * older is kept, so a stale answer never offers an update that has been applied.
     *
     * @return array<string, array<string, string>>
     */
    public function availableUpdates(): array
    {
        $stored = $this->config->setting('plugins.updates', []);
        $found = [];

        foreach (is_array($stored) ? $stored : [] as $slug => $release) {
            $info = is_string($slug) && is_array($release) && is_string($release['version'] ?? null) ? $this->catalog->find($slug) : null;

            if ($info !== null && version_compare($release['version'], $info->version, '>')) {
                $found[$slug] = array_map('strval', array_intersect_key($release, array_flip(['version', 'notes', 'url', 'published'])));
            }
        }

        return $found;
    }

    /**
     * Downloads the release GitHub offers now for a plugin and installs it through the same checks as an upload. The
     * release is looked up again here, so what is installed is what GitHub serves now from the declared repository, never
     * an address remembered from an earlier check.
     *
     * @return array{slug: string, name: string, from: string|null, to: string, bundled: bool, wasActive: bool}
     * @throws PluginInstallException
     */
    public function updateFromGitHub(string $slug, User $actor, string $ipAddress): array
    {
        $info = PluginCatalog::isValidSlug($slug) ? $this->catalog->find($slug) : null;
        $repository = $info === null ? null : GitHubPackageSource::repositoryFrom($info->updateUri);

        if ($this->source === null || $info === null || $repository === null) {
            throw new PluginInstallException('That plugin does not say where its updates come from.');
        }

        $file = tempnam(sys_get_temp_dir(), 'lfplugin');

        if ($file === false) {
            throw new PluginInstallException('A temporary file could not be made, so nothing was downloaded.');
        }

        try {
            $release = $this->source->latest($repository, $slug);

            if ($release === null || version_compare($release['version'], $info->version, '<=')) {
                throw new PluginInstallException('There is no newer version of this plugin on GitHub.');
            }

            $this->source->download($release, $repository, $file);
            $package = $this->installer?->peek($file);

            // A ZIP for some other plugin must never replace this one.
            if ($package === null || $package->slug !== $slug) {
                throw new PluginInstallException('The downloaded package is not this plugin, so it was not installed.');
            }

            return $this->installZip($file, false, $actor, $ipAddress);
        } catch (UpdateException $exception) {
            throw new PluginInstallException($exception->getMessage(), 0, $exception);
        } finally {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    /**
     * @return list<string> the slugs an administrator has turned on
     */
    public function activeSlugs(): array
    {
        $stored = $this->config->setting('plugins.active', []);
        $slugs = [];

        // A hand-edited setting must not be able to name anything but a plain slug.
        foreach (is_array($stored) ? $stored : [] as $slug) {
            if (is_string($slug) && PluginCatalog::isValidSlug($slug) && !in_array($slug, $slugs, true)) {
                $slugs[] = $slug;
            }
        }

        return $slugs;
    }

    /**
     * @return array<string, string> slug => why it was skipped on its last load
     */
    public function failures(): array
    {
        $stored = $this->config->setting('plugins.failures', []);
        $failures = [];

        foreach (is_array($stored) ? $stored : [] as $slug => $message) {
            if (is_string($slug) && is_string($message) && PluginCatalog::isValidSlug($slug)) {
                $failures[$slug] = $message;
            }
        }

        return $failures;
    }

    public function catalog(): PluginCatalog
    {
        return $this->catalog;
    }

    /**
     * Runs every active plugin. Called once while the application starts.
     */
    public function loadActive(): void
    {
        $failures = $this->failures();
        $changed = false;

        foreach ($this->activeSlugs() as $slug) {
            $failure = $this->loader->load($slug);

            if ($failure === null) {
                if (isset($failures[$slug])) {
                    unset($failures[$slug]);
                    $changed = true;
                }

                continue;
            }

            if (($failures[$slug] ?? null) !== $failure->message) {
                $failures[$slug] = $failure->message;
                $changed = true;
                $this->noteFailure($slug, $failure);
            }
        }

        if ($changed) {
            $this->saveFailures($failures);
        }
    }

    /**
     * Turns a plugin on. The plugin is run once first, so one that cannot start is refused instead of being
     * switched on and skipped. Returns a message safe to show, or null when it is now active.
     */
    public function activate(string $slug, User $actor, string $ipAddress): ?string
    {
        $info = $this->catalog->find($slug);

        if ($info === null) {
            return 'That plugin is not available.';
        }

        if (in_array($slug, $this->activeSlugs(), true)) {
            return null;
        }

        $failure = $this->loader->load($slug);

        if ($failure !== null) {
            if ($failure->exception !== null) {
                $this->errors->report($failure->exception);
            }

            return 'The plugin was not turned on: ' . $failure->message;
        }

        $this->config->setSetting('plugins.active', [...$this->activeSlugs(), $slug]);
        $this->forget($slug);
        $this->audit->record($actor->id, 'plugin.activate', 'plugin', $slug, ['version' => $info->version], $ipAddress);

        $this->hooks->doAction('plugin_activated', $slug);

        return null;
    }

    /**
     * Turns a plugin off, also when its folder has gone, so a stale entry can always be cleared. Returns false when
     * it was not active.
     */
    public function deactivate(string $slug, User $actor, string $ipAddress): bool
    {
        $active = $this->activeSlugs();

        if (!in_array($slug, $active, true)) {
            return false;
        }

        $this->config->setSetting('plugins.active', array_values(array_diff($active, [$slug])));
        $this->forget($slug);
        $this->audit->record($actor->id, 'plugin.deactivate', 'plugin', $slug, [], $ipAddress);

        $this->hooks->doAction('plugin_deactivated', $slug);

        return true;
    }

    /**
     * Deletes an inactive plugin's folder. Its saved settings and any tables it made stay in the database, so installing
     * it again finds them. A link inside the folder is removed as a link and never followed, and nothing outside the
     * plugins folder can be reached because the slug is checked and the folder's real path must sit inside it.
     * Returns a message safe to show when it could not be done, or null when it has gone.
     */
    public function delete(string $slug, User $actor, string $ipAddress): ?string
    {
        if (!PluginCatalog::isValidSlug($slug)) {
            return 'That plugin is not available.';
        }

        if (in_array($slug, $this->activeSlugs(), true)) {
            return 'Turn it off before deleting it.';
        }

        $root = realpath($this->catalog->path());
        $folder = realpath(rtrim($this->catalog->path(), '/') . '/' . $slug);

        if ($root === false || $folder === false || !str_starts_with($folder, $root . DIRECTORY_SEPARATOR) || is_link(rtrim($this->catalog->path(), '/') . '/' . $slug)) {
            return 'That plugin is not available.';
        }

        $version = $this->catalog->find($slug)?->version ?? '';
        $this->removeTree($folder);

        if (file_exists($folder)) {
            return 'The plugin\'s files could not all be removed. Check that the web server may write to the plugins folder.';
        }

        $this->forget($slug);
        $this->audit->record($actor->id, 'plugin.delete', 'plugin', $slug, ['version' => $version], $ipAddress);
        $this->hooks->doAction('plugin_deleted', $slug);

        return null;
    }

    /**
     * Applies one action to several plugins, one at a time, so a plugin that cannot be changed is skipped with its reason
     * and never stops the rest.
     *
     * @param list<string> $slugs
     * @param string $action activate, deactivate or delete
     * @return array{done: list<string>, skipped: array<string, string>} slug => reason for each one skipped
     */
    public function bulk(string $action, array $slugs, User $actor, string $ipAddress): array
    {
        $done = [];
        $skipped = [];

        foreach (array_slice(array_values(array_unique($slugs)), 0, self::BULK_LIMIT) as $slug) {
            $name = $this->catalog->find($slug)?->name ?? $slug;

            if ($action === 'activate') {
                $info = $this->catalog->find($slug);
                $problems = $info?->unmetRequirements(PHP_VERSION, $this->appVersion) ?? [];
                $problem = $problems !== [] ? implode(' ', $problems) : (in_array($slug, $this->activeSlugs(), true) ? 'It is already on.' : $this->activate($slug, $actor, $ipAddress));
            } elseif ($action === 'deactivate') {
                $problem = $this->deactivate($slug, $actor, $ipAddress) ? null : 'It is not on.';
            } elseif ($action === 'delete') {
                $problem = $this->delete($slug, $actor, $ipAddress);
            } else {
                $problem = 'That action is not available.';
            }

            if ($problem === null) {
                $done[] = $slug;
            } else {
                $skipped[$slug] = $name . ': ' . $problem;
            }
        }

        return ['done' => $done, 'skipped' => $skipped];
    }

    /**
     * Every plugin the screen should show: the installed ones, and any active one whose folder is gone.
     *
     * @return list<array{slug: string, info: PluginInfo|null, active: bool, failure: string, problems: list<string>, manage: string, bundled: bool}>
     */
    public function listing(): array
    {
        $installed = $this->catalog->installed();
        $active = $this->activeSlugs();
        $failures = $this->failures();
        $rows = [];

        foreach ($installed as $slug => $info) {
            $isActive = in_array($slug, $active, true);
            $rows[] = [
                'slug' => $slug,
                'info' => $info,
                'active' => $isActive,
                'failure' => $failures[$slug] ?? '',
                'problems' => $info->unmetRequirements(PHP_VERSION, $this->appVersion),
                // The screen is only linked while the plugin runs, because an inactive plugin has registered no route.
                'manage' => $isActive && ($failures[$slug] ?? '') === '' ? $info->adminPage : '',
                'bundled' => in_array($slug, self::BUNDLED, true),
            ];
        }

        foreach ($active as $slug) {
            if (!isset($installed[$slug])) {
                $rows[] = ['slug' => $slug, 'info' => null, 'active' => true, 'failure' => $failures[$slug] ?? '', 'problems' => [], 'manage' => '', 'bundled' => in_array($slug, self::BUNDLED, true)];
            }
        }

        return $rows;
    }

    /**
     * A failure to write the notes must not take the site down on top of the plugin that already failed.
     */
    private function noteFailure(string $slug, PluginLoadFailure $failure): void
    {
        try {
            if ($failure->exception !== null) {
                $this->errors->report($failure->exception);
            }

            $this->audit->record(null, 'plugin.load_failed', 'plugin', $slug, ['message' => $failure->message]);
        } catch (Throwable $exception) {
            $this->errors->report($exception);
        }
    }

    /** Links are unlinked, not followed, so a link planted inside a plugin cannot make this reach outside it. */
    private function removeTree(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            if (!unlink($path)) {
                $this->errors->report(new \RuntimeException('A plugin file could not be removed.'));
            }

            return;
        }

        if (!is_dir($path)) {
            return;
        }

        foreach (scandir($path) ?: [] as $item) {
            if ($item !== '.' && $item !== '..') {
                $this->removeTree($path . '/' . $item);
            }
        }

        if (!rmdir($path)) {
            $this->errors->report(new \RuntimeException('A plugin folder could not be removed.'));
        }
    }

    private function forget(string $slug): void
    {
        $failures = $this->failures();

        if (isset($failures[$slug])) {
            unset($failures[$slug]);
            $this->saveFailures($failures);
        }
    }

    /**
     * @param array<string, string> $failures
     */
    private function saveFailures(array $failures): void
    {
        try {
            $this->config->setSetting('plugins.failures', $failures);
        } catch (Throwable $exception) {
            $this->errors->report($exception);
        }
    }
}
