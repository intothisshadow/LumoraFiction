<?php

/**
 * Opens an uploaded theme ZIP and checks it completely before anything is written to disk.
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

use LumoraFiction\Core\Package\PackageArchive;
use Throwable;
use ZipArchive;

/**
 * The size, name and structure checks are shared with plugin packages in PackageArchive. What makes a complete theme
 * (an index.php, and a style.css whose header names a version this site can run) is decided here.
 */
final class ThemeArchive extends PackageArchive
{
    private const HEADER_BYTES = 8192;

    public function __construct(
        private readonly string $appVersion,
        private readonly string $phpVersion = PHP_VERSION,
    ) {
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

    protected function finish(ZipArchive $zip, string $slug, array $inside, array $byPath, int $total): ThemePackage
    {
        foreach (['index.php', 'style.css'] as $required) {
            if (!isset($byPath[$required])) {
                throw new ThemeInstallException('The theme folder has no ' . $required . ' file, so it is not a complete theme.');
            }
        }

        $css = $zip->getFromIndex($byPath['style.css']['index'], self::HEADER_BYTES);
        $header = $css === false ? null : ThemeCatalog::parseHeader($css);

        if ($header === null) {
            throw new ThemeInstallException('style.css has no usable header. It must start with a comment that gives a "Version:" such as 1.0.0.');
        }

        $name = $header['name'] !== '' ? $header['name'] : $slug;

        $problems = (new ThemeInfo($slug, $name, $header['version'], '', '', '', false, $header['requires_php'], $header['requires_app']))
            ->unmetRequirements($this->phpVersion, $this->appVersion);

        if ($problems !== []) {
            throw new ThemeInstallException('"' . $name . '" cannot be used on this site. ' . implode(' ', $problems));
        }

        return new ThemePackage($slug, $name, $header['version'], $inside, $total);
    }
}
