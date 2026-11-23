<?php

/**
 * The site's time zone and the list of zones a person can choose from.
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
use DateTimeInterface;
use DateTimeZone;
use LumoraFiction\Core\Configuration;
use LumoraFiction\Core\Database\Database;
use LumoraFiction\Core\Time\LocalTime;
use LumoraFiction\Models\Capability;
use LumoraFiction\Models\User;

/**
 * Zones are places (Europe/Helsinki), never fixed offsets, because an offset is wrong for half the year wherever daylight
 * saving applies. The list comes from the running PHP, so it never offers a zone this server cannot use.
 */
final class TimeZoneSettings
{
    public const DEFAULTS = ['site.timezone' => '', 'site.storage_timezone' => ''];

    /** The regions in the order they are listed; anything else (the "UTC" entry) comes last. */
    private const REGIONS = ['Africa', 'America', 'Antarctica', 'Arctic', 'Asia', 'Atlantic', 'Australia', 'Europe', 'Indian', 'Pacific'];

    public function __construct(
        private readonly Configuration $config,
        private readonly Database $database,
        private readonly AuditLogService $audit,
    ) {
    }

    /** The zone stored dates are in, recorded once; empty before the first request has recorded it. */
    public function storageZone(): string
    {
        $value = $this->config->setting('site.storage_timezone', '');

        return is_string($value) && LocalTime::isValid($value) ? $value : '';
    }

    /** The site's zone, or the storage zone while none was chosen or the chosen one is no longer known. */
    public function siteZone(): string
    {
        $value = $this->config->setting('site.timezone', '');

        return is_string($value) && LocalTime::isValid($value) ? $value : ($this->storageZone() !== '' ? $this->storageZone() : date_default_timezone_get());
    }

    /**
     * Records the storage zone the first time it is needed, as the zone PHP runs in, which is the zone every date stored so
     * far was written in. It is never changed afterwards.
     */
    public function recordStorageZone(): string
    {
        $recorded = $this->storageZone();

        if ($recorded !== '') {
            return $recorded;
        }

        $zone = date_default_timezone_get();
        $this->config->setSetting('site.storage_timezone', $zone);

        return $zone;
    }

    /**
     * @return array{errors: array<string, string>, value: string}
     */
    public function validate(string $input): array
    {
        $zone = trim($input);

        if (!LocalTime::isValid($zone)) {
            return ['errors' => ['time_zone' => 'Choose a time zone from the list, such as Europe/Helsinki.'], 'value' => $this->siteZone()];
        }

        return ['errors' => [], 'value' => $zone];
    }

    /**
     * @return bool whether the site's zone changed
     */
    public function save(string $zone, User $actor, string $ipAddress): bool
    {
        if (!$actor->can(Capability::ManageSite) || !LocalTime::isValid($zone) || $zone === $this->siteZone()) {
            return false;
        }

        $from = $this->siteZone();

        $this->database->transaction(function () use ($zone, $from, $actor, $ipAddress): void {
            $this->config->setSetting('site.timezone', $zone);
            $this->audit->record($actor->id, 'settings.timezone.update', 'settings', 'timezone', ['from' => $from, 'to' => $zone], $ipAddress);
        });

        return true;
    }

    /**
     * The zones to choose from, grouped by region, each written as a place with its offset on the given day, such as
     * "Helsinki (Europe), UTC+02:00". The offset is read for that day so a choice made in summer says summer time.
     *
     * @return array<string, list<array{value: string, label: string}>> region => choices, in region order
     */
    public static function grouped(?DateTimeInterface $at = null): array
    {
        $moment = $at === null ? new DateTimeImmutable('now') : DateTimeImmutable::createFromInterface($at);
        $groups = [];

        foreach (DateTimeZone::listIdentifiers() as $identifier) {
            $slash = strpos($identifier, '/');
            $region = $slash === false ? 'UTC' : substr($identifier, 0, $slash);
            $groups[$region][] = ['value' => $identifier, 'label' => self::label($identifier, $moment)];
        }

        $ordered = [];

        foreach ([...self::REGIONS, ...array_diff(array_keys($groups), self::REGIONS)] as $region) {
            if (isset($groups[$region])) {
                usort($groups[$region], static fn (array $a, array $b): int => strcmp($a['label'], $b['label']));
                $ordered[$region] = $groups[$region];
            }
        }

        return $ordered;
    }

    /**
     * The grouped list as flat options for a select, with the chosen one marked and, when asked, a first choice that means
     * "use the site's zone".
     *
     * @return list<array{value: string, label: string, group: string, selected: bool}>
     */
    public function options(string $selected, ?string $inheritLabel = null, ?DateTimeInterface $at = null): array
    {
        $options = [];

        if ($inheritLabel !== null) {
            $options[] = ['value' => '', 'label' => $inheritLabel, 'group' => '', 'selected' => $selected === ''];
        }

        foreach (self::grouped($at) as $region => $choices) {
            foreach ($choices as $choice) {
                $options[] = ['value' => $choice['value'], 'label' => $choice['label'], 'group' => $region, 'selected' => $choice['value'] === $selected];
            }
        }

        return $options;
    }

    /** The label for a zone on a day: the place first, then the region and the offset. */
    public static function label(string $identifier, DateTimeInterface $at): string
    {
        $zone = new DateTimeZone($identifier);
        $offset = $zone->getOffset($at);
        $sign = $offset < 0 ? '-' : '+';
        $absolute = abs($offset);
        $text = sprintf('UTC%s%02d:%02d', $sign, intdiv($absolute, 3600), intdiv($absolute % 3600, 60));
        $slash = strpos($identifier, '/');

        if ($slash === false) {
            return $identifier . ', ' . $text;
        }

        $place = str_replace('_', ' ', substr($identifier, (int) strrpos($identifier, '/') + 1));

        return $place . ' (' . substr($identifier, 0, $slash) . '), ' . $text;
    }

    /** "It is 21:30 in Helsinki now", so a wrong choice is obvious. */
    public function nowIn(string $identifier): string
    {
        $now = new DateTimeImmutable('now', new DateTimeZone($identifier));
        $slash = strrpos($identifier, '/');
        $place = str_replace('_', ' ', $slash === false ? $identifier : substr($identifier, $slash + 1));

        return 'It is ' . $now->format('H:i') . ' on ' . $now->format('j F') . ' in ' . $place . ' now.';
    }
}
