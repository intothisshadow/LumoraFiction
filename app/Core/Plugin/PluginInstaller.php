<?php

/**
 * Puts a plugin into content/plugins/ or replaces an installed one, without ever leaving a half-written folder.
 *
 * @package LumoraFiction
 * @subpackage Plugin
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later
 * @link https://coding.unloved-heart.net/scripts/lumorafiction
 * @source https://github.com/intothisshadow/LumoraFiction
 * @since 1.6.0
 */

declare(strict_types=1);

namespace LumoraFiction\Core\Plugin;

use LumoraFiction\Core\Package\PackageInstaller;
use LumoraFiction\Core\Theme\ThemePackage;
use Throwable;

/**
 * Staging, the safe swap and link-safe removal are shared with themes in PackageInstaller. A package can only ever
 * land inside the plugins folder, under a slug that passed the same pattern as an installed plugin's folder, so it can
 * never replace one of the application's own folders. An update keeps the plugin's saved settings and tables, because
 * only its files are swapped.
 */
final class PluginInstaller extends PackageInstaller
{
    public function __construct(
        string $pluginsPath,
        private readonly PluginArchive $archive,
        private readonly PluginCatalog $catalog,
    ) {
        parent::__construct($pluginsPath);
    }

    protected function noun(): string
    {
        return 'plugin';
    }

    protected function validSlug(string $slug): bool
    {
        return PluginCatalog::isValidSlug($slug);
    }

    protected function failure(string $message): Throwable
    {
        return new PluginInstallException($message);
    }

    /**
     * Reads a ZIP far enough to learn which plugin it holds, so the caller can prepare before it is applied.
     *
     * @throws PluginInstallException
     */
    public function peek(string $zipPath): ThemePackage
    {
        $zip = $this->archive->open($zipPath);

        try {
            return $this->archive->inspect($zip);
        } finally {
            $zip->close();
        }
    }

    /**
     * Installs the plugin, or replaces the installed one of the same name. A replacement must be newer unless the
     * caller says an equal or older version is wanted.
     *
     * @return array{package: ThemePackage, from: string|null} from is the version that was replaced, or null for a new install
     *
     * @throws PluginInstallException
     */
    public function apply(string $zipPath, bool $allowSameOrOlder): array
    {
        $zip = $this->archive->open($zipPath);

        try {
            $package = $this->archive->inspect($zip);
            $destination = $this->pathFor($package->slug);
            $current = $this->catalog->find($package->slug);

            if ($current === null) {
                if (file_exists($destination) || is_link($destination)) {
                    throw new PluginInstallException('A folder named "' . $package->slug . '" is already in the plugins folder but is not a working plugin. Remove it first.');
                }

                $this->place($zip, $package, $destination);

                return ['package' => $package, 'from' => null];
            }

            if (!is_dir($destination) || is_link($destination)) {
                throw new PluginInstallException('That plugin cannot be updated because its folder is not an ordinary folder.');
            }

            if (!$allowSameOrOlder && version_compare($package->version, $current->version, '<=')) {
                throw new PluginInstallException('The ZIP is version ' . $package->version . ', and version ' . $current->version . ' is installed. Tick the box to install it anyway.');
            }

            $this->swapIn($zip, $package, $destination);

            return ['package' => $package, 'from' => $current->version];
        } finally {
            $zip->close();
        }
    }
}
