<?php

/**
 * Reads the Version: header of a plugin or theme, so a release's copy can be compared with the one on the site.
 *
 * @package LumoraFiction
 * @subpackage Update
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later
 * @link https://coding.unloved-heart.net/scripts/lumorafiction
 * @source https://github.com/intothisshadow/LumoraFiction
 * @since 1.6.0
 */

declare(strict_types=1);

namespace LumoraFiction\Core\Update;

use LumoraFiction\Core\Plugin\PluginCatalog;
use LumoraFiction\Core\Theme\ThemeCatalog;

final class PackageVersion
{
    /** The same amount the catalogs read, so both sides of a comparison see the same header. */
    public const HEADER_BYTES = 8192;

    /**
     * The file that carries the header of a package folder ("content/plugins/slug" or "content/themes/slug").
     */
    public static function headerFile(string $package): string
    {
        return str_starts_with($package, 'content/themes/') ? $package . '/style.css' : $package . '/' . basename($package) . '.php';
    }

    /**
     * Null when the text holds no usable header. The text is only read, never run.
     */
    public static function fromHeader(string $package, string $source): ?string
    {
        $header = str_starts_with($package, 'content/themes/') ? ThemeCatalog::parseHeader($source) : PluginCatalog::parseHeader($source);

        return $header['version'] ?? null;
    }
}
