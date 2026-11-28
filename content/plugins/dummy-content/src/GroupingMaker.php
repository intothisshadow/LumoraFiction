<?php

/**
 * Makes placeholder series and collections out of generated users and stories.
 *
 * @package LumoraFiction
 * @subpackage Plugins
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later
 * @link https://coding.unloved-heart.net/scripts/lumorafiction
 * @source https://github.com/intothisshadow/LumoraFiction
 * @since 1.6.0
 */

declare(strict_types=1);

namespace LumoraFiction\Plugins\DummyContent;

use LumoraFiction\Core\Configuration;
use LumoraFiction\Core\Database\Database;
use LumoraFiction\Helpers\Slug;
use LumoraFiction\Models\WorkStatus;
use LumoraFiction\Services\CollectionService;
use LumoraFiction\Services\GroupingSettings;
use RuntimeException;

/**
 * Rows follow the two services' rules: a series holds its own author's stories, a story is in one series at most, and a
 * collection takes someone else's story only while it is public and open. The first few of a run are fixed in kind, so
 * even a small run shows each case a screen has.
 */
final class GroupingMaker
{
    private const STORY_LIMIT = 50000;

    public function __construct(
        private readonly Database $database,
        private readonly Rows $rows,
        private readonly Tracker $tracker,
        private readonly ?Configuration $config = null,
    ) {
    }

    /**
     * The first series holds a story visitors cannot see, when there is one, and the second has a single part.
     *
     * @return int series made
     */
    public function makeSeries(int $wanted, string $run, Corpus $corpus): int
    {
        if ($wanted === 0 || ($this->config !== null && !GroupingSettings::seriesEnabled($this->config))) {
            return 0;
        }

        $byOwner = [];
        $hidden = [];

        foreach ($this->database->fetchAll(
            "SELECT s.id, s.owner_id, s.publication_state FROM {prefix}stories s
             JOIN {prefix}dummy_content_items t ON t.kind = 'story' AND t.item_id = s.id
             JOIN {prefix}dummy_content_items o ON o.kind = 'user' AND o.item_id = s.owner_id
             JOIN {prefix}users u ON u.id = s.owner_id AND u.role = 'author'
             WHERE s.trashed_at IS NULL AND NOT EXISTS (SELECT 1 FROM {prefix}series_stories ss WHERE ss.story_id = s.id)
             ORDER BY s.id LIMIT " . self::STORY_LIMIT,
        ) as $row) {
            $byOwner[(int) $row['owner_id']][] = (int) $row['id'];

            if ((string) $row['publication_state'] !== 'published') {
                $hidden[(int) $row['id']] = true;
            }
        }

        $plans = [];

        for ($n = 1; $n <= $wanted && $byOwner !== []; $n++) {
            $single = $n === 2 || ($n > 2 && $corpus->chance(15));
            $several = array_keys(array_filter($byOwner, static fn (array $ids): bool => count($ids) >= 2));
            $withHidden = $n !== 1 ? [] : array_values(array_filter($several, static fn (int $owner): bool => array_filter($byOwner[$owner], static fn (int $id): bool => isset($hidden[$id])) !== []));
            $owner = $corpus->pick(match (true) {
                $withHidden !== [] => $withHidden,
                !$single && $several !== [] => $several,
                default => array_keys($byOwner),
            });
            $size = min(count($byOwner[$owner]), $single ? 1 : $corpus->between(2, 6));
            $parts = [];

            if ($withHidden !== []) {
                $parts[] = $corpus->pick(array_values(array_filter($byOwner[$owner], static fn (int $id): bool => isset($hidden[$id]))));
                $byOwner[$owner] = array_values(array_diff($byOwner[$owner], $parts));
            }

            while (count($parts) < $size) {
                $index = $corpus->between(0, count($byOwner[$owner]) - 1);
                $parts[] = $byOwner[$owner][$index];
                array_splice($byOwner[$owner], $index, 1);
            }

            if ($byOwner[$owner] === []) {
                unset($byOwner[$owner]);
            }

            // Written order: the oldest story is part one.
            sort($parts);
            $title = $corpus->seriesTitle();
            $made = date('Y-m-d H:i:s', time() - $corpus->between(0, 365 * 86400));
            $plans[$this->temporarySlug($run, $n, $title)] = [
                'row' => [$owner, $title, $this->temporarySlug($run, $n, $title), $corpus->summary(), $corpus->pick(WorkStatus::cases())->value, $made, $made],
                'parts' => $parts,
            ];
        }

        $ids = $this->store('series', ['owner_id', 'title', 'slug', 'summary', 'work_status', 'created_at', 'updated_at'], $plans, $run);
        $links = [];

        foreach ($ids as $slug => $id) {
            foreach ($plans[$slug]['parts'] as $index => $story) {
                $links[] = [$id, $story, $index + 1];
            }
        }

        $this->rows->insert('series_stories', ['series_id', 'story_id', 'position'], $links);
        $this->tracker->record(Tracker::KIND_SERIES, array_values($ids), $run);

        return count($ids);
    }

