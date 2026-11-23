<?php

/**
 * Shows a stored date and time in the time zone of the person looking at it.
 *
 * @package LumoraFiction
 * @subpackage Time
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later
 * @link https://coding.unloved-heart.net/scripts/lumorafiction
 * @source https://github.com/intothisshadow/LumoraFiction
 * @since 1.6.0
 */

declare(strict_types=1);

namespace LumoraFiction\Core\Time;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Throwable;

/**
 * Three zones, never mixed up. The storage zone is the one PHP runs in, so every date written to the database and read
 * back is in it; it never changes after it was recorded, because changing it would shift every stored date. The site zone
 * is the default for what a person is shown, and a signed-in person's own zone replaces it for them. Only display goes
 * through here: nothing that is stored, signed, compared or sent to another system should. Static because templates and
 * presenters need it without a container, like the form tokens.
 */
final class LocalTime
{
    private static ?DateTimeZone $storage = null;

    private static ?DateTimeZone $site = null;

    private static ?DateTimeZone $person = null;

    /**
     * @param string $storage the zone stored dates are in
     * @param string $site the zone shown to anyone who has not chosen their own; an unknown name falls back to storage
     */
    public static function configure(string $storage, string $site): void
    {
        self::$storage = self::zone($storage) ?? new DateTimeZone(date_default_timezone_get());
        self::$site = self::zone($site) ?? self::$storage;
        self::$person = null;
    }

    /** The signed-in person's own choice for this request, or null for "use the site's". An unknown name counts as no choice. */
    public static function person(?string $zone): void
    {
        self::$person = $zone === null || $zone === '' ? null : self::zone($zone);
    }

    public static function reset(): void
    {
        self::$storage = null;
        self::$site = null;
        self::$person = null;
    }

    public static function isValid(string $identifier): bool
    {
        return $identifier !== '' && in_array($identifier, DateTimeZone::listIdentifiers(), true);
    }

    public static function storageZone(): DateTimeZone
    {
        return self::$storage ?? new DateTimeZone(date_default_timezone_get());
    }

    public static function siteZone(): DateTimeZone
    {
        return self::$site ?? self::storageZone();
    }

    /** The zone dates are shown in right now: the person's, else the site's. */
    public static function displayZone(): DateTimeZone
    {
        return self::$person ?? self::siteZone();
    }

    /**
     * A stored value as the same moment in the display zone, or null when there is none. A string is a stored value and is
     * read in the storage zone; a date object already is a moment, so it is only moved.
     */
    public static function of(mixed $stored): ?DateTimeImmutable
    {
        if ($stored instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($stored)->setTimezone(self::displayZone());
        }

        if (is_int($stored)) {
            return (new DateTimeImmutable('@' . $stored))->setTimezone(self::displayZone());
        }

        if (!is_string($stored) || trim($stored) === '') {
            return null;
        }

        try {
            return (new DateTimeImmutable($stored, self::storageZone()))->setTimezone(self::displayZone());
        } catch (Throwable) {
            return null;
        }
    }

    /** The value formatted in the display zone, or an empty string when there is none. */
    public static function format(mixed $stored, string $format): string
    {
        return self::of($stored)?->format($format) ?? '';
    }

    private static function zone(string $identifier): ?DateTimeZone
    {
        return self::isValid($identifier) ? new DateTimeZone($identifier) : null;
    }
}
