<?php

/**
 * Each author's picture library: storing a picture once, offering it again, and removing its files once nothing shows it.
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

use DateTimeImmutable;
use LumoraFiction\Core\Admin\BulkResult;
use LumoraFiction\Core\Configuration;
use LumoraFiction\Core\Database\Database;
use LumoraFiction\Core\Hooks\HookManager;
use LumoraFiction\Core\Http\UploadedFile;
use LumoraFiction\Core\Media\CoverImageException;
use LumoraFiction\Core\Media\CoverImageStore;
use LumoraFiction\Models\AuthorImage;
use LumoraFiction\Models\Capability;
use LumoraFiction\Models\User;

/**
 * A library is private to its owner: every call that serves a person checks that the picture is theirs (or that they
 * administer the site), so a hand-made request can never list or attach someone else's file. The files are the story
 * cover files, so processing stays in one place and a story that uses a picture names it like any other cover.
 */
final class AuthorMediaService
{
    public const PICKER_PAGE_SIZE = 12;

    public const PAGE_SIZE = 24;

    public const LABEL_MAX = 150;

    /** Uploads one account may make inside the window, so a script cannot fill a disk quickly. */
    public const UPLOAD_LIMIT = 20;

    public const UPLOAD_WINDOW_SECONDS = 600;

    private const USES = '(SELECT COUNT(*) FROM {prefix}stories s WHERE s.cover_image_id = i.id)';

    public function __construct(
        private readonly Database $database,
        private readonly CoverImageStore $store,
        private readonly AuditLogService $audit,
        private readonly Configuration $config,
        private readonly ?HookManager $hooks = null,
    ) {
    }

    public function files(): CoverImageStore
    {
        return $this->store;
    }

    public function mayHaveLibrary(User $user): bool
    {
        return $user->can(Capability::WriteStories);
    }

    /** Bytes each author may hold, or 0 for no limit. */
    public function allowanceBytes(): int
    {
        return AuthorMediaSettings::allowanceMb($this->config) * 1048576;
    }

    public function usedBytes(int $ownerId): int
    {
        return (int) $this->database->fetchColumn('SELECT COALESCE(SUM(size_bytes), 0) FROM {prefix}author_images WHERE owner_id = :owner', ['owner' => $ownerId]);
    }

    /**
     * Checks, re-encodes and keeps an uploaded picture in the sender's own library.
     *
     * @param array{x: float, y: float, w: float, h: float}|null $crop
     * @throws AuthorMediaException with a message for the person
     */
    public function add(User $actor, ?UploadedFile $upload, ?array $crop = null, string $label = '', string $ipAddress = ''): AuthorImage
    {
        if (!$this->mayHaveLibrary($actor)) {
            throw new AuthorMediaException('This account has no picture library.');
        }

        if ($upload === null || !$upload->wasSent() || $upload->problem() !== '') {
            throw new AuthorMediaException($upload !== null && $upload->problem() !== '' ? $upload->problem() : 'Choose a picture to upload.');
        }

        $recent = (int) $this->database->fetchColumn(
            "SELECT COUNT(*) FROM {prefix}audit_log WHERE user_id = :user AND action = 'media.add' AND created_at > :since",
            ['user' => $actor->id, 'since' => date('Y-m-d H:i:s', time() - self::UPLOAD_WINDOW_SECONDS)],
        );

        if ($recent >= self::UPLOAD_LIMIT) {
            throw new AuthorMediaException('You have uploaded many pictures in a short time. Please wait a few minutes, then try again.');
        }

        try {
            $name = $this->store->save($upload->path, $crop);
        } catch (CoverImageException $exception) {
            throw new AuthorMediaException($exception->getMessage());
        }

        try {
            $id = (int) $this->database->transaction(function () use ($actor, $name, $label, $ipAddress): int {
                // Locks the account's row, so two uploads at once cannot both fit into the last of the allowance.
                $this->database->fetchColumn('SELECT id FROM {prefix}users WHERE id = :id FOR UPDATE', ['id' => $actor->id]);
                $allowance = $this->allowanceBytes();

                if ($allowance > 0 && $this->usedBytes($actor->id) + $this->store->bytes($name) > $allowance) {
                    throw new AuthorMediaException('There is not enough room left in your pictures. Delete a picture you no longer need, then try again.');
                }

                $id = $this->insert($actor->id, $name, $this->clean($label, self::LABEL_MAX), '');
                $this->audit->record($actor->id, 'media.add', 'author_image', (string) $id, [], $ipAddress);

                return $id;
            });
        } catch (\Throwable $exception) {
            // A picture nothing records is a file nobody could ever clean up.
            $this->store->delete($name);

            throw $exception;
        }

        $this->hooks?->doAction('author_image_added', $id, $actor->id);

        return $this->find($id) ?? throw new AuthorMediaException('The picture could not be saved. Please try again.');
    }

