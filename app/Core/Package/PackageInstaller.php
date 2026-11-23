<?php

/**
 * Puts an inspected package (a theme or a plugin) into its folder, replaces one, or removes one, without ever leaving a
 * half-written folder.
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

use LumoraFiction\Core\Theme\ThemePackage;
use Throwable;
use ZipArchive;

/**
 * Files are written into a hidden staging folder beside the others and only then renamed into place, so the catalog
 * (which ignores names that are not plain slugs) never sees a partial package. A replacement keeps the old folder until
 * the new one is in place and renames it back if the swap fails.
 */
abstract class PackageInstaller
{
    private const CHUNK = 65536;

    public function __construct(private readonly string $basePath)
    {
    }

    /** "theme" or "plugin", used in the sentences shown to the administrator. */
    abstract protected function noun(): string;

    abstract protected function validSlug(string $slug): bool;

    abstract protected function failure(string $message): Throwable;

    /**
     * Whether new folders can be created in the folder, which decides if installing and deleting can work.
     */
    public function isWritable(): bool
    {
        return is_dir($this->basePath) && is_writable($this->basePath);
    }

    protected function pathFor(string $slug): string
    {
        return rtrim($this->basePath, '/') . '/' . $slug;
    }

    /**
     * Writes a package that is not installed yet into its folder.
     *
     * @throws Throwable
     */
    protected function place(ZipArchive $zip, ThemePackage $package, string $destination): void
    {
        $staging = $this->stage($zip, $package);

        if (!$this->quietly(static fn (): bool => rename($staging, $destination))) {
            $this->removeTree($staging);

            throw $this->failure('The ' . $this->noun() . ' could not be moved into place. Nothing was installed.');
        }
    }

    /**
     * Replaces an installed folder with the package. The old folder is moved aside first and put back if the new one
     * cannot be moved in.
     *
     * @throws Throwable
     */
    protected function swapIn(ZipArchive $zip, ThemePackage $package, string $destination): void
    {
        $staging = $this->stage($zip, $package);
        $displaced = $this->hiddenName('replaced');

        if (!$this->quietly(static fn (): bool => rename($destination, $displaced))) {
            $this->removeTree($staging);

            throw $this->failure('The current ' . $this->noun() . ' files could not be moved aside, so nothing was changed.');
        }

        if (!$this->quietly(static fn (): bool => rename($staging, $destination))) {
            $restored = $this->quietly(static fn (): bool => rename($displaced, $destination));
            $this->removeTree($staging);

            throw $this->failure($restored
                ? 'The new files could not be moved into place. The ' . $this->noun() . ' was left as it was.'
                : 'The new files could not be moved into place and the old ones could not be put back. Check the ' . $this->noun() . 's folder.');
        }

        $this->removeTree($displaced);
    }

    /**
     * Removes a folder. A symbolic link in its place is unlinked and never followed, and a name that is not a plain
     * slug is refused so nothing outside the folder can be named.
     */
    public function delete(string $slug): bool
    {
        if (!$this->validSlug($slug)) {
            return false;
        }

        $path = $this->pathFor($slug);

        if (is_link($path)) {
            return unlink($path);
        }

        $parent = realpath($this->basePath);
        $real = realpath($path);

        if ($parent === false || $real === false || dirname($real) !== $parent || !is_dir($real)) {
            return false;
        }

        $this->removeTree($real);

        return !file_exists($real);
    }

    /**
     * Writes the package into a new hidden folder and returns its path. Anything that goes wrong removes it again.
     */
    private function stage(ZipArchive $zip, ThemePackage $package): string
    {
        $staging = $this->hiddenName('installing');
        $noun = $this->noun();

        try {
            if (!$this->quietly(static fn (): bool => mkdir($staging, 0755))) {
                throw $this->failure('The ' . $noun . 's folder cannot be written to, so nothing was installed.');
            }

            foreach ($package->entries as $entry) {
                $target = $staging . '/' . $entry['path'];

                if ($entry['directory']) {
                    if (!is_dir($target) && !$this->quietly(static fn (): bool => mkdir($target, 0755, true))) {
                        throw $this->failure('A folder in the ' . $noun . ' could not be created, so nothing was installed.');
                    }

                    continue;
                }

                $this->writeFile($zip, $entry, $target);
            }
        } catch (Throwable $exception) {
            $this->removeTree($staging);

            throw $exception;
        }

        return $staging;
    }

    /**
     * Copies one entry out of the ZIP, stopping if it turns out larger than the index said.
     *
     * @param array{index: int, path: string, directory: bool, size: int} $entry
     */
    private function writeFile(ZipArchive $zip, array $entry, string $target): void
    {
        $noun = $this->noun();
        $folder = dirname($target);

        if (!is_dir($folder) && !$this->quietly(static fn (): bool => mkdir($folder, 0755, true))) {
            throw $this->failure('A folder in the ' . $noun . ' could not be created, so nothing was installed.');
        }

        $source = $zip->getStreamIndex($entry['index']);
        // Mode "x" refuses to overwrite, so a name that repeats in a different case can never replace a file.
        $output = $source === false ? false : $this->quietly(static fn (): mixed => fopen($target, 'xb'));

        if ($source === false || $output === false) {
            throw $this->failure('A file in the ' . $noun . ' could not be unpacked, so nothing was installed.');
        }

        $written = 0;

        try {
            while (!feof($source)) {
                $chunk = fread($source, self::CHUNK);

                if ($chunk === false) {
                    throw $this->failure('A file in the ' . $noun . ' could not be read from the ZIP, so nothing was installed.');
                }

                $written += strlen($chunk);

                if ($written > $entry['size']) {
                    throw $this->failure('A file in that ZIP is larger than the ZIP says, so it was refused.');
                }

                if ($chunk !== '' && fwrite($output, $chunk) !== strlen($chunk)) {
                    throw $this->failure('The ' . $noun . ' could not be written to disk, so nothing was installed.');
                }
            }
        } finally {
            fclose($source);
            fclose($output);
        }

        $this->quietly(static fn (): bool => chmod($target, 0644));
    }

    /**
     * Runs one filesystem call with PHP's warning for a failure muted, so the caller can turn the false it returns
     * into a message. The previous handler is always put back.
     *
     * @template T
     * @param callable(): T $call
     * @return T|false
     */
    protected function quietly(callable $call): mixed
    {
        set_error_handler(static fn (): bool => true);

        try {
            return $call();
        } finally {
            restore_error_handler();
        }
    }

    /**
     * A sibling name the catalog ignores, because it starts with a dot and so is never a valid slug.
     */
    protected function hiddenName(string $purpose): string
    {
        return rtrim($this->basePath, '/') . '/.' . $purpose . '-' . bin2hex(random_bytes(6));
    }

    /**
     * Deletes a folder and everything in it. Links are unlinked, not followed, so a link planted inside a package
     * cannot make this reach outside it.
     */
    protected function removeTree(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            $this->quietly(static fn (): bool => unlink($path));

            return;
        }

        if (!is_dir($path)) {
            return;
        }

        foreach ($this->quietly(static fn (): array|false => scandir($path)) ?: [] as $item) {
            if ($item !== '.' && $item !== '..') {
                $this->removeTree($path . '/' . $item);
            }
        }

        $this->quietly(static fn (): bool => rmdir($path));
    }
}