    /**
     * The first collection is open with stories both accepted and waiting, the second closed with its curator's own,
     * and the third empty.
     *
     * @return array{collections: int, memberships: int, waiting: int}
     */
    public function makeCollections(int $wanted, string $run, Corpus $corpus): array
    {
        $result = ['collections' => 0, 'memberships' => 0, 'waiting' => 0];

        // Generated accounts are only authors and readers, so they may start one only where authors may.
        if ($wanted === 0 || ($this->config !== null && (!GroupingSettings::collectionsEnabled($this->config) || GroupingSettings::creators($this->config) !== 'author'))) {
            return $result;
        }

        $curators = array_map(
            static fn (array $row): int => (int) $row['id'],
            $this->database->fetchAll("SELECT u.id FROM {prefix}users u JOIN {prefix}dummy_content_items t ON t.kind = 'user' AND t.item_id = u.id WHERE u.role = 'author' AND u.status = 'active' ORDER BY u.id"),
        );

        if ($curators === []) {
            return $result;
        }

        $stories = [];
        $byOwner = [];

        foreach ($this->database->fetchAll(
            "SELECT s.id, s.owner_id FROM {prefix}stories s JOIN {prefix}dummy_content_items t ON t.kind = 'story' AND t.item_id = s.id
             WHERE s.trashed_at IS NULL ORDER BY s.id LIMIT " . self::STORY_LIMIT,
        ) as $row) {
            $stories[] = ['id' => (int) $row['id'], 'owner' => (int) $row['owner_id']];
            $byOwner[(int) $row['owner_id']][] = (int) $row['id'];
        }

        $writing = array_values(array_intersect($curators, array_keys($byOwner)));
        $plans = [];

        for ($n = 1; $n <= $wanted; $n++) {
            $kind = match (true) {
                $n === 1 => 'open',
                $n === 2 => 'closed',
                $n === 3 => 'empty',
                default => $this->kind($corpus),
            };
            $owner = $corpus->pick($kind === 'closed' && $writing !== [] ? $writing : $curators);
            $open = $kind === 'open' || ($kind === 'empty' && $corpus->chance(50));
            $approval = $n === 1 || $corpus->chance(60);
            $made = time() - $corpus->between(86400, 365 * 86400);
            $title = $corpus->collectionTitle();
            $slug = $this->temporarySlug($run, $n, $title);
            $plans[$slug] = [
                'row' => [$owner, $title, $slug, $corpus->summary(), $kind === 'private' ? 'private' : 'public', $open ? 1 : 0, $approval ? 1 : 0, date('Y-m-d H:i:s', $made), date('Y-m-d H:i:s', $made)],
                'members' => $kind === 'empty' ? [] : $this->members($corpus, $kind, $n === 1, $owner, $approval, $made, $stories, $byOwner[$owner] ?? []),
            ];
        }

        $ids = $this->store('collections', ['owner_id', 'title', 'slug', 'description', 'visibility', 'accepts_submissions', 'requires_approval', 'created_at', 'updated_at'], $plans, $run);
        $links = [];

        foreach ($ids as $slug => $id) {
            foreach ($plans[$slug]['members'] as $member) {
                $links[] = [$id, ...$member];
                $result['waiting'] += $member[2] === CollectionService::PENDING ? 1 : 0;
            }
        }

        $result['memberships'] = $this->rows->insert('collection_stories', ['collection_id', 'story_id', 'added_by', 'state', 'note', 'created_at'], $links, null, true);
        $this->tracker->record(Tracker::KIND_COLLECTION, array_values($ids), $run);
        $result['collections'] = count($ids);

        return $result;
    }

