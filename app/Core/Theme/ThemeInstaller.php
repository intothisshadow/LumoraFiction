<?php

/**
 * Puts a theme into content/themes/, replaces one, or removes one, without ever leaving a half-written folder.
 *
 * @package LumoraFiction
 * @subpackage Theme
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later
 * @link https://coding.unloved-heart.net/scripts/lumorafiction
 * @source https://github.com/intothisshadow/LumoraFiction
 * @since 0.1.0
 */

declare(strict_types=1);

namespace LumoraFiction\Core\Theme;

use LumoraFiction\Core\Package\PackageInstaller;
use Throwable;

/**
 * Staging, the safe swap and link-safe removal are shared with plugins in PackageInstaller. What belongs to a theme
 * is checking the catalog: a name already installed is an update, and an update must be the same theme.
 */
final class ThemeInstaller extends PackageInstaller
{
    public function __construct(
        string $themesPath,
        private readonly ThemeArchive $archive,
        private readonly ThemeCatalog $catalog,
    ) {
        parent::__construct($themesPath);
    }

    protected function noun(): string
    {
        return 'theme';
    }

    protected function validSlug(string $slug): bool
    {
        return ThemeCatalog::isValidSlug($slug);
    }

    protected function failure(string $message): Throwable
    {
        return new ThemeInstallException($message);
    }

    /**
     * @throws ThemeInstallException
     */
    public function install(string $zipPath): ThemePackage
    {
        $zip = $this->archive->open($zipPath);

        try {
            $package = $this->archive->inspect($zip);
            $destination = $this->pathFor($package->slug);

            if (file_exists($destination) || is_link($destination) || $this->catalog->find($package->slug) !== null) {
                throw new ThemeInstallException('A theme named "' . $package->slug . '" is already installed. To replace it with a newer version, use Update from its Details instead.');
            }

            $this->place($zip, $package, $destination);

            return $package;
        } finally {
            $zip->close();
        }
    }

    /**
     * Replaces the files of an installed theme with those in the ZIP. The ZIP must hold the same folder name, and
     * must be newer unless the caller says an equal or older version is wanted.
     *
     * @return array{package: ThemePackage, from: string}
     *
     * @throws ThemeInstallException
     */
    public function replace(string $zipPath, string $slug, bool $allowSameOrOlder): array
    {
        $zip = $this->archive->open($zipPath);

        try {
            $package = $this->archive->inspect($zip);
            $destination = $this->pathFor($slug);
            $current = $this->catalog->find($slug);

            if (!ThemeCatalog::isValidSlug($slug) || $current === null || !is_dir($destination) || is_link($destination)) {
                throw new ThemeInstallException('That theme is not installed, so it cannot be updated.');
            }

            if ($package->slug !== $slug) {
                throw new ThemeInstallException('That ZIP holds the theme folder "' . $package->slug . '", not "' . $slug . '", so it is a different theme.');
            }

            if (!$allowSameOrOlder && version_compare($package->version, $current->version, '<=')) {
                throw new ThemeInstallException(
                    'The ZIP is version ' . $package->version . ', and version ' . $current->version . ' is installed. Tick the box to install it anyway.',
                );
            }

            $this->swapIn($zip, $package, $destination);

            return ['package' => $package, 'from' => $current->version];
        } finally {
            $zip->close();
        }
    }
}
