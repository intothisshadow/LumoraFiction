<?php

/**
 * Maintenance › Plugins: the installed plugins, whether each is on, and what can be done with several at once.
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
use LumoraFiction\Core\Plugin\PluginInfo;
use LumoraFiction\Helpers\Html;

/** @var list<array{slug: string, info: PluginInfo|null, active: bool, failure: string, problems: list<string>, manage: string, bundled: bool}> $plugins */
/** @var string $csrfToken */
/** @var string $activateAction */
/** @var string $deactivateAction */
/** @var string $bulkAction */
/** @var string $assetVersion */

$formId = 'plugin-bulk';
?>
<p class="lf-lead">Plugins add features to the site. Install one by copying its folder into the plugins folder of the site, then turn it on here. Only turn on plugins from sources you trust: a plugin can do anything the site itself can.</p>

<?php if ($plugins === []): ?>
    <div class="lf-card">
        <p>No plugins are installed.</p>
    </div>
<?php else: ?>
    <form method="post" action="<?= Html::e($bulkAction) ?>" id="<?= Html::e($formId) ?>">
        <input type="hidden" name="csrf_token" value="<?= Html::e($csrfToken) ?>">
    </form>

    <div class="lf-bulk lf-bulk--plugins" role="group" aria-label="Actions for the selected plugins">
        <p class="lf-choice lf-bulk__all">
            <input type="checkbox" data-lf-select-all="plugins" form="<?= Html::e($formId) ?>" aria-label="Select all plugins" hidden>
            <span class="lf-visually-hidden" data-lf-select-fallback>Tick the plugins to change.</span>
        </p>
        <span class="lf-bulk__count" data-lf-selected-count="plugins" role="status" aria-live="polite" hidden>None selected</span>
        <button type="submit" form="<?= Html::e($formId) ?>" name="bulk_action" value="activate" class="lf-button lf-button--secondary">Turn on selected</button>
        <button type="submit" form="<?= Html::e($formId) ?>" name="bulk_action" value="deactivate" class="lf-button lf-button--secondary">Turn off selected</button>
        <button type="submit" form="<?= Html::e($formId) ?>" name="bulk_action" value="delete" class="lf-button lf-button--secondary">Delete selected</button>
    </div>

    <ul class="lf-plugin-list">
        <?php foreach ($plugins as $plugin): ?>
            <?php $info = $plugin['info']; ?>
            <?php $name = $info !== null ? $info->name : $plugin['slug']; ?>
            <li class="lf-card lf-plugin-card<?= $plugin['active'] ? ' lf-plugin-card--active' : '' ?>">
                <h2 class="lf-plugin-card__name">
                    <input type="checkbox" name="plugins[]" value="<?= Html::e($plugin['slug']) ?>" form="<?= Html::e($formId) ?>" data-lf-select-item="plugins" aria-label="Select <?= Html::e($name) ?>">
                    <?= Html::e($name) ?>
                </h2>
                <p class="lf-plugin-card__badges">
                    <?php // Status is written out, never only a colour. ?>
                    <span class="lf-badge<?= $plugin['active'] ? '' : ' lf-badge--quiet' ?>"><?= $plugin['active'] ? 'Enabled' : 'Disabled' ?></span>
                    <?php if ($info !== null && $info->kind !== ''): ?><span class="lf-badge lf-badge--quiet"><?= Html::e($info->kind) ?></span><?php endif; ?>
                    <?php if ($plugin['bundled']): ?><span class="lf-badge lf-badge--quiet">Comes with Lumora Fiction</span><?php endif; ?>
                </p>

                <?php if ($info !== null): ?>
                    <p class="lf-hint">
                        Version <?= Html::e($info->version) ?><?= $info->author !== '' ? ' &middot; by ' . Html::e($info->author) : '' ?>
                    </p>
                    <?php if ($info->description !== ''): ?><p class="lf-plugin-card__description"><?= Html::e($info->description) ?></p><?php endif; ?>
                    <?php if ($info->requiresPhp !== '' || $info->requiresApp !== ''): ?>
                        <p class="lf-hint">Needs <?= Html::e(implode(' and ', array_filter([
                            $info->requiresPhp !== '' ? 'PHP ' . $info->requiresPhp . '+' : '',
                            $info->requiresApp !== '' ? 'Lumora Fiction ' . $info->requiresApp . '+' : '',
                        ]))) ?></p>
                    <?php endif; ?>
                <?php else: ?>
                    <p class="lf-hint">This plugin is turned on, but its folder is missing from the plugins folder.</p>
                <?php endif; ?>

                <?php foreach ($plugin['problems'] as $problem): ?>
                    <p class="lf-notice lf-notice--warning" role="status"><?= Html::e($problem) ?></p>
                <?php endforeach; ?>

                <?php if ($plugin['failure'] !== ''): ?>
                    <p class="lf-notice lf-notice--error" role="status">It could not be loaded and was skipped: <?= Html::e($plugin['failure']) ?></p>
                <?php endif; ?>

                <div class="lf-plugin-card__actions">
                    <?php if ($plugin['manage'] !== ''): ?>
                        <a class="lf-button lf-button--secondary" href="<?= Html::e(AdminUrl::to($plugin['manage'])) ?>">Manage<span class="lf-visually-hidden"> <?= Html::e($name) ?></span></a>
                    <?php endif; ?>

                    <?php if ($plugin['active']): ?>
                        <form method="post" action="<?= Html::e($deactivateAction) ?>">
                            <input type="hidden" name="csrf_token" value="<?= Html::e($csrfToken) ?>">
                            <input type="hidden" name="plugin" value="<?= Html::e($plugin['slug']) ?>">
                            <button type="submit" class="lf-button lf-button--secondary">Turn off<span class="lf-visually-hidden"> <?= Html::e($name) ?></span></button>
                        </form>
                    <?php else: ?>
                        <?php if ($plugin['problems'] === []): ?>
                            <form method="post" action="<?= Html::e($activateAction) ?>">
                                <input type="hidden" name="csrf_token" value="<?= Html::e($csrfToken) ?>">
                                <input type="hidden" name="plugin" value="<?= Html::e($plugin['slug']) ?>">
                                <button type="submit" class="lf-button">Turn on<span class="lf-visually-hidden"> <?= Html::e($name) ?></span></button>
                            </form>
                        <?php endif; ?>
                        <?php if ($info !== null): ?>
                            <form method="post" action="<?= Html::e($bulkAction) ?>">
                                <input type="hidden" name="csrf_token" value="<?= Html::e($csrfToken) ?>">
                                <input type="hidden" name="bulk_action" value="delete">
                                <input type="hidden" name="plugins[]" value="<?= Html::e($plugin['slug']) ?>">
                                <button type="submit" class="lf-button lf-button--secondary">Delete<span class="lf-visually-hidden"> <?= Html::e($name) ?></span></button>
                            </form>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>

    <script src="<?= Html::e(AdminUrl::asset('js/bulk-select.js', $assetVersion ?? '')) ?>" defer></script>
<?php endif; ?>
