<?php

/**
 * Finds and downloads the newest release of a theme or plugin from the GitHub repository it declares.
 *
 * @package LumoraFiction
 * @subpackage Package
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later
 * @link https://coding.unloved-heart.net/scripts/lumorafiction
 * @source https://github.com/intothisshadow/LumoraFiction
 * @since 1.6.0
 */

declare(strict_types=1);

namespace LumoraFiction\Core\Package;

use Closure;
use LumoraFiction\Core\Update\HttpTransport;
use LumoraFiction\Core\Update\ReleaseFeed;
use LumoraFiction\Core\Update\TokenAwareTransport;
use LumoraFiction\Core\Update\UpdateException;

/**
 * Nothing here installs anything: it only reports what is available and fetches a file for the normal package checks.
 * The ZIP is taken only from the declared repository's own release downloads over HTTPS (never from an address read out
 * of the release text), is size limited, and is checked against its published SHA-256 file when the release carries one.
 * The optional token is only ever sent to GitHub's API by the transport.
 */
final class GitHubPackageSource
{
    private const API_LIMIT_BYTES = 2 * 1024 * 1024;

    private const CHECKSUM_LIMIT_BYTES = 4096;

    private const NOTES_LIMIT = 20000;

    /**
     * @param Closure(): string $token the stored GitHub token, or an empty string
     */
    public function __construct(private readonly HttpTransport $http, private readonly Closure $token)
    {
    }

    /**
     * The "owner/name" in a declared source address such as https://github.com/owner/name, or null for anything that is
     * not exactly that. A header is data from a package, so it is only believed when it matches this shape.
     */
    public static function repositoryFrom(string $uri): ?string
    {
        if (preg_match('#^https://github\.com/([A-Za-z0-9][A-Za-z0-9_.-]{0,60}/[A-Za-z0-9_.-]{1,100}?)(?:\.git)?/?\z#', $uri, $match) !== 1) {
            return null;
        }

        return ReleaseFeed::isValidRepository($match[1]) ? $match[1] : null;
    }

    /**
     * @return array{version: string, name: string, notes: string, url: string, published: string, package_url: string, package_name: string, checksum_url: string}|null
     *         null when the repository has no suitable release
     * @throws UpdateException when GitHub cannot be reached or answers with something unusable
     */
    public function latest(string $repository, string $slug): ?array
    {
        if (!ReleaseFeed::isValidRepository($repository)) {
            throw new UpdateException('The repository address is not valid.');
        }

        $token = ($this->token)();
        $http = $token !== '' && $this->http instanceof TokenAwareTransport ? $this->http->withToken($token) : $this->http;
        $raw = $http->fetch('https://api.github.com/repos/' . $repository . '/releases/latest', self::API_LIMIT_BYTES);
        $release = json_decode($raw, true);

        if (!is_array($release)) {
            throw new UpdateException('GitHub answered with something this page cannot read.');
        }

        if (($release['draft'] ?? false) === true || ($release['prerelease'] ?? false) === true || !is_string($release['tag_name'] ?? null)) {
            return null;
        }

        if (preg_match('/^v?(\d+(?:\.\d+){1,3})\z/', $release['tag_name'], $match) !== 1) {
            return null;
        }

        $version = $match[1];
        $packageName = $slug . '-v' . $version . '.zip';
        $downloads = 'https://github.com/' . $repository . '/releases/download/';
        $package = '';
        $checksum = '';

        foreach (is_array($release['assets'] ?? null) ? $release['assets'] : [] as $asset) {
            $url = is_array($asset) && is_string($asset['browser_download_url'] ?? null) ? $asset['browser_download_url'] : '';

            // Only the repository's own release downloads count, whatever else the release lists.
            if ($url === '' || strncasecmp($url, $downloads, strlen($downloads)) !== 0) {
                continue;
            }

            if (($asset['name'] ?? '') === $packageName) {
                $package = $url;
            } elseif (($asset['name'] ?? '') === $packageName . '.sha256') {
                $checksum = $url;
            }
        }

        if ($package === '') {
            return null;
        }

        return [
            'version' => $version,
            'name' => is_string($release['name'] ?? null) && $release['name'] !== '' ? $release['name'] : $slug . ' ' . $version,
            'notes' => mb_substr(is_string($release['body'] ?? null) ? $release['body'] : '', 0, self::NOTES_LIMIT),
            'url' => is_string($release['html_url'] ?? null) && ReleaseFeed::isTrustedUrl($release['html_url']) ? $release['html_url'] : '',
            'published' => is_string($release['published_at'] ?? null) ? substr($release['published_at'], 0, 10) : '',
            'package_url' => $package,
            'package_name' => $packageName,
            'checksum_url' => $checksum,
        ];
    }

    /**
     * Downloads the release package to $destination. When the release publishes a checksum the file must match it,
     * and one that does not is thrown away.
     *
     * @param array{package_url: string, checksum_url: string} $release
     * @param string $repository the repository the release was found in; the address must still belong to it
     * @return bool whether the package was verified against a published checksum
     * @throws UpdateException
     */
    public function download(array $release, string $repository, string $destination): bool
    {
        $downloads = 'https://github.com/' . $repository . '/releases/download/';

        foreach ([$release['package_url'], $release['checksum_url']] as $url) {
            if ($url !== '' && (!ReleaseFeed::isTrustedUrl($url) || strncasecmp($url, $downloads, strlen($downloads)) !== 0)) {
                throw new UpdateException('The release points to a download address that is not on its own GitHub repository, so it was not used.');
            }
        }

        $expected = null;

        if ($release['checksum_url'] !== '') {
            $expected = ReleaseFeed::checksumIn($this->http->fetch($release['checksum_url'], self::CHECKSUM_LIMIT_BYTES));

            if ($expected === null) {
                throw new UpdateException('The release has a checksum file that cannot be read, so its package was not downloaded.');
            }
        }

        $this->http->download($release['package_url'], $destination, PackageArchive::MAX_ARCHIVE_BYTES);

        if ($expected !== null && !hash_equals($expected, (string) hash_file('sha256', $destination))) {
            unlink($destination);

            throw new UpdateException('The downloaded package does not match its published SHA-256 checksum, so it was thrown away. Try again; if it keeps happening, do not install it.');
        }

        return $expected !== null;
    }
}
