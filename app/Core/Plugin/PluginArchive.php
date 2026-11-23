<?php

/**
 * Opens an uploaded or downloaded plugin ZIP and checks it completely before anything is written to disk.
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

use LumoraFiction\Core\Package\PackageArchive;
use LumoraFiction\Core\Theme\ThemePackage;
use Throwable;
use ZipArchive;

/**
 * The size, name and structure checks are shared with themes in PackageArchive. What makes a complete plugin is one
 * folder named like its slug that holds {slug}.php with a readable header, requirements this site meets, and none of
 * the file types that only an attacker would put in a plugin.
 */
final class PluginArchive extends PackageArchive
{
    private const HEADER_BYTES = 8192;

    /** Programs and scripts a plugin has no reason to ship; PHP itself is of course allowed. */
    private const FORBIDDEN_EXTENSIONS = ['phar', 'exe', 'dll', 'so', 'dylib', 'sh', 'bat', 'cmd', 'com', 'scr', 'msi', 'jar', 'cgi', 'pl', 'py', 'bin'];

    public function __construct(
        private readonly string $appVersion,
        private readonly string $phpVersion = PHP_VERSION,
    ) {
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

    protected function refuseEntry(string $relative): void
    {
        $extension = strtolower(pathinfo($relative, PATHINFO_EXTENSION));

        if (in_array($extension, self::FORBIDDEN_EXTENSIONS, true)) {
            throw new PluginInstallException('That ZIP contains a file (' . basename($relative) . ') of a kind a plugin cannot include, so it was refused.');
        }
    }

    protected function finish(ZipArchive $zip, string $slug, array $inside, array $byPath, int $total): ThemePackage
    {
        $main = $slug . '.php';

        if (!isset($byPath[$main])) {
            throw new PluginInstallException('The plugin folder has no ' . $main . ' file, so it is not a complete plugin.');
        }

        $source = $zip->getFromIndex($byPath[$main]['index'], self::HEADER_BYTES);
        $header = $source === false ? null : PluginCatalog::parseHeader($source);

        if ($header === null) {
            throw new PluginInstallException($main . ' has no usable header. It must have a comment that gives a "Plugin Name:" and a "Version:" such as 1.0.0.');
        }

        $problems = (new PluginInfo($slug, $header['name'], $header['version'], '', '', '', $header['requires_php'], $header['requires_app']))
            ->unmetRequirements($this->phpVersion, $this->appVersion);

        if ($problems !== []) {
            throw new PluginInstallException('"' . $header['name'] . '" cannot be used on this site. ' . implode(' ', $problems));
        }

        return new ThemePackage($slug, $header['name'], $header['version'], $inside, $total);
    }
}
