<?php

/**
 * Reads the README a theme or plugin ships and turns it into HTML that is safe to print in the admin.
 *
 * @package LumoraFiction
 * @subpackage Package
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later
 * @link https://coding.unloved-heart.net/scripts/lumorafiction
 * @source https://github.com/intothisshadow/LumoraFiction
 * @since 1.9.0
 */

declare(strict_types=1);

namespace LumoraFiction\Core\Package;

use LumoraFiction\Core\Update\ReleaseNotes;

/**
 * A README comes with a third-party package, so it goes through the same Markdown parser and sanitiser as a release
 * body from GitHub. The file must really sit inside the package's own folder, so a link in a package cannot be used to
 * print the site's configuration or another file the web server can read.
 */
final class PackageReadme
{
    /** Enough for any manual; a larger file is cut rather than loaded whole onto a listing screen. */
    public const MAX_BYTES = 262144;

    /** In order of preference, lower case; the folder's own spelling may differ. */
    private const NAMES = ['readme.md', 'readme.txt', 'readme'];

    public function __construct(
        private readonly ReleaseNotes $renderer = new ReleaseNotes(),
    ) {
    }

    /**
     * @param int $headingLevel the level the README's top headings take, one below the heading of the panel holding it
     * @return array{html: string|null, text: string, truncated: bool}|null exactly one of html and text is filled;
     *                                                                      null when there is no README to show
     */
    public function read(string $folder, int $headingLevel): ?array
    {
        $path = $this->locate($folder);
        // Package folders come from slugs the catalogs have checked, and locate() keeps the file inside its folder.
        /** @psalm-suppress TaintedInput */
        $source =$path === null ? false : file_get_contents($path, false, null, 0, self::MAX_BYTES + 1);

        if ($path === null || $source === false) {
            return null;
        }

        $truncated = strlen($source) > self::MAX_BYTES;
        $source = mb_scrub(substr($source, 0, self::MAX_BYTES), 'UTF-8');
        $source = str_starts_with($source, "\xEF\xBB\xBF") ? substr($source, 3) : $source;

        if (trim($source) === '') {
            return null;
        }

        if (str_ends_with(strtolower($path), '.md')) {
            $html = $this->renderer->toHtml((string) preg_replace('/<!--.*?-->/s', '', $source));

            if ($html !== null) {
                return ['html' => $this->fitHeadings($this->keepAbsoluteLinks($html), $headingLevel), 'text' => '', 'truncated' => $truncated];
            }
        }

        return ['html' => null, 'text' => $source, 'truncated' => $truncated];
    }

    private function locate(string $folder): ?string
    {
        $root = $folder === '' ? false : realpath($folder);

        if ($root === false || !is_dir($root)) {
            return null;
        }

        $entries = [];

        // The folder comes from a slug the theme or plugin catalog has already checked.
        /** @psalm-suppress TaintedInput */
        foreach (scandir($root) ?: [] as $entry) {
            $entries[strtolower($entry)] ??= $entry;
        }

        foreach (self::NAMES as $name) {
            if (!isset($entries[$name])) {
                continue;
            }

            $path = realpath($root . DIRECTORY_SEPARATOR . $entries[$name]);

            if ($path !== false && str_starts_with($path, $root . DIRECTORY_SEPARATOR) && is_file($path) && is_readable($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * A relative link points at a file beside the README, which from an admin address leads nowhere, so only its words
     * are kept.
     */
    private function keepAbsoluteLinks(string $html): string
    {
        return (string) preg_replace_callback(
            '#<a\b([^>]*)>(.*?)</a>#s',
            static fn (array $m): string => preg_match('#\bhref="(?:https?:|mailto:)#i', $m[1]) === 1 ? $m[0] : $m[2],
            $html,
        );
    }

    /**
     * Moves the headings under the panel's own and closes any gap, so the page never skips a level.
     */
    private function fitHeadings(string $html, int $top): string
    {
        /** @var list<int> $open the source levels of the headings the current one sits under */
        $open = [];
        $level = $top;

        return (string) preg_replace_callback(
            '#<(/?)h([1-6])\b#',
            static function (array $m) use (&$open, &$level, $top): string {
                if ($m[1] === '') {
                    $source = (int) $m[2];

                    while ($open !== [] && end($open) >= $source) {
                        array_pop($open);
                    }

                    $level = min(6, $top + count($open));
                    $open[] = $source;
                }

                return '<' . $m[1] . 'h' . $level;
            },
            $html,
        );
    }
}
