<?php

/**
 * How much picture space each author's library may take.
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
use LumoraFiction\Models\Capability;
use LumoraFiction\Models\User;

final class AuthorMediaSettings
{
    public const DEFAULT_ALLOWANCE_MB = 50;

    public const MAX_ALLOWANCE_MB = 100000;

    public const DEFAULTS = ['media.allowance_mb' => self::DEFAULT_ALLOWANCE_MB];

    public function __construct(
        private readonly Configuration $config,
        private readonly Database $database,
        private readonly AuditLogService $audit,
    ) {
    }

    /** Megabytes per author, 0 for no limit. A damaged value falls back to the default, never to no limit. */
    public static function allowanceMb(Configuration $config): int
    {
        $value = $config->setting('media.allowance_mb', self::DEFAULT_ALLOWANCE_MB);

        return is_int($value) && $value >= 0 && $value <= self::MAX_ALLOWANCE_MB ? $value : self::DEFAULT_ALLOWANCE_MB;
    }

    /**
     * @return array{allowance_mb: int}
     */
    public function current(): array
    {
        return ['allowance_mb' => self::allowanceMb($this->config)];
    }

    /**
     * @return array{errors: array<string, string>, values: array{allowance_mb: int}}
     */
    public function validate(string $allowance): array
    {
        $allowance = trim($allowance);

        if (preg_match('/^\d{1,6}\z/', $allowance) === 1 && (int) $allowance <= self::MAX_ALLOWANCE_MB) {
            return ['errors' => [], 'values' => ['allowance_mb' => (int) $allowance]];
        }

        return ['errors' => ['allowance_mb' => 'Enter a whole number of megabytes from 0 to ' . number_format(self::MAX_ALLOWANCE_MB) . '. Use 0 for no limit.'], 'values' => $this->current()];
    }

    /**
     * @param array{allowance_mb: int} $values
     * @return list<string> the names of the settings that changed
     */
    public function save(array $values, User $actor, string $ipAddress): array
    {
        $before = self::allowanceMb($this->config);

        if (!$actor->can(Capability::ManageSite) || $values['allowance_mb'] === $before) {
            return [];
        }

        $this->database->transaction(function () use ($values, $before, $actor, $ipAddress): void {
            $this->config->setSetting('media.allowance_mb', $values['allowance_mb']);
            $this->audit->record($actor->id, 'settings.media.update', 'settings', 'media', ['media.allowance_mb' => ['from' => $before, 'to' => $values['allowance_mb']]], $ipAddress);
        });

        return ['media.allowance_mb'];
    }
}
