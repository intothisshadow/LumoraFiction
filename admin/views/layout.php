<?php

/**
 * The admin page frame: header, menu, messages, and footer around a screen's content.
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

use LumoraFiction\Core\Admin\AdminUrl;
use LumoraFiction\Helpers\Html;
use LumoraFiction\Models\User;

/** @var string $title */
/** @var string $content trusted markup produced by another view, not user input */
/** @var User $user */
/** @var list<array{slug: string, label: string, url: string, current: bool, open: bool, count: int|null, children: list<array{label: string, url: string, current: bool, count: int|null, heading?: bool}>}> $menu */
/** @var list<array{type: string, message: string}> $flash */
/** @var string $siteName */
/** @var string $version */
/** @var string $signOutToken */
/** @var string $assetVersion */
/** @var int|null $alertCount alerts needing attention; null for anyone who may not see alerts */
/** @var int|null $notificationCount unread notifications; null for anyone who has no inbox */
/** @var list<array{cause: string, message: string, link_label: string, url: string}> $maintenanceNotices why visitors are being turned away, empty when they are not */
/** @var list<array{key: string, message: string, url: string}> $sidebarNotices short reminders under the menu, for Administrators only */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= Html::e($title) ?> &lsaquo; <?= Html::e($siteName) ?></title>
    <script src="<?= Html::e(AdminUrl::asset('js/theme-init.js', $assetVersion)) ?>"></script>
    <link rel="stylesheet" href="<?= Html::e(AdminUrl::asset('css/admin.css', $assetVersion)) ?>">
</head>
<body class="lf-admin">
    <a class="lf-skip-link" href="#lf-main">Skip to content</a>

    <header class="lf-admin__header">
        <p class="lf-admin__brand"><a href="<?= Html::e(AdminUrl::to()) ?>"><?= Html::e($siteName) ?></a> <span class="lf-admin__version">Lumora Fiction <?= Html::e($version) ?></span></p>

        <div class="lf-admin__tools">
            <a class="lf-button lf-button--quiet lf-admin__site-link" href="<?= Html::e(AdminUrl::site()) ?>" target="_blank" rel="noopener">View site<span class="lf-visually-hidden"> (opens in a new tab)</span></a>
            <a class="lf-button lf-button--quiet lf-admin__account-link" href="<?= Html::e(AdminUrl::account()) ?>">My account</a>
            <?php if ($notificationCount !== null && $notificationCount > 0): ?>
                <a class="lf-button lf-button--quiet lf-notification-link" href="<?= Html::e(AdminUrl::to('notifications')) ?>">Notifications<span class="lf-notification-link__count"> (<?= (int) $notificationCount ?>)</span></a>
            <?php endif; ?>
            <?php if ($alertCount !== null && $alertCount > 0): ?>
                <a class="lf-button lf-button--quiet lf-alert-link" href="<?= Html::e(AdminUrl::to('maintenance/alerts')) ?>">Alerts<span class="lf-alert-link__count"> (<?= (int) $alertCount ?>)</span></a>
            <?php endif; ?>
            <button type="button" class="lf-button lf-button--quiet" data-lf-theme-toggle aria-pressed="false" hidden>Dark mode</button>

            <form class="lf-admin__signout" method="post" action="<?= Html::e(AdminUrl::to('logout')) ?>">
                <input type="hidden" name="csrf_token" value="<?= Html::e($signOutToken) ?>">
                <span class="lf-admin__user">Signed in as <strong><?= Html::e($user->displayName) ?></strong> (<?= Html::e($user->role->label()) ?>)</span>
                <button type="submit" class="lf-button lf-button--quiet">Sign out</button>
            </form>
        </div>
    </header>

    <?php foreach ($maintenanceNotices as $banner): ?>
        <div class="lf-notice lf-notice--warning lf-maintenance-banner lf-maintenance-banner--<?= Html::e($banner['cause']) ?>" role="status">
            <strong>Offline for visitors.</strong> <?= Html::e($banner['message']) ?> <a href="<?= Html::e($banner['url']) ?>"><?= Html::e($banner['link_label']) ?></a>
        </div>
    <?php endforeach; ?>

    <div class="lf-admin__body">
        <nav class="lf-admin__nav" aria-label="Admin menu">
            <?php $menuEdge = 'top'; require __DIR__ . '/menu-all-toggle.php'; ?>
            <ul class="lf-menu" id="lf-admin-menu">
                <?php foreach ($menu as $item): ?>
                    <li class="lf-menu__item<?= $item['children'] !== [] ? ' lf-menu__item--parent' : '' ?><?= $item['open'] ? ' is-open' : '' ?>">
                        <a href="<?= Html::e($item['url']) ?>"<?= $item['current'] ? ' aria-current="page"' : '' ?>><?= Html::e($item['label']) ?><?php if ($item['count'] !== null): ?><span class="lf-menu__count"> (<?= (int) $item['count'] ?>)</span><?php endif; ?></a>
                        <?php if ($item['children'] !== []): ?>
                            <button type="button" class="lf-menu__toggle" data-lf-menu-toggle="<?= Html::e($item['slug']) ?>" aria-controls="lf-menu-sub-<?= Html::e($item['slug']) ?>" aria-expanded="true" hidden>
                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M6 9l6 6 6-6"/></svg>
                                <span class="lf-visually-hidden"><?= Html::e($item['label']) ?> sub pages</span>
                            </button>
                            <ul class="lf-menu__children" id="lf-menu-sub-<?= Html::e($item['slug']) ?>">
                                <?php foreach ($item['children'] as $child): ?>
                                    <?php if ($child['heading'] ?? false): ?>
                                        <li class="lf-menu__heading"><?= Html::e($child['label']) ?></li>
                                        <?php continue; ?>
                                    <?php endif; ?>
                                    <li><a href="<?= Html::e($child['url']) ?>"<?= $child['current'] ? ' aria-current="page"' : '' ?>><?= Html::e($child['label']) ?><?php if (($child['count'] ?? null) !== null): ?><span class="lf-menu__count"> (<?= (int) $child['count'] ?>)</span><?php endif; ?></a></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php $menuEdge = 'bottom'; require __DIR__ . '/menu-all-toggle.php'; ?>
            <?php if ($sidebarNotices !== []): ?>
                <ul class="lf-sidebar-notices" aria-label="Reminders">
                    <?php foreach ($sidebarNotices as $notice): ?>
                        <li class="lf-sidebar-notice" data-lf-notice="<?= Html::e($notice['key']) ?>"><a href="<?= Html::e($notice['url']) ?>"><?= Html::e($notice['message']) ?></a></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </nav>
        <script src="<?= Html::e(AdminUrl::asset('js/admin-menu.js', $assetVersion)) ?>"></script>

        <main id="lf-main" class="lf-admin__main" tabindex="-1">
            <h1><?= Html::e($title) ?></h1>

            <?php foreach ($flash as $message): ?>
                <p class="lf-notice lf-notice--<?= Html::e($message['type']) ?>" role="<?= in_array($message['type'], ['error', 'warning'], true) ? 'alert' : 'status' ?>"><?= Html::e($message['message']) ?></p>
            <?php endforeach; ?>

            <?= $content ?>
        </main>
    </div>

    <footer class="lf-admin__footer">
        <p>Lumora Fiction <?= Html::e($version) ?></p>
    </footer>

    <script src="<?= Html::e(AdminUrl::asset('js/admin.js', $assetVersion)) ?>" defer></script>
</body>
</html>
