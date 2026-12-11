<?php

/**
 * Reads a CSV or JSON file of classification terms into plain rows. It checks the file, not the names: those
 * rules belong to the taxonomy service.
 *
 * @package LumoraFiction
 * @subpackage Services
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later
 * @link https://coding.unloved-heart.net/scripts/lumorafiction
 * @source https://github.com/intothisshadow/LumoraFiction
 * @since 1.8.0
 */

declare(strict_types=1);

namespace LumoraFiction\Services;

use JsonException;
use LumoraFiction\Models\TermType;

final class TermImportFile
{
    public const FORMAT = 'lumora-fiction-terms';

    public const VERSION = 1;

    public const MAX_BYTES = 524288;

    public const MAX_ROWS = 2000;

    public const MAX_ALIASES = 20;

    /** The kinds a file may hold. Ratings, warnings and relationship categories come from the starter lists. */
    public const TYPES = [TermType::Tag, TermType::Fandom, TermType::Character, TermType::Relationship, TermType::Genre, TermType::Category];

    private const COLUMNS = ['name', 'description', 'aliases', 'parent'];

    /**
     * Anything that starts with a brace is read as JSON, everything else as CSV, whatever the file is called.
     *
     * @return list<array{line: int, name: string, description: string, parent: string, aliases: list<string>}>
     * @throws TaxonomyException
     */
    public static function read(string $contents): array
    {
        if (strlen($contents) > self::MAX_BYTES) {
            throw new TaxonomyException('That file is too large. The limit is ' . intdiv(self::MAX_BYTES, 1024) . ' KB.');
        }

        if (!mb_check_encoding($contents, 'UTF-8') || str_contains($contents, "\0")) {
            throw new TaxonomyException('The file is not UTF-8 text. Save it as UTF-8 and try again.');
        }

        // Spreadsheet programs put a byte order mark in front of UTF-8.
        $contents = str_starts_with($contents, "\xEF\xBB\xBF") ? substr($contents, 3) : $contents;

        if (trim($contents) === '') {
            throw new TaxonomyException('The file is empty.');
        }

        $rows = str_starts_with(ltrim($contents), '{') ? self::json($contents) : self::csv($contents);

        if ($rows === []) {
            throw new TaxonomyException('The file holds no terms.');
        }

        return $rows;
    }

    /**
     * @return list<array{line: int, name: string, description: string, parent: string, aliases: list<string>}>
     * @throws TaxonomyException
     */
    private static function json(string $contents): array
    {
        try {
            $data = json_decode($contents, true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new TaxonomyException('The file is not valid JSON.', previous: $exception);
        }

        if (!is_array($data) || ($data['format'] ?? null) !== self::FORMAT || !is_array($data['terms'] ?? null)) {
            throw new TaxonomyException('This is not a Lumora Fiction term file.');
        }

        if (($data['version'] ?? null) !== self::VERSION) {
            throw new TaxonomyException('This file uses a format version this site does not read.');
        }

        $rows = [];

        foreach (array_values($data['terms']) as $index => $term) {
            self::assertRowCount($index + 1);

            $term = is_array($term) ? $term : [];
            $aliases = $term['aliases'] ?? [];
            $rows[] = [
                'line' => $index + 1,
                'name' => is_string($term['name'] ?? null) ? $term['name'] : '',
                'description' => is_string($term['description'] ?? null) ? $term['description'] : '',
                'parent' => is_string($term['parent'] ?? null) ? trim($term['parent']) : '',
                'aliases' => self::aliases(is_array($aliases) ? $aliases : []),
            ];
        }

        return $rows;
    }

    /**
     * @return list<array{line: int, name: string, description: string, parent: string, aliases: list<string>}>
     * @throws TaxonomyException
     */
    private static function csv(string $contents): array
    {
        $stream = fopen('php://temp', 'r+b');

        if ($stream === false) {
            throw new TaxonomyException('The file could not be read.');
        }

        fwrite($stream, $contents);
        rewind($stream);

        $header = fgetcsv($stream, null, ',', '"', '');
        $header = array_map(static fn (?string $cell): string => strtolower(trim((string) $cell)), is_array($header) ? $header : []);

        // An unknown or repeated column is refused rather than ignored, so a misspelt heading cannot silently lose data.
        if (!in_array('name', $header, true) || array_diff($header, self::COLUMNS) !== [] || count(array_unique($header)) !== count($header)) {
            fclose($stream);

            throw new TaxonomyException('The first line of a CSV file must name its columns: name, and optionally description, aliases and parent.');
        }

        $rows = [];
        $line = 1;

        while (($cells = fgetcsv($stream, null, ',', '"', '')) !== false) {
            $line++;

            if (trim(implode('', array_map(strval(...), $cells))) === '') {
                continue;
            }

            self::assertRowCount(count($rows) + 1);

            $cell = static function (string $column) use ($header, $cells): string {
                $at = array_search($column, $header, true);

                return $at === false ? '' : (string) ($cells[$at] ?? '');
            };

            $rows[] = [
                'line' => $line,
                'name' => $cell('name'),
                'description' => $cell('description'),
                'parent' => trim($cell('parent')),
                'aliases' => self::aliases(explode('|', $cell('aliases'))),
            ];
        }

        fclose($stream);

        return $rows;
    }

    /**
     * @param array<mixed> $values
     * @return list<string>
     */
    private static function aliases(array $values): array
    {
        return array_values(array_filter($values, static fn (mixed $value): bool => is_string($value) && trim($value) !== ''));
    }

    /**
     * @throws TaxonomyException
     */
    private static function assertRowCount(int $count): void
    {
        if ($count > self::MAX_ROWS) {
            throw new TaxonomyException('The file holds too many terms. The limit is ' . self::MAX_ROWS . ' in one file.');
        }
    }
}