    private function kind(Corpus $corpus): string
    {
        $roll = $corpus->between(1, 100);

        return match (true) {
            $roll <= 50 => 'open',
            $roll <= 76 => 'closed',
            $roll <= 88 => 'private',
            default => 'empty',
        };
    }

    /**
     * @param list<array{id: int, owner: int}> $stories
     * @param list<int> $own
     * @return list<array{0: int, 1: int, 2: string, 3: string, 4: string}> story, added by, state, note, date
     */
    private function members(Corpus $corpus, string $kind, bool $first, int $owner, bool $approval, int $made, array $stories, array $own): array
    {
        $members = [];
        $add = function (int $story, int $by, string $state) use (&$members, $corpus, $made): void {
            $note = $corpus->chance(20) ? mb_substr($corpus->sentence(), 0, CollectionService::NOTE_MAX) : '';
            $members[$story] ??= [$story, $by, $state, $note, date('Y-m-d H:i:s', $corpus->between($made, time()))];
        };

        if ($kind === 'open') {
            $target = $stories === [] ? 0 : $corpus->between(3, 10);

            // Picked by trial, so a large archive is not filtered once for every collection.
            for ($try = 0; count($members) < $target && $try < $target * 8; $try++) {
                $story = $corpus->pickPopular($stories);

                if ($story['owner'] === $owner || isset($members[$story['id']])) {
                    continue;
                }

                // The first two of the first collection are fixed, one of each state.
                $waiting = $approval && ($first && count($members) < 2 ? count($members) === 1 : $corpus->chance(35));
                $add($story['id'], $story['owner'], $waiting ? CollectionService::PENDING : CollectionService::APPROVED);
            }

            if ($own !== [] && $corpus->chance(50)) {
                $add($corpus->pick($own), $owner, CollectionService::APPROVED);
            }
        } else {
            for ($i = $own === [] ? 0 : min(count($own), $corpus->between(1, 6)); $i > 0; $i--) {
                $add($corpus->pick($own), $owner, CollectionService::APPROVED);
            }
        }

        return array_values($members);
    }

    /** Unique for the run until the row has a number; the double hyphen marks where the title's words begin. */
    private function temporarySlug(string $run, int $n, string $title): string
    {
        return 'dummy-' . $run . '-' . $n . '--' . Slug::fromText($title, 60, 'group');
    }

    /**
     * Writes the rows, then gives them the address the service would: the number, then the title's words.
     *
     * @param list<string> $columns
     * @param array<string, array<string, mixed>> $plans keyed by temporary slug
     * @return array<string, int> temporary slug => id, in the order planned
     */
    private function store(string $table, array $columns, array $plans, string $run): array
    {
        if ($plans === []) {
            return [];
        }

        $before = $this->rows->maxId($table);
        $this->rows->insert($table, $columns, array_values(array_column($plans, 'row')), 200);
        $ids = [];

        foreach ($this->database->fetchAll('SELECT id, slug FROM {prefix}' . $table . ' WHERE id > :before AND slug LIKE :prefix ORDER BY id', ['before' => $before, 'prefix' => 'dummy-' . $run . '-%']) as $row) {
            $ids[(string) $row['slug']] = (int) $row['id'];
        }

        if (count($ids) !== count($plans)) {
            throw new RuntimeException('Another process wrote ' . $table . ' while the placeholder ones were being made. Remove the dummy content and try again.');
        }

        $this->database->execute(
            'UPDATE {prefix}' . $table . " SET slug = CONCAT(id, '-', SUBSTRING_INDEX(slug, '--', -1)) WHERE id > :before AND slug LIKE :prefix",
            ['before' => $before, 'prefix' => 'dummy-' . $run . '-%'],
        );

        return $ids;
    }
}
