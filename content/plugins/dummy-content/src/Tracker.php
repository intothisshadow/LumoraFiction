<?php

/**
 * Remembers which users, stories, terms, news posts, pages, series and collections the Dummy Content plugin made, and removes them (with their comments and kudos) again.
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

use LumoraFiction\Core\Database\Database;

/**
 * The plugin keeps its own table instead of marking rows in core tables, so core needs no migration for a
 * developer tool. Chapters, term links, bookmarks and the like are not listed: they are found through the story
 * or user they belong to, which is how removal reaches them.
 */
final class Tracker
{
    public const KIND_USER = 'user';

    public const KIND_STORY = 'story';

    public const KIND_TERM = 'term';

    public const KIND_NEWS = 'news';

    public const KIND_PAGE = 'page';

    public const KIND_SERIES = 'series';

    public const KIND_COLLECTION = 'collection';

    public function __construct(private readonly Database $database)
    {
    }

    public function ensureTable(): void
    {
        $this->database->run(
            'CREATE TABLE IF NOT EXISTS {prefix}dummy_content_items (
                kind VARCHAR(10) NOT NULL,
                item_id INT UNSIGNED NOT NULL,
                run_id CHAR(6) NOT NULL,
                created_at DATETIME NOT NULL,
                PRIMARY KEY (kind, item_id),
                KEY idx_run (run_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        );
    }

    /**
     * @param list<int> $ids
     */
    public function record(string $kind, array $ids, string $runId): void
    {
        $now = date('Y-m-d H:i:s');

        foreach (array_chunk($ids, 2000) as $chunk) {
            $marks = implode(',', array_fill(0, count($chunk), '(?, ?, ?, ?)'));
            $params = [];

            foreach ($chunk as $id) {
                array_push($params, $kind, $id, $runId, $now);
            }

            $this->database->execute('INSERT IGNORE INTO {prefix}dummy_content_items (kind, item_id, run_id, created_at) VALUES ' . $marks, $params);
        }
    }

    /**
     * @return list<int>
     */
    public function ids(string $kind): array
    {
        return array_map(
            static fn (array $row): int => (int) $row['item_id'],
            $this->database->fetchAll('SELECT item_id FROM {prefix}dummy_content_items WHERE kind = :kind ORDER BY item_id', ['kind' => $kind]),
        );
    }

    /**
     * @return array{user: int, story: int, term: int, news: int, page: int, series: int, collection: int}
     */
    public function counts(): array
    {
        $counts = [self::KIND_USER => 0, self::KIND_STORY => 0, self::KIND_TERM => 0, self::KIND_NEWS => 0, self::KIND_PAGE => 0, self::KIND_SERIES => 0, self::KIND_COLLECTION => 0];

        foreach ($this->database->fetchAll('SELECT kind, COUNT(*) AS total FROM {prefix}dummy_content_items GROUP BY kind') as $row) {
            if (isset($counts[(string) $row['kind']])) {
                $counts[(string) $row['kind']] = (int) $row['total'];
            }
        }

        return $counts;
    }

    /**
     * Comments are not listed one by one: they are found through the story they are under or the account that wrote
     * them, which also takes the comments a real reader left under a placeholder story.
     */
    public function commentCount(): int
    {
        return (int) $this->database->fetchColumn(
            "SELECT COUNT(*) FROM {prefix}comments c WHERE EXISTS (SELECT 1 FROM {prefix}dummy_content_items t WHERE t.kind = 'story' AND t.item_id = c.story_id)
             OR EXISTS (SELECT 1 FROM {prefix}dummy_content_items t WHERE t.kind = 'user' AND t.item_id = c.user_id)",
        );
    }

    /**
     * Kudos, like comments, are found through the story or the account that gave them.
     */
    public function kudosCount(): int
    {
        return (int) $this->database->fetchColumn(
            "SELECT COUNT(*) FROM {prefix}kudos k WHERE EXISTS (SELECT 1 FROM {prefix}dummy_content_items t WHERE t.kind = 'story' AND t.item_id = k.story_id)
             OR EXISTS (SELECT 1 FROM {prefix}dummy_content_items t WHERE t.kind = 'user' AND t.item_id = k.user_id)",
        );
    }

    /**
     * Deletes everything the plugin made and the rows hanging off it, then forgets the list. Each statement
     * joins the list rather than sending ids, so a run of a hundred thousand stories is a handful of queries.
     *
     * @return array{user: int, story: int, term: int, chapter: int, bookmark: int, comment: int, report: int, closure: int, news: int, page: int, series: int, collection: int, kudos: int}
     */
    public function removeAll(): array
    {
        $removed = ['user' => 0, 'story' => 0, 'term' => 0, 'chapter' => 0, 'bookmark' => 0, 'comment' => 0, 'report' => 0, 'closure' => 0, 'news' => 0, 'page' => 0, 'series' => 0, 'collection' => 0, 'kudos' => 0];

        // Reports first, then the comments they point at; a reply goes with its comment whoever wrote it.
        $removed['report'] = $this->database->execute(
            "DELETE r FROM {prefix}comment_reports r JOIN {prefix}comments c ON c.id = r.comment_id JOIN {prefix}dummy_content_items t ON t.kind = 'story' AND t.item_id = c.story_id",
        ) + $this->database->execute(
            "DELETE r FROM {prefix}comment_reports r JOIN {prefix}comments c ON c.id = r.comment_id JOIN {prefix}dummy_content_items t ON t.kind = 'user' AND t.item_id = c.user_id",
        ) + $this->database->execute(
            "DELETE r FROM {prefix}comment_reports r JOIN {prefix}dummy_content_items t ON t.kind = 'user' AND t.item_id = r.reporter_id",
        );
        $removed['comment'] = $this->database->execute(
            "DELETE c FROM {prefix}comments c JOIN {prefix}comments p ON p.id = c.parent_id JOIN {prefix}dummy_content_items t ON t.kind = 'user' AND t.item_id = p.user_id",
        ) + $this->database->execute(
            "DELETE c FROM {prefix}comments c JOIN {prefix}dummy_content_items t ON t.kind = 'story' AND t.item_id = c.story_id",
        ) + $this->database->execute(
            "DELETE c FROM {prefix}comments c JOIN {prefix}dummy_content_items t ON t.kind = 'user' AND t.item_id = c.user_id",
        );
        $removed['closure'] = $this->database->execute(
            "DELETE x FROM {prefix}comment_closures x JOIN {prefix}dummy_content_items t ON t.kind = 'story' AND t.item_id = x.story_id",
        );
        // Real readers may have commented on a placeholder news post.
        $removed['report'] += $this->database->execute(
            "DELETE r FROM {prefix}comment_reports r JOIN {prefix}comments c ON c.id = r.comment_id JOIN {prefix}dummy_content_items t ON t.kind = 'news' AND t.item_id = c.news_id",
        );
        $removed['comment'] += $this->database->execute(
            "DELETE c FROM {prefix}comments c JOIN {prefix}dummy_content_items t ON t.kind = 'news' AND t.item_id = c.news_id",
        );
        $removed['kudos'] = $this->deleteFor('kudos');
        $this->removeSeries($removed);
        $this->removeCollections($removed);
        $removed['news'] = $this->database->execute("DELETE n FROM {prefix}news_posts n JOIN {prefix}dummy_content_items t ON t.kind = 'news' AND t.item_id = n.id");
        $removed['page'] = $this->database->execute("DELETE p FROM {prefix}pages p JOIN {prefix}dummy_content_items t ON t.kind = 'page' AND t.item_id = p.id");

        $removed['chapter'] = $this->database->execute(
            "DELETE c FROM {prefix}chapters c JOIN {prefix}dummy_content_items t ON t.kind = 'story' AND t.item_id = c.story_id",
        );
        $this->database->execute("DELETE st FROM {prefix}story_terms st JOIN {prefix}dummy_content_items t ON t.kind = 'story' AND t.item_id = st.story_id");
        $this->database->execute("DELETE st FROM {prefix}story_terms st JOIN {prefix}dummy_content_items t ON t.kind = 'term' AND t.item_id = st.term_id");
        $this->database->execute("DELETE a FROM {prefix}term_aliases a JOIN {prefix}dummy_content_items t ON t.kind = 'term' AND t.item_id = a.term_id");

        $removed['bookmark'] = $this->deleteFor('bookmarks');
        $this->deleteFor('reading_progress');
        $this->deleteFor('story_follows');

        $removed['story'] = $this->database->execute("DELETE s FROM {prefix}stories s JOIN {prefix}dummy_content_items t ON t.kind = 'story' AND t.item_id = s.id");
        $removed['user'] = $this->database->execute("DELETE u FROM {prefix}users u JOIN {prefix}dummy_content_items t ON t.kind = 'user' AND t.item_id = u.id");
        $removed['term'] = $this->database->execute("DELETE m FROM {prefix}terms m JOIN {prefix}dummy_content_items t ON t.kind = 'term' AND t.item_id = m.id");

        $this->database->execute('DELETE FROM {prefix}dummy_content_items');

        return $removed;
    }

    /**
     * A real person's series only loses the placeholder stories in it, and its parts are numbered again.
     *
     * @param array<string, int> $removed
     */
    private function removeSeries(array &$removed): void
    {
        $generated = "SELECT t.item_id FROM {prefix}dummy_content_items t WHERE t.kind = 'series'
            UNION SELECT s.id FROM {prefix}series s JOIN {prefix}dummy_content_items u ON u.kind = 'user' AND u.item_id = s.owner_id";
        $shortened = array_map(
            static fn (array $row): int => (int) $row['series_id'],
            $this->database->fetchAll(
                "SELECT DISTINCT ss.series_id FROM {prefix}series_stories ss JOIN {prefix}dummy_content_items t ON t.kind = 'story' AND t.item_id = ss.story_id
                 WHERE ss.series_id NOT IN (" . $generated . ')',
            ),
        );

        $this->database->execute("DELETE ss FROM {prefix}series_stories ss JOIN {prefix}dummy_content_items t ON t.kind = 'story' AND t.item_id = ss.story_id");

        foreach ($shortened as $series) {
            $position = 0;

            foreach ($this->database->fetchAll('SELECT story_id FROM {prefix}series_stories WHERE series_id = :id ORDER BY position, story_id', ['id' => $series]) as $row) {
                $this->database->execute('UPDATE {prefix}series_stories SET position = :position WHERE series_id = :id AND story_id = :story', ['position' => ++$position, 'id' => $series, 'story' => (int) $row['story_id']]);
            }

            $this->database->execute('UPDATE {prefix}series SET updated_at = :now WHERE id = :id', ['now' => date('Y-m-d H:i:s'), 'id' => $series]);
        }

        $this->database->execute("DELETE ss FROM {prefix}series_stories ss JOIN {prefix}dummy_content_items t ON t.kind = 'series' AND t.item_id = ss.series_id");
        $this->database->execute("DELETE ss FROM {prefix}series_stories ss JOIN {prefix}series s ON s.id = ss.series_id JOIN {prefix}dummy_content_items t ON t.kind = 'user' AND t.item_id = s.owner_id");
        $removed['series'] = $this->database->execute("DELETE s FROM {prefix}series s JOIN {prefix}dummy_content_items t ON t.kind = 'series' AND t.item_id = s.id")
            + $this->database->execute("DELETE s FROM {prefix}series s JOIN {prefix}dummy_content_items t ON t.kind = 'user' AND t.item_id = s.owner_id");
    }

    /**
     * A real person's collection only loses the placeholder stories offered to it.
     *
     * @param array<string, int> $removed
     */
    private function removeCollections(array &$removed): void
    {
        $this->database->execute("DELETE cs FROM {prefix}collection_stories cs JOIN {prefix}dummy_content_items t ON t.kind = 'story' AND t.item_id = cs.story_id");
        $this->database->execute("DELETE cs FROM {prefix}collection_stories cs JOIN {prefix}dummy_content_items t ON t.kind = 'user' AND t.item_id = cs.added_by");
        $this->database->execute("DELETE cs FROM {prefix}collection_stories cs JOIN {prefix}dummy_content_items t ON t.kind = 'collection' AND t.item_id = cs.collection_id");
        $this->database->execute("DELETE cs FROM {prefix}collection_stories cs JOIN {prefix}collections c ON c.id = cs.collection_id JOIN {prefix}dummy_content_items t ON t.kind = 'user' AND t.item_id = c.owner_id");
        $removed['collection'] = $this->database->execute("DELETE c FROM {prefix}collections c JOIN {prefix}dummy_content_items t ON t.kind = 'collection' AND t.item_id = c.id")
            + $this->database->execute("DELETE c FROM {prefix}collections c JOIN {prefix}dummy_content_items t ON t.kind = 'user' AND t.item_id = c.owner_id");
    }

    /**
     * A row goes when either side of it was made by the plugin: a real reader's bookmark on a dummy story points
     * at nothing once the story is gone.
     */
    private function deleteFor(string $table): int
    {
        $count = $this->database->execute(
            "DELETE x FROM {prefix}{$table} x JOIN {prefix}dummy_content_items t ON t.kind = 'story' AND t.item_id = x.story_id",
        );

        return $count + $this->database->execute(
            "DELETE x FROM {prefix}{$table} x JOIN {prefix}dummy_content_items t ON t.kind = 'user' AND t.item_id = x.user_id",
        );
    }
}
