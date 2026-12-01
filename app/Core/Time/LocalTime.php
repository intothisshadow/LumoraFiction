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
use LumoraFiction\Helpers\Html;
use LumoraFiction\Services\TimeZoneSettings;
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

    /**
     * The words that say which zone a time of day is in, for a person who chose their own; empty for everyone else, who
     * sees the site's zone, and when there is no value. The offset is the one in force at that moment.
     */
    public static function zoneNote(mixed $stored): string
    {
        $moment = self::of($stored);

        return self::$person === null || $moment === null ? '' : 'Time zone: ' . TimeZoneSettings::label(self::$person->getName(), $moment);
    }

    /**
     * A stored value as a <time> element carrying the full machine value, or an empty string when there is none. A format
     * that shows a time of day also gets the zone note.
     */
    public static function element(mixed $stored, string $format): string
    {
        $moment = self::of($stored);

        if ($moment === null) {
            return '';
        }

        // An unescaped H, G, g or h in the format is a clock hour.
        $showsClock = preg_match('/(?<!\\\\)[HGgh]/', $format) === 1;

        return self::markup($moment->format($format), $moment->format('c'), $showsClock ? self::zoneNote($stored) : '');
    }

    /** The <time> element itself, from text a presenter has already formatted. Without a machine value only the text is given. */
    public static function markup(string $text, string $datetime, string $note = '', string $class = ''): string
    {
        $class = $class === '' ? '' : ' class="' . Html::e($class) . '"';

        if ($datetime === '') {
            return $class === '' ? Html::e($text) : '<span' . $class . '>' . Html::e($text) . '</span>';
        }

        return '<time' . $class . ' datetime="' . Html::e($datetime) . '"' . ($note === '' ? '' : ' title="' . Html::e($note) . '"') . '>' . Html::e($text) . '</time>';
    }

    private static function zone(string $identifier): ?DateTimeZone
    {
        return self::isValid($identifier) ? new DateTimeZone($identifier) : null;
    }
}