    public function find(int $id): ?AuthorImage
    {
        $row = $id > 0 ? $this->database->fetchOne('SELECT * FROM {prefix}author_images WHERE id = :id', ['id' => $id]) : null;

        return $row === null ? null : $this->hydrate($row);
    }

    /** The picture, only if this person may use or change it: it exists and is theirs, or they administer the site. */
    public function usableBy(User $actor, int $id): ?AuthorImage
    {
        $image = $this->mayHaveLibrary($actor) ? $this->find($id) : null;

        return $image !== null && ($image->ownerId === $actor->id || $actor->can(Capability::ManageSite)) ? $image : null;
    }

    /**
     * The person's own pictures for choosing from, newest first, each with a description to suggest.
     *
     * @return array{images: list<array{image: AuthorImage, uses: int, suggestion: string}>, total: int, pages: int, page: int}
     */
    public function pickerFor(User $actor, int $page): array
    {
        $found = $this->listFor($actor, 'date', $page, self::PICKER_PAGE_SIZE);
        $found['images'] = array_map(fn (array $entry): array => $entry + ['suggestion' => $this->suggestion($entry['image'])], $found['images']);

        return $found;
    }

    /**
     * @param string $sort "date" (newest first) or "name"
     * @return array{images: list<array{image: AuthorImage, uses: int}>, total: int, pages: int, page: int}
     */
    public function listFor(User $actor, string $sort, int $page, int $perPage = self::PAGE_SIZE): array
    {
        if (!$this->mayHaveLibrary($actor)) {
            return ['images' => [], 'total' => 0, 'pages' => 1, 'page' => 1];
        }

        $total = $this->countAll($actor->id);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($pages, max(1, $page));
        $order = $sort === 'name' ? 'i.label ASC, i.id ASC' : 'i.created_at DESC, i.id DESC';
        $rows = $this->database->fetchAll(
            'SELECT i.*, ' . self::USES . ' AS uses FROM {prefix}author_images i WHERE i.owner_id = :owner ORDER BY ' . $order
            . ' LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage),
            ['owner' => $actor->id],
        );

        return [
            'images' => array_map(fn (array $row): array => ['image' => $this->hydrate($row), 'uses' => (int) $row['uses']], $rows),
            'total' => $total,
            'pages' => $pages,
            'page' => $page,
        ];
    }

    /**
     * Every author's pictures for the staff screen, newest first, with the owner's display name.
     *
     * @return list<array{image: AuthorImage, uses: int, owner: string}>
     * @throws AuthorMediaException when the person does not administer the site
     */
    public function listAll(User $actor, int $ownerId, int $limit, int $offset): array
    {
        if (!$actor->can(Capability::ManageSite)) {
            throw new AuthorMediaException('That picture is not available.');
        }

        $rows = $this->database->fetchAll(
            'SELECT i.*, u.display_name AS owner_name, ' . self::USES . ' AS uses FROM {prefix}author_images i LEFT JOIN {prefix}users u ON u.id = i.owner_id'
            . ($ownerId > 0 ? ' WHERE i.owner_id = :owner' : '') . ' ORDER BY i.created_at DESC, i.id DESC LIMIT ' . max(1, min(100, $limit)) . ' OFFSET ' . max(0, $offset),
            $ownerId > 0 ? ['owner' => $ownerId] : [],
        );

        return array_map(fn (array $row): array => ['image' => $this->hydrate($row), 'uses' => (int) $row['uses'], 'owner' => (string) ($row['owner_name'] ?? '')], $rows);
    }

    /** Pictures held by one account, or by everyone when 0. */
    public function countAll(int $ownerId = 0): int
    {
        return (int) $this->database->fetchColumn(
            'SELECT COUNT(*) FROM {prefix}author_images' . ($ownerId > 0 ? ' WHERE owner_id = :owner' : ''),
            $ownerId > 0 ? ['owner' => $ownerId] : [],
        );
    }

    public function totalBytes(): int
    {
        return (int) $this->database->fetchColumn('SELECT COALESCE(SUM(size_bytes), 0) FROM {prefix}author_images');
    }

    /**
     * @return list<array{id: int, name: string}> the accounts that hold at least one picture
     */
    public function owners(): array
    {
        return array_map(
            static fn (array $row): array => ['id' => (int) $row['owner_id'], 'name' => (string) $row['display_name']],
            $this->database->fetchAll('SELECT DISTINCT i.owner_id, u.display_name FROM {prefix}author_images i JOIN {prefix}users u ON u.id = i.owner_id ORDER BY u.display_name'),
        );
    }

