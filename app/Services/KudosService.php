<?php

/**
 * Kudos on stories: giving, taking back, counting, and the three switches that decide whether a story takes kudos.
 *
 * @package LumoraFiction
 * @subpackage Services
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later
 * @link https://coding.unloved-heart.net/scripts/lumorafiction
 * @source https://github.com/intothisshadow/LumoraFiction
 * @since 1.6.0
 */

declare(strict_types=1);

namespace LumoraFiction\Services;

use LumoraFiction\Core\Configuration;
use LumoraFiction\Core\Database\Database;
use LumoraFiction\Core\Hooks\HookManager;
use LumoraFiction\Models\KudosOutcome;
use LumoraFiction\Models\Story;
use LumoraFiction\Models\User;

/**
 * A guest is told apart only by a keyed hash of address and browser, made with the site's secret key, so no address can
 * be read back from the table and the hash means nothing without the key. It is an approximate guard, not an identity.
 * Kudos is available on a story only while the site switch and the story's own switch are both on; switching either off
 * hides the button and the count and stops new kudos, and keeps every row.
 */
final class KudosService
{
    /** Kudos from one address in an hour. A person reading a whole archive in one sitting stays well under it. */
    public const HOURLY_PER_ADDRESS = 30;

    public const HOURLY_PER_ACCOUNT = 60;

    private const WINDOW_SECONDS = 3600;

    public function __construct(
        private readonly Database $database,
        private readonly Configuration $config,
        private readonly AuditLogService $audit,
        private readonly StoryService $stories,
        private readonly string $secretKey,
        private readonly ?HookManager $hooks = null,
    ) {
    }

    /** On unless switched off for real, so a missing or damaged value keeps the feature available. */
    public static function siteEnabled(Configuration $config): bool
    {
        return $config->setting('reading.kudos') !== false;
    }

    public function storyAllows(int $storyId): bool
    {
        return (int) $this->database->fetchColumn('SELECT kudos_allowed FROM {prefix}stories WHERE id = :id', ['id' => $storyId]) === 1;
    }

    /** The site switch and the story's switch together. */
    public function isAvailable(int $storyId): bool
    {
        return self::siteEnabled($this->config) && $this->storyAllows($storyId);
    }

    public function count(int $storyId): int
    {
        return (int) $this->database->fetchColumn('SELECT COUNT(*) FROM {prefix}kudos WHERE story_id = :id', ['id' => $storyId]);
    }

    /**
     * One query for a whole listing, however many cards it draws.
     *
     * @param list<int> $storyIds
     * @return array<int, int> story id => kudos, with 0 for a story that has none
     */
    public function countsFor(array $storyIds): array
    {
        $counts = array_fill_keys($storyIds, 0);

        if ($storyIds === []) {
            return $counts;
        }

        $marks = implode(',', array_fill(0, count($storyIds), '?'));
        $rows = $this->database->fetchAll('SELECT story_id, COUNT(*) AS total FROM {prefix}kudos WHERE story_id IN (' . $marks . ') GROUP BY story_id', array_values($storyIds));

        foreach ($rows as $row) {
            $counts[(int) $row['story_id']] = (int) $row['total'];
        }

        return $counts;
    }

    public function guestKey(string $ipAddress, string $userAgent): string
    {
        return hash_hmac('sha256', 'kudos-guest|' . $ipAddress . '|' . $userAgent, $this->secretKey);
    }

    public function addressKey(string $ipAddress): string
    {
        return hash_hmac('sha256', 'kudos-address|' . $ipAddress, $this->secretKey);
    }

    /**
     * A guest's form carries a token the server can check without a session, because starting one would make every
     * story page private to its visitor and uncacheable. It is tied to the story and to the day, and accepted for a few
     * days so a page held in a cache still works.
     */
    public function guestToken(int $storyId): string
    {
        return $this->tokenFor($storyId, intdiv(time(), 86400));
    }

    public function guestTokenIsValid(int $storyId, ?string $token): bool
    {
        if ($token === null || $token === '') {
            return false;
        }

        $today = intdiv(time(), 86400);

        for ($back = 0; $back <= 3; $back++) {
            if (hash_equals($this->tokenFor($storyId, $today - $back), $token)) {
                return true;
            }
        }

        return false;
    }

    public function hasGiven(?User $user, string $guestKey, int $storyId): bool
    {
        if ($user !== null) {
            return (int) $this->database->fetchColumn('SELECT COUNT(*) FROM {prefix}kudos WHERE story_id = :story AND user_id = :user', ['story' => $storyId, 'user' => $user->id]) > 0;
        }

        return (int) $this->database->fetchColumn('SELECT COUNT(*) FROM {prefix}kudos WHERE story_id = :story AND guest_key = :key', ['story' => $storyId, 'key' => $guestKey]) > 0;
    }

