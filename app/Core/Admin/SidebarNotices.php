<?php

/**
 * Short notices printed under the admin menu on every screen, offered to plugins through a filter.
 *
 * @package LumoraFiction
 * @subpackage Admin
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later
 * @link https://coding.unloved-heart.net/scripts/lumorafiction
 * @source https://github.com/intothisshadow/LumoraFiction
 * @since 1.7.0
 */

declare(strict_types=1);

namespace LumoraFiction\Core\Admin;

use LumoraFiction\Core\Hooks\HookManager;
use LumoraFiction\Models\Capability;
use LumoraFiction\Models\SiteAlert;
use LumoraFiction\Models\User;
use Throwable;

/**
 * A reminder an Administrator reads without opening Alerts. Core owns the markup and the checks, so a plugin only
 * supplies plain text and an admin path, and can never print its own HTML into every admin page.
 */
final class SidebarNotices
{
    public const FILTER = 'admin_sidebar_notices';

    public const MESSAGE_MAX = 120;

    /** A plugin left out of every page must not be able to fill the sidebar either. */
    public const LIMIT = 5;

    public function __construct(private readonly HookManager $hooks)
    {
    }

    /**
     * @return list<array{key: string, message: string, url: string}>
     */
    public function forUser(User $user): array
    {
        // Asked only for Administrators, so a plugin cannot show site problems to an Editor or Author by mistake.
        if (!$user->can(Capability::ManageSite)) {
            return [];
        }

        try {
            $collected = $this->hooks->applyFilters(self::FILTER, [], $user);
        } catch (Throwable $exception) {
            error_log('A plugin failed while adding an admin sidebar notice: ' . $exception->getMessage());

            return [];
        }

        $notices = [];
        $keys = [];

        foreach (is_array($collected) ? $collected : [] as $item) {
            $notice = self::read($item);

            if ($notice === null || isset($keys[$notice['key']])) {
                continue;
            }

            $keys[$notice['key']] = true;
            $notices[] = $notice;

            if (count($notices) === self::LIMIT) {
                break;
            }
        }

        return $notices;
    }

    /**
     * @return array{key: string, message: string, url: string}|null null for anything malformed, which is dropped
     */
    public static function read(mixed $item): ?array
    {
        if (!is_array($item)) {
            return null;
        }

        $key = $item['key'] ?? null;
        $message = $item['message'] ?? null;
        $path = $item['path'] ?? '';
        $anchor = $item['anchor'] ?? '';

        if (!is_string($key) || !SiteAlert::validKey($key) || !is_string($message) || !is_string($path) || !is_string($anchor)) {
            return null;
        }

        $message = trim($message);

        if ($message === '' || mb_strlen($message) > self::MESSAGE_MAX || !SiteAlert::validPath($path)) {
            return null;
        }

        if ($anchor !== '' && preg_match('/^[a-z][a-z0-9_-]{0,63}\z/', $anchor) !== 1) {
            return null;
        }

        return ['key' => $key, 'message' => $message, 'url' => AdminUrl::to($path) . ($anchor === '' ? '' : '#' . $anchor)];
    }
}