    /**
     * The stories showing a picture, the trash included, since restoring one brings its cover back.
     *
     * @return list<array{id: int, title: string, trashed: bool}>
     */
    public function storiesUsing(int $id): array
    {
        return array_map(
            static fn (array $row): array => ['id' => (int) $row['id'], 'title' => (string) $row['title'], 'trashed' => $row['trashed_at'] !== null],
            $this->database->fetchAll('SELECT id, title, trashed_at FROM {prefix}stories WHERE cover_image_id = :id ORDER BY title, id', ['id' => $id]),
        );
    }

    public function useCount(int $id): int
    {
        return (int) $this->database->fetchColumn('SELECT COUNT(*) FROM {prefix}stories WHERE cover_image_id = :id', ['id' => $id]);
    }

    /** The description to offer when the picture is chosen: its default one, else the one last written for it. */
    public function suggestion(AuthorImage $image): string
    {
        if ($image->defaultAlt !== '') {
            return $image->defaultAlt;
        }

        return (string) ($this->database->fetchColumn('SELECT cover_alt FROM {prefix}stories WHERE cover_image_id = :id ORDER BY updated_at DESC, id DESC LIMIT 1', ['id' => $image->id]) ?: '');
    }

    /**
     * @throws AuthorMediaException when the picture is not the person's to change
     */
    public function rename(User $actor, int $id, string $label, string $defaultAlt, string $ipAddress = ''): void
    {
        $image = $this->usableBy($actor, $id) ?? throw new AuthorMediaException('That picture is not available.');
        $label = $this->clean($label, self::LABEL_MAX);
        $defaultAlt = $this->clean($defaultAlt, StoryService::COVER_ALT_MAX);

        if ($label === $image->label && $defaultAlt === $image->defaultAlt) {
            return;
        }

        $this->database->transaction(function () use ($actor, $image, $label, $defaultAlt, $ipAddress): void {
            $this->database->execute('UPDATE {prefix}author_images SET label = :label, default_alt = :alt WHERE id = :id', ['label' => $label, 'alt' => $defaultAlt, 'id' => $image->id]);
            $this->audit->record($actor->id, 'media.rename', 'author_image', (string) $image->id, [], $ipAddress);
        });
    }

    /**
     * Deletes pictures. One that stories still show is kept unless they are told to let go of it, in which case they
     * lose their cover. Each picture is checked against the account; one that is not theirs is passed over.
     *
     * @param list<int> $ids
     * @return array{deleted: int, cleared: int, refused: int}
     */
    public function delete(User $actor, array $ids, bool $removeFromStories, string $ipAddress = ''): array
    {
        $result = ['deleted' => 0, 'cleared' => 0, 'refused' => 0];

        foreach (array_slice(array_values(array_unique($ids)), 0, BulkResult::LIMIT) as $id) {
            $image = $this->usableBy($actor, $id);

            if ($image === null) {
                continue;
            }

            $stories = array_column($this->storiesUsing($image->id), 'id');

            if ($stories !== [] && !$removeFromStories) {
                $result['refused']++;

                continue;
            }

            $this->database->transaction(function () use ($actor, $image, $stories, $ipAddress): void {
                foreach ($stories as $storyId) {
                    $this->database->execute(
                        "UPDATE {prefix}stories SET cover_file = '', cover_alt = '', cover_image_id = NULL, updated_at = :updated WHERE id = :id",
                        ['updated' => date('Y-m-d H:i:s'), 'id' => $storyId],
                    );
                    // Recorded per story, which is also what tells a page cache that the story's pages changed.
                    $this->audit->record($actor->id, 'story.cover', 'story', (string) $storyId, ['action' => 'remove'], $ipAddress);
                }

                $this->database->execute('DELETE FROM {prefix}author_images WHERE id = :id', ['id' => $image->id]);
                $this->audit->record($actor->id, 'media.delete', 'author_image', (string) $image->id, ['stories' => $stories], $ipAddress);
            });

            $this->removeFiles($image);
            $result['deleted']++;
            $result['cleared'] += count($stories);
        }

        return $result;
    }

    /** Removes the picture's row and files when no story uses it any more. Called after a story lets go of it. */
    public function releaseIfUnused(?int $id): void
    {
        $image = $id === null ? null : $this->find($id);

        if ($image === null || $this->useCount($image->id) > 0) {
            return;
        }

        $this->database->execute('DELETE FROM {prefix}author_images WHERE id = :id', ['id' => $image->id]);
        $this->removeFiles($image);
    }

