<?php

/**
 * Makes placeholder kudos on generated stories, from generated users and from guests.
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
use LumoraFiction\Services\KudosService;
use LumoraFiction\Services\StoryVisibility;

/**
 * Rows follow the kudos service's rules: only a public story that allows kudos, never its own writer, once per giver.
 * A guest's two keys are only made-up hashes, so they match no visitor.
 */
final class KudosMaker
{
    private const BATCH = 2000;

    private const STORY_LIMIT = 50000;

    public function __construct(
        private readonly Database $database,
        private readonly Rows $rows,
        private readonly ?Configuration $config = null,
    ) {
    }

    /**
     * @return array{kudos: int, off: int} rows made, and stories newly set not to take kudos
     */
    public function make(int $wanted, string $run, Corpus $corpus): array
    {
        $result = ['kudos' => 0, 'off' => 0];

        if ($wanted === 0 || ($this->config !== null && !KudosService::siteEnabled($this->config))) {
            return $result;
        }

        $users = array_map(
            static fn (array $row): int => (int) $row['id'],
            $this->database->fetchAll("SELECT u.id FROM {prefix}users u JOIN {prefix}dummy_content_items t ON t.kind = 'user' AND t.item_id = u.id WHERE u.status = 'active' ORDER BY u.id"),
        );
        $stories = $this->database->fetchAll(
            "SELECT s.id, s.owner_id, s.published_at, s.kudos_allowed, EXISTS (SELECT 1 FROM {prefix}kudos k WHERE k.story_id = s.id) AS given
             FROM {prefix}stories s JOIN {prefix}dummy_content_items t ON t.kind = 'story' AND t.item_id = s.id
             WHERE " . StoryVisibility::publicCondition('s') . ' ORDER BY s.id LIMIT ' . self::STORY_LIMIT,
        );

        if ($users === [] || $stories === []) {
            return $result;
        }

        [$open, $off] = $this->switchSomeOff($stories, $corpus);
        $result['off'] = $off;

        if ($open === []) {
            return $result;
        }

        $seen = [];
        $serial = 0;

        while ($result['kudos'] < $wanted) {
            $rows = [];

            for ($i = min(self::BATCH, $wanted - $result['kudos']); $i > 0; $i--) {
                $story = $corpus->pickPopular($open);
                $user = $corpus->chance(40) ? null : $corpus->pick($users);

                // A reader who cannot give here is counted as a guest, so the number asked for is always reached.
                if ($user !== null && ($user === $story['owner'] || isset($seen[$story['id'] . ':' . $user]))) {
                    $user = null;
                }

                if ($user !== null) {
                    $seen[$story['id'] . ':' . $user] = true;
                }

                $serial++;
                $rows[] = [
                    $story['id'],
                    $user,
                    $user === null ? hash('sha256', 'dummy-kudos|' . $run . '|' . $serial) : null,
                    hash('sha256', 'dummy-kudos-address|' . $run . '|' . $serial),
                    date('Y-m-d H:i:s', $corpus->between(min($story['at'], time()), time())),
                ];
            }

            // IGNORE drops a pair an earlier run already made; the next round makes up the difference.
            $written = $this->rows->insert('kudos', ['story_id', 'user_id', 'guest_key', 'ip_key', 'created_at'], $rows, null, true);

            if ($written === 0) {
                break;
            }

            $result['kudos'] += $written;
        }

        return $result;
    }

    /**
     * Keeps about one story in twelve, and at least one of two or more, not taking kudos. A story that already has
     * some is left as it is.
     *
     * @param list<array<string, mixed>> $stories
     * @return array{0: list<array{id: int, owner: int, at: int}>, 1: int}
     */
    private function switchSomeOff(array $stories, Corpus $corpus): array
    {
        $open = [];
        $free = [];
        $already = 0;

        foreach ($stories as $row) {
            if ((int) $row['kudos_allowed'] !== 1) {
                $already++;

                continue;
            }

            $open[(int) $row['id']] = ['id' => (int) $row['id'], 'owner' => (int) $row['owner_id'], 'at' => (int) strtotime((string) $row['published_at'])];

            if ((int) $row['given'] === 0) {
                $free[] = (int) $row['id'];
            }
        }

        $target = count($stories) >= 2 ? max(1, intdiv(count($stories), 12)) : 0;
        $off = [];

        while (count($off) < $target - $already && $free !== []) {
            $index = $corpus->between(0, count($free) - 1);
            $off[] = $free[$index];
            unset($open[$free[$index]]);
            array_splice($free, $index, 1);
        }

        foreach (array_chunk($off, 2000) as $chunk) {
            $this->database->execute('UPDATE {prefix}stories SET kudos_allowed = 0 WHERE id IN (' . implode(',', array_fill(0, count($chunk), '?')) . ')', $chunk);
        }

        return [array_values($open), count($off)];
    }
}
