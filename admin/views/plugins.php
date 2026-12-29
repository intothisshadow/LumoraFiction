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

/** @var list<array{slug: string, info: PluginInfo|null, active: bool, failure: string, problems: list<string>, manage: string, bundled: bool, readme: array{html: string|null, text: string, truncated: bool}|null}> $plugins */
/** @var string $csrfToken */
/** @var string $activateAction */
/** @var string $deactivateAction */
/** @var string $bulkAction */
/** @var string $assetVersion */
/** @var string $installAction */
/** @var string $checkAction */
/** @var string $updateAction */
/** @var bool $canInstall */
/** @var array<string, array<string, string>> $updates newer versions the last check found, by plugin slug */
/** @var int $maxUploadMegabytes */

$formId = 'plugin-bulk';
?>
<p class="lf-lead">Plugins add features to the site. Install one by copying its folder into the plugins folder of the site, or upload its ZIP below, then turn it on here. Only turn on plugins from sources you trust: a plugin can do anything the site itself can.</p>

<section class="lf-card lf-plugin-toolbar" aria-labelledby="lf-plugin-toolbar-title">
    <h2 id="lf-plugin-toolbar-title">Updates and bulk actions</h2>
    <form method="post" action="<?= Html::e($checkAction) ?>" class="lf-plugin-toolbar__check">
        <input type="hidden" name="csrf_token" value="<?= Html::e($csrfToken) ?>">
        <button type="submit" class="lf-button lf-button--secondary" aria-describedby="lf-plugin-check-hint">Check for updates</button>
        <p class="lf-hint" id="lf-plugin-check-hint">A plugin that says where it is published (an Update URI in its header) can be checked for a newer release on GitHub. Nothing is installed by checking.</p>
    </form>

    <?php if ($plugins !== []): ?>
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
    <?php endif; ?>
</section>

<?php if ($plugins === []): ?>
    <div class="lf-card">
        <p>No plugins are installed.</p>
    </div>
<?php else: ?>
    <ul class="lf-plugin-list">
        <?php foreach ($plugins as $plugin): ?>
            <?php $info = $plugin['info']; ?>
            <?php $name = $info !== null ? $info->name : $plugin['slug']; ?>
            <li class="lf-card lf-plugin-row<?= $plugin['active'] ? ' lf-plugin-row--active' : '' ?>">
                <div class="lf-plugin-row__select">
                    <input type="checkbox" name="plugins[]" value="<?= Html::e($plugin['slug']) ?>" form="<?= Html::e($formId) ?>" data-lf-select-item="plugins" aria-label="Select <?= Html::e($name) ?>">
                </div>

                <div class="lf-plugin-row__details">
                    <div class="lf-plugin-row__title">
                        <h2 class="lf-plugin-row__name"><?= Html::e($name) ?></h2>
                        <?php if ($info !== null): ?><span class="lf-plugin-row__version">Version <?= Html::e($info->version) ?></span><?php endif; ?>
                        <?php // Status is written out, never only a colour. ?>
                        <span class="lf-badge<?= $plugin['active'] ? '' : ' lf-badge--quiet' ?>"><?= $plugin['active'] ? 'Enabled' : 'Disabled' ?></span>
                        <?php if ($info !== null && $info->kind !== ''): ?><span class="lf-badge lf-badge--quiet"><?= Html::e($info->kind) ?></span><?php endif; ?>
                        <?php if ($plugin['bundled']): ?><span class="lf-badge lf-badge--quiet">Comes with Lumora Fiction</span><?php endif; ?>
                    </div>

                    <?php if ($info !== null): ?>
                        <?php if ($info->description !== ''): ?><p class="lf-plugin-row__description"><?= Html::e($info->description) ?></p><?php endif; ?>
                        <?php
                        $needs = implode(' and ', array_filter([
                            $info->requiresPhp !== '' ? 'PHP ' . $info->requiresPhp . '+' : '',
                            $info->requiresApp !== '' ? 'Lumora Fiction ' . $info->requiresApp . '+' : '',
                        ]));
                        $facts = array_filter([$info->author !== '' ? 'By ' . $info->author : '', $needs !== '' ? 'Needs ' . $needs : '']);
                        ?>
                        <?php if ($facts !== []): ?><p class="lf-hint lf-plugin-row__facts"><?= Html::e(implode(' · ', $facts)) ?></p><?php endif; ?>
                    <?php else: ?>
                        <p class="lf-hint">This plugin is turned on, but its folder is missing from the plugins folder.</p>
                    <?php endif; ?>

                    <?php if (isset($updates[$plugin['slug']])): ?>
                        <p class="lf-notice lf-notice--info" role="status">Version <?= Html::e($updates[$plugin['slug']]['version'] ?? '') ?> is available.</p>
                    <?php endif; ?>

                    <?php foreach ($plugin['problems'] as $problem): ?>
                        <p class="lf-notice lf-notice--warning" role="status"><?= Html::e($problem) ?></p>
                    <?php endforeach; ?>

                    <?php if ($plugin['failure'] !== ''): ?>
                        <p class="lf-notice lf-notice--error" role="status">It could not be loaded and was skipped: <?= Html::e($plugin['failure']) ?></p>
                    <?php endif; ?>

                    <?php if (($plugin['readme'] ?? null) !== null): ?>
                        <?php $readme = $plugin['readme']; $readmeName = $name; require __DIR__ . '/package-readme.php'; ?>
                    <?php endif; ?>
                </div>

                <div class="lf-plugin-row__actions">
                    <?php if (isset($updates[$plugin['slug']])): ?>
                        <form method="post" action="<?= Html::e($updateAction) ?>">
                            <input type="hidden" name="csrf_token" value="<?= Html::e($csrfToken) ?>">
                            <input type="hidden" name="plugin" value="<?= Html::e($plugin['slug']) ?>">
                            <button type="submit" class="lf-button">Update<span class="lf-visually-hidden"> <?= Html::e($name) ?> to <?= Html::e($updates[$plugin['slug']]['version'] ?? '') ?></span></button>
                        </form>
                    <?php endif; ?>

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

<section class="lf-card lf-plugin-install" aria-labelledby="lf-plugin-install-title">
    <h2 id="lf-plugin-install-title">Install or update a plugin</h2>
    <?php if (!$canInstall): ?>
        <p>Uploading plugins is not available on this site, because the plugins folder cannot be written to by the web server or uploading was switched off in the site's configuration file. Copy the plugin's folder into the plugins folder instead.</p>
    <?php else: ?>
        <form method="post" action="<?= Html::e($installAction) ?>" enctype="multipart/form-data" class="lf-form">
            <input type="hidden" name="csrf_token" value="<?= Html::e($csrfToken) ?>">
            <div class="lf-field">
                <label for="lf-plugin-zip">Plugin ZIP</label>
                <input type="file" id="lf-plugin-zip" name="plugin_zip" accept=".zip,application/zip" required aria-describedby="lf-plugin-zip-hint">
                <p class="lf-hint" id="lf-plugin-zip-hint">One folder named like the plugin, with its main file inside, up to <?= (int) $maxUploadMegabytes ?> MB. A plugin with a name that is already installed is updated, keeping its saved settings and data; a new one is left off until you turn it on. The ZIP is checked completely before anything is written.</p>
            </div>
            <div class="lf-choice">
                <input type="checkbox" id="lf-plugin-older" name="allow_older" value="1">
                <label for="lf-plugin-older">Install it even if it is the same version or older than the one installed</label>
            </div>
            <p><button type="submit" class="lf-button">Install or update</button></p>
        </form>
    <?php endif; ?>
</section>