    /** How many of the person's stories have a cover that is not in their library yet. */
    public function importableCount(User $actor): int
    {
        return (int) $this->database->fetchColumn("SELECT COUNT(*) FROM {prefix}stories WHERE owner_id = :owner AND cover_file <> '' AND cover_image_id IS NULL", ['owner' => $actor->id]);
    }

    /**
     * Adds the covers the person's stories already have to their library, without copying a file. They are on the disk
     * already, so the allowance does not refuse them, though they count towards it afterwards. Running it again adds
     * nothing twice.
     *
     * @return int how many stories were linked to a library picture
     */
    public function importCovers(User $actor, string $ipAddress = ''): int
    {
        if (!$this->mayHaveLibrary($actor)) {
            throw new AuthorMediaException('This account has no picture library.');
        }

        $linked = 0;
        $rows = $this->database->fetchAll("SELECT id, title, cover_file FROM {prefix}stories WHERE owner_id = :owner AND cover_file <> '' AND cover_image_id IS NULL ORDER BY id", ['owner' => $actor->id]);

        foreach ($rows as $row) {
            $file = (string) $row['cover_file'];

            if (!$this->store->exists($file)) {
                continue;
            }

            $this->database->transaction(function () use ($actor, $row, $file, $ipAddress, &$linked): void {
                $existing = $this->database->fetchOne('SELECT id, owner_id FROM {prefix}author_images WHERE file_name = :file', ['file' => $file]);

                if ($existing !== null && (int) $existing['owner_id'] !== $actor->id) {
                    return;
                }

                $id = $existing === null ? $this->insert($actor->id, $file, $this->clean((string) $row['title'], self::LABEL_MAX), '') : (int) $existing['id'];
                $this->database->execute('UPDATE {prefix}stories SET cover_image_id = :image WHERE id = :id', ['image' => $id, 'id' => (int) $row['id']]);
                $this->audit->record($actor->id, 'media.import', 'author_image', (string) $id, ['story' => (int) $row['id']], $ipAddress);
                $linked++;
            });
        }

        return $linked;
    }

    /** For account deletion: the pictures no story shows go; one a kept story shows stays with it. */
    public function forgetOwner(int $userId): void
    {
        foreach ($this->database->fetchAll('SELECT id FROM {prefix}author_images WHERE owner_id = :owner', ['owner' => $userId]) as $row) {
            $this->releaseIfUnused((int) $row['id']);
        }

        // A kept picture's name and description were the person's own words about it.
        $this->database->execute("UPDATE {prefix}author_images SET label = '', default_alt = '' WHERE owner_id = :owner", ['owner' => $userId]);
    }

    private function removeFiles(AuthorImage $image): void
    {
        // A story can name a file without pointing at the library, so the file stays while any story still shows it.
        if ((int) $this->database->fetchColumn('SELECT COUNT(*) FROM {prefix}stories WHERE cover_file = :file', ['file' => $image->fileName]) === 0) {
            $this->store->delete($image->fileName);
        }

        $this->hooks?->doAction('author_image_deleted', $image->id, $image->ownerId);
    }

    private function insert(int $ownerId, string $file, string $label, string $defaultAlt): int
    {
        [$width, $height] = $this->store->dimensions($file);
        [$thumbWidth, $thumbHeight] = $this->store->dimensions($file, true);

        return (int) $this->database->insertGetId(
            'INSERT INTO {prefix}author_images (owner_id, file_name, label, default_alt, width, height, thumb_width, thumb_height, size_bytes, created_at)
             VALUES (:owner, :file, :label, :alt, :w, :h, :tw, :th, :bytes, :created)',
            ['owner' => $ownerId, 'file' => $file, 'label' => $label, 'alt' => $defaultAlt, 'w' => $width, 'h' => $height, 'tw' => $thumbWidth, 'th' => $thumbHeight, 'bytes' => $this->store->bytes($file), 'created' => date('Y-m-d H:i:s')],
        );
    }

    private function clean(string $text, int $max): string
    {
        $text = mb_scrub($text, 'UTF-8');

        return mb_substr(trim((string) preg_replace('/[\p{Cc}\s]+/u', ' ', $text)), 0, $max, 'UTF-8');
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): AuthorImage
    {
        return new AuthorImage(
            id: (int) $row['id'],
            ownerId: (int) $row['owner_id'],
            fileName: (string) $row['file_name'],
            label: (string) $row['label'],
            defaultAlt: (string) $row['default_alt'],
            width: (int) $row['width'],
            height: (int) $row['height'],
            thumbWidth: (int) $row['thumb_width'],
            thumbHeight: (int) $row['thumb_height'],
            sizeBytes: (int) $row['size_bytes'],
            createdAt: new DateTimeImmutable((string) $row['created_at']),
        );
    }
}
