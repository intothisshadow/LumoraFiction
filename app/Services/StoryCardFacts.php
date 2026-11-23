<?php

/**
 * What a list of story cards needs that the stories themselves do not hold, fetched for the whole page at once.
 *
 * @package LumoraFiction
 * @subpackage Services
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later
 * @link https://coding.unloved-heart.net/scripts/lumorafiction
 * @source https://github.com/intothisshadow/LumoraFiction
 * @since 1.0.0
 */

declare(strict_types=1);

namespace LumoraFiction\Services;

use LumoraFiction\Core\Configuration;
use LumoraFiction\Core\Http\PublicUrl;
use LumoraFiction\Models\Term;
use LumoraFiction\Models\TermType;

/**
 * Everything is read for the whole page at once, so a listing makes the same few queries however many cards it draws: the
 * chapter counts, the terms, and, while those features are on, the series and the public collections. Kinds the archive
 * mode has switched off are left out, as on the story page, and a series or collections feature that is switched off
 * shows nothing and runs no query.
 */
final class StoryCardFacts
{
    public function __construct(
        private readonly ChapterService $chapters,
        private readonly TaxonomyService $taxonomy,
        private readonly ?SeriesService $series = null,
        private readonly ?CollectionService $collections = null,
        private readonly ?Configuration $config = null,
    ) {
    }

    /**
     * @param list<int> $storyIds
     * @return array<int, array{chapters: int, terms: array<string, list<Term>>, groupings: array{series: array<string, string>, collections: list<array{title: string, url: string}>}}> story id => facts
     */
    public function for(array $storyIds): array
    {
        $counts = $this->chapters->countsForStories($storyIds);
        $terms = $this->taxonomy->termsForStories($storyIds);
        $enabled = array_map(static fn (TermType $type): string => $type->value, $this->taxonomy->enabledTypes());
        $places = $this->config !== null && $this->series !== null && GroupingSettings::seriesEnabled($this->config) ? $this->series->publicPlacesFor($storyIds) : [];
        $inCollections = $this->config !== null && $this->collections !== null && GroupingSettings::collectionsEnabled($this->config) ? $this->collections->publicFor($storyIds) : [];
        $facts = [];

        foreach ($storyIds as $id) {
            $place = $places[$id] ?? null;

            $facts[$id] = [
                'chapters' => $counts[$id]['published'] ?? 0,
                'terms' => array_filter($terms[$id] ?? [], static fn (string $kind): bool => in_array($kind, $enabled, true), ARRAY_FILTER_USE_KEY),
                'groupings' => [
                    // A series whose only public story is this one has nothing to say, so "Part 1 of 1" is never shown.
                    'series' => $place === null || $place['total'] < 2 ? [] : [
                        'title' => $place['title'],
                        'url' => PublicUrl::series($place['slug']),
                        'label' => 'Part ' . $place['position'] . ' of ' . $place['total'],
                    ],
                    'collections' => array_map(static fn (array $collection): array => ['title' => $collection['title'], 'url' => PublicUrl::collection($collection['slug'])], $inCollections[$id] ?? []),
                ],
            ];
        }

        return $facts;
    }
}
