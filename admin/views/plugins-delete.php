<?php

/**
 * Maintenance › Plugins: the page that asks before plugin folders are deleted.
 *
 * @package LumoraFiction
 * @subpackage Admin
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later
 * @link https://coding.unloved-heart.net/scripts/lumorafiction
 * @source https://github.com/intothisshadow/LumoraFiction
 * @since 1.6.0
 */

declare(strict_types=1);

use LumoraFiction\Helpers\Html;

/** @var list<array{slug: string, name: string, bundled: bool}> $rows only plugins that are turned off */
/** @var bool $anyBundled */
/** @var string $csrfToken */
/** @var string $action */
/** @var string $backUrl */
?>
<?php if ($rows === []): ?>
    <p>None of the selected plugins can be deleted. A plugin that is turned on must be turned off first.</p>
    <p><a href="<?= Html::e($backUrl) ?>">&larr; Back to plugins</a></p>
<?php else: ?>
    <form method="post" action="<?= Html::e($action) ?>" class="lf-form">
        <input type="hidden" name="csrf_token" value="<?= Html::e($csrfToken) ?>">
        <input type="hidden" name="bulk_action" value="delete">
        <input type="hidden" name="confirmed" value="1">

        <div class="lf-card">
            <h2>Delete <?= count($rows) === 1 ? 'this plugin' : 'these ' . count($rows) . ' plugins' ?>?</h2>
            <ul>
                <?php foreach ($rows as $row): ?>
                    <li>
                        <?= Html::e($row['name']) ?>
                        <input type="hidden" name="plugins[]" value="<?= Html::e($row['slug']) ?>">
                    </li>
                <?php endforeach; ?>
            </ul>
            <p>The plugin's files are removed from the plugins folder and cannot be brought back from here. What the plugin saved in the database (its settings, and any tables or items it made) is kept, so installing the plugin again finds it as it was.</p>
            <?php if ($anyBundled): ?>
                <p>At least one of these comes with Lumora Fiction, so updating the whole site later may put it back. It stays turned off until you turn it on.</p>
            <?php endif; ?>
            <p>
                <button type="submit" class="lf-button">Delete <?= count($rows) === 1 ? 'plugin' : 'plugins' ?></button>
                <a href="<?= Html::e($backUrl) ?>">Cancel</a>
            </p>
        </div>
    </form>
<?php endif; ?>
