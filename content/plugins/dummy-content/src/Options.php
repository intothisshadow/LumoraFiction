<?php

/**
 * What a Dummy Content run should make, validated from the form.
 *
 * @package LumoraFiction
 * @subpackage Plugins
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later
 * @link https://coding.unloved-heart.net/scripts/lumorafiction
 * @source https://github.com/intothisshadow/LumoraFiction
 * @since 0.1.0
 */

declare(strict_types=1);

namespace LumoraFiction\Plugins\DummyContent;

final class Options
{
    /** field => [label, default, minimum, maximum] */
    public const FIELDS = [
        'users' => ['Users', 20, 0, 5000],
        'fandoms' => ['Fandoms', 8, 0, 500],
        'tags' => ['Tags', 40, 0, 5000],
        'stories' => ['Stories', 50, 0, 100000],
        'max_chapters' => ['Most chapters in one story', 12, 1, 200],
        'words' => ['Average words per chapter', 400, 50, 3000],
        'bookmarks' => ['Bookmarks', 100, 0, 200000],
        'comments' => ['Comments', 0, 0, 200000],
        'news' => ['News posts', 0, 0, 5000],
        // As many as Corpus::PAGES names, because each name is made at most once.
        'pages' => ['Pages', 0, 0, 16],
        'kudos' => ['Kudos', 0, 0, 200000],
        'series' => ['Series', 0, 0, 5000],
        'collections' => ['Collections', 0, 0, 5000],
    ];

    /** Fields added after the first release: left empty (or missing from an older form), they mean "none". */
    private const OPTIONAL = ['comments', 'news', 'pages', 'kudos', 'series', 'collections'];

    public function __construct(
        public readonly int $users,
        public readonly int $fandoms,
        public readonly int $tags,
        public readonly int $stories,
        public readonly int $maxChapters,
        public readonly int $words,
        public readonly int $bookmarks,
        public readonly ?int $seed,
        public readonly int $comments = 0,
        public readonly int $news = 0,
        public readonly int $pages = 0,
        public readonly int $kudos = 0,
        public readonly int $series = 0,
        public readonly int $collections = 0,
    ) {
    }

    /**
     * @return array<string, int|string>
     */
    public static function defaults(): array
    {
        $values = [];

        foreach (self::FIELDS as $field => $definition) {
            $values[$field] = $definition[1];
        }

        return $values + ['seed' => ''];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{options: self|null, values: array<string, int|string>, errors: array<string, string>}
     */
    public static function fromInput(array $input): array
    {
        $values = [];
        $errors = [];

        foreach (self::FIELDS as $field => [$label, , $min, $max]) {
            $raw = trim((string) ($input[$field] ?? ''));

            if ($raw === '' && in_array($field, self::OPTIONAL, true)) {
                $raw = '0';
            }

            $values[$field] = $raw;

            if (preg_match('/^[0-9]{1,7}\z/', $raw) !== 1 || (int) $raw < $min || (int) $raw > $max) {
                $errors[$field] = $label . ' must be a whole number from ' . number_format($min) . ' to ' . number_format($max) . '.';
            }
        }

        $seed = trim((string) ($input['seed'] ?? ''));
        $values['seed'] = $seed;

        if ($seed !== '' && preg_match('/^[0-9]{1,9}\z/', $seed) !== 1) {
            $errors['seed'] = 'The seed must be a whole number, or empty for a different result every time.';
        }

        if ($errors !== []) {
            return ['options' => null, 'values' => $values, 'errors' => $errors];
        }

        return [
            'options' => new self(
                (int) $values['users'],
                (int) $values['fandoms'],
                (int) $values['tags'],
                (int) $values['stories'],
                (int) $values['max_chapters'],
                (int) $values['words'],
                (int) $values['bookmarks'],
                $seed === '' ? null : (int) $seed,
                (int) $values['comments'],
                (int) $values['news'],
                (int) $values['pages'],
                (int) $values['kudos'],
                (int) $values['series'],
                (int) $values['collections'],
            ),
            'values' => $values,
            'errors' => [],
        ];
    }
}
