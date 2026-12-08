<?php

/**
 * Renders admin screens inside the shared layout.
 *
 * @package LumoraFiction
 * @subpackage Admin
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later
 * @link https://coding.unloved-heart.net/scripts/lumorafiction
 * @source https://github.com/intothisshadow/LumoraFiction
 * @since 0.1.0
 */

declare(strict_types=1);

namespace LumoraFiction\Core\Admin;

use Closure;
use InvalidArgumentException;
use LumoraFiction\Core\Http\Response;
use LumoraFiction\Core\Security\Csrf;
use LumoraFiction\Models\Capability;
use LumoraFiction\Models\User;

/**
 * Views are plain PHP files that only print what they are given. Every response is marked private
 * and uncacheable: an admin page can hold a form token or details about the signed-in person.
 */
final class AdminView
{
    public function __construct(
        private readonly string $viewsPath,
        private readonly AdminMenu $menu,
        private readonly string $siteName,
        private readonly string $version,
        private readonly ?Closure $alertCount = null,
        private readonly ?Closure $notificationCount = null,
        private readonly ?Closure $maintenanceNotices = null,
        private readonly ?Closure $commentCount = null,
        private readonly ?Closure $updateAvailable = null,
        private readonly ?SidebarNotices $sidebarNotices = null,
    ) {
    }

    /**
     * @return list<array{key: string, message: string, url: string}>
     */
    private function sidebarNoticesFor(User $user): array
    {
        return $this->sidebarNotices?->forUser($user) ?? [];
    }

    /**
     * Numbers printed beside menu entries other than Alerts: the comments waiting for a decision, for whoever may moderate them.
     *
     * @return array<string, int>
     */
    private function menuCountsFor(User $user): array
    {
        $counts = $this->commentCount !== null && $user->can(Capability::WriteStories) ? ['comments' => ($this->commentCount)($user)] : [];

        // One, because the entry only needs to say that something is waiting there.
        if ($this->updateAvailable !== null && ($this->updateAvailable)($user)) {
            $counts['maintenance-updates'] = 1;
        }

        return $counts;
    }

    /**
     * Banners the layout prints above every admin screen while visitors are being turned away. Built here, once per
     * page, so no screen has to remember to show it.
     *
     * @return list<array{cause: string, message: string, link_label: string, url: string}>
     */
    private function maintenanceNoticesFor(User $user): array
    {
        return $this->maintenanceNotices !== null ? ($this->maintenanceNotices)($user) : [];
    }

    /**
     * The number of unread notifications the header shows, or null for anyone who has no inbox.
     */
    private function notificationCountFor(User $user): ?int
    {
        return $this->notificationCount !== null && $user->can(Capability::WriteStories) ? ($this->notificationCount)($user) : null;
    }

    /**
     * What the header shows beside "Alerts": the number of alerts needing attention, or null for anyone who may not see
     * them, so the link is absent from an Editor's or Author's page and not merely hidden.
     */
    private function alertCountFor(User $user): ?int
    {
        return $this->alertCount !== null && $user->can(Capability::ManageSite) ? ($this->alertCount)($user) : null;
    }

    /**
     * A screen inside the full layout, for a signed-in user.
     *
     * @param array<string, mixed> $data
     * @param list<array{type: string, message: string}> $flash
     */
    public function render(string $view, array $data, User $user, string $title, string $currentPath, array $flash = [], int $status = 200): Response
    {
        $content = $this->include($view, $data + ['assetVersion' => $this->version]);
        $alerts = $this->alertCountFor($user);

        return $this->respond($this->include('layout', [
            'title' => $title,
            'content' => $content,
            'user' => $user,
            'menu' => $this->menu->forUser($user, $currentPath, $alerts, $this->menuCountsFor($user)),
            'flash' => $flash,
            'siteName' => $this->siteName,
            'version' => $this->version,
            'signOutToken' => Csrf::token('admin_logout'),
            'alertCount' => $alerts,
            'notificationCount' => $this->notificationCountFor($user),
            'maintenanceNotices' => $this->maintenanceNoticesFor($user),
            'sidebarNotices' => $this->sidebarNoticesFor($user),
            'assetVersion' => $this->version,
        ]), $status);
    }

    /**
     * A screen whose body a plugin already built, shown inside the full layout. The caller is responsible for
     * escaping everything in $content, which is printed as it is.
     *
     * @param list<array{type: string, message: string}> $flash
     */
    public function renderContent(string $content, User $user, string $title, string $currentPath, array $flash = [], int $status = 200): Response
    {
        $alerts = $this->alertCountFor($user);

        return $this->respond($this->include('layout', [
            'title' => $title,
            'content' => $content,
            'user' => $user,
            'menu' => $this->menu->forUser($user, $currentPath, $alerts, $this->menuCountsFor($user)),
            'flash' => $flash,
            'siteName' => $this->siteName,
            'version' => $this->version,
            'signOutToken' => Csrf::token('admin_logout'),
            'alertCount' => $alerts,
            'notificationCount' => $this->notificationCountFor($user),
            'maintenanceNotices' => $this->maintenanceNoticesFor($user),
            'sidebarNotices' => $this->sidebarNoticesFor($user),
            'assetVersion' => $this->version,
        ]), $status);
    }

    /**
     * A piece of a screen, such as the chapter editor, returned as trusted markup for another view to print.
     *
     * @param array<string, mixed> $data
     */
    public function fragment(string $view, array $data): string
    {
        return $this->include($view, $data);
    }

    /**
     * A screen with no menu and no signed-in user, such as the sign-in page.
     *
     * @param array<string, mixed> $data
     */
    public function renderBare(string $view, array $data, string $title, int $status = 200): Response
    {
        return $this->respond($this->include('bare', [
            'title' => $title,
            'content' => $this->include($view, $data),
            'siteName' => $this->siteName,
            'assetVersion' => $this->version,
        ]), $status);
    }

    private function respond(string $html, int $status): Response
    {
        return Response::html($html, $status, ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow']);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function include(string $view, array $data): string
    {
        if (preg_match('/^[a-z][a-z0-9-]*\z/', $view) !== 1) {
            throw new InvalidArgumentException('Invalid view name.');
        }

        $file = $this->viewsPath . '/' . $view . '.php';

        if (!is_file($file)) {
            throw new InvalidArgumentException('Unknown view.');
        }

        // The view runs in a scope of its own that holds only the data it was given.
        $render = static function (string $__file, array $__data): string {
            extract($__data, EXTR_SKIP);
            ob_start();

            try {
                require $__file;
            } catch (\Throwable $exception) {
                ob_end_clean();

                throw $exception;
            }

            return (string) ob_get_clean();
        };

        return $render($file, $data);
    }
}