    /**
     * Leaves kudos for a visitor. The story must be one the visitor may read; a draft, a story waiting for approval, an
     * unpublished or trashed one takes none, whatever the request says.
     */
    public function give(Story $story, ?User $user, string $ipAddress, string $userAgent): KudosOutcome
    {
        if (!$this->stories->isPublic($story)) {
            return KudosOutcome::NotAvailable;
        }

        if (!$this->isAvailable($story->id)) {
            return KudosOutcome::Off;
        }

        // An account is checked by number; a guest cannot be told apart from a writer, so that case is left alone.
        if ($user !== null && $user->id === $story->ownerId) {
            return KudosOutcome::OwnStory;
        }

        $guestKey = $this->guestKey($ipAddress, $userAgent);

        if ($this->hasGiven($user, $guestKey, $story->id)) {
            return KudosOutcome::Already;
        }

        $addressKey = $this->addressKey($ipAddress);

        if ($this->recentFromAddress($addressKey) >= self::HOURLY_PER_ADDRESS || ($user !== null && $this->recentFromAccount($user->id) >= self::HOURLY_PER_ACCOUNT)) {
            return KudosOutcome::Limited;
        }

        // IGNORE turns a second click that raced the first into "already", because the unique keys decide, not this code.
        $added = $this->database->execute(
            'INSERT IGNORE INTO {prefix}kudos (story_id, user_id, guest_key, ip_key, created_at) VALUES (:story, :user, :guest, :address, :created)',
            ['story' => $story->id, 'user' => $user?->id, 'guest' => $user === null ? $guestKey : null, 'address' => $addressKey, 'created' => date('Y-m-d H:i:s')],
        );

        if ($added === 0) {
            return KudosOutcome::Already;
        }

        $this->hooks?->doAction('kudos_given', $story->id, $story->slug, $user?->id);

        return KudosOutcome::Given;
    }

    /** Only a signed-in reader can take kudos back; a guest's is tied to a hash nobody can present again. */
    public function withdraw(Story $story, User $user): KudosOutcome
    {
        if (!$this->stories->isPublic($story)) {
            return KudosOutcome::NotAvailable;
        }

        $removed = $this->database->execute('DELETE FROM {prefix}kudos WHERE story_id = :story AND user_id = :user', ['story' => $story->id, 'user' => $user->id]);

        if ($removed === 0) {
            return KudosOutcome::NotGiven;
        }

        $this->hooks?->doAction('kudos_withdrawn', $story->id, $story->slug, $user->id);

        return KudosOutcome::Withdrawn;
    }

    /**
     * The writer's switch for one story, with the same ownership and staff rule as editing the story.
     *
     * @throws StoryPermissionException
     */
    public function setAllowed(User $actor, int $storyId, bool $allowed, string $ipAddress = ''): void
    {
        $story = $this->stories->manageable($actor, $storyId);

        if ($this->storyAllows($story->id) === $allowed) {
            return;
        }

        $this->database->transaction(function () use ($actor, $story, $allowed, $ipAddress): void {
            $this->database->execute('UPDATE {prefix}stories SET kudos_allowed = :allowed WHERE id = :id', ['allowed' => $allowed ? 1 : 0, 'id' => $story->id]);
            $this->audit->record($actor->id, 'story.kudos', 'story', (string) $story->id, ['allowed' => $allowed], $ipAddress);
        });
    }

    /**
     * Stories a signed-in person has left kudos on, newest first, for their own data export. The guest key is never
     * part of it.
     *
     * @return list<array{story_id: int, title: string, given_at: string}>
     */
    public function givenBy(int $userId): array
    {
        $rows = $this->database->fetchAll(
            'SELECT k.story_id, s.title, k.created_at FROM {prefix}kudos k JOIN {prefix}stories s ON s.id = k.story_id WHERE k.user_id = :user ORDER BY k.created_at DESC, k.id DESC',
            ['user' => $userId],
        );

        return array_map(static fn (array $row): array => ['story_id' => (int) $row['story_id'], 'title' => (string) $row['title'], 'given_at' => (string) $row['created_at']], $rows);
    }

    private function tokenFor(int $storyId, int $day): string
    {
        return hash_hmac('sha256', 'kudos-form|' . $storyId . '|' . $day, $this->secretKey);
    }

    private function recentFromAddress(string $addressKey): int
    {
        return (int) $this->database->fetchColumn('SELECT COUNT(*) FROM {prefix}kudos WHERE ip_key = :key AND created_at >= :since', ['key' => $addressKey, 'since' => date('Y-m-d H:i:s', time() - self::WINDOW_SECONDS)]);
    }

    private function recentFromAccount(int $userId): int
    {
        return (int) $this->database->fetchColumn('SELECT COUNT(*) FROM {prefix}kudos WHERE user_id = :user AND created_at >= :since', ['user' => $userId, 'since' => date('Y-m-d H:i:s', time() - self::WINDOW_SECONDS)]);
    }
}
