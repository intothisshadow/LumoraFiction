<?php

/**
 * The page that asks before a theme or plugin is updated from its GitHub release.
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

/** @var string $heading */
/** @var string $name */
/** @var string $installed */
/** @var string $available */
/** @var string|null $notesHtml safe HTML from the release notes cleaner, or null when they could not be read */
/** @var string $notesText the release notes as plain text, used only when notesHtml is null */
/** @var string $releaseUrl */
/** @var string $note what will happen */
/** @var bool $bundled */
/** @var string $csrfToken */
/** @var string $action */
/** @var array<string, string> $fields hidden fields to send back */
/** @var string $backUrl */
?>
<form method="post" action="<?= Html::e($action) ?>" class="lf-form">
    <input type="hidden" name="csrf_token" value="<?= Html::e($csrfToken) ?>">
    <input type="hidden" name="confirmed" value="1">
    <?php foreach ($fields as $field => $value): ?>
        <input type="hidden" name="<?= Html::e($field) ?>" value="<?= Html::e($value) ?>">
    <?php endforeach; ?>

    <div class="lf-card">
        <h2><?= Html::e($heading) ?></h2>
        <dl class="lf-package-versions">
            <div><dt>Installed</dt><dd><?= Html::e($installed) ?></dd></div>
            <div><dt>New</dt><dd><?= Html::e($available) ?></dd></div>
        </dl>
        <p><?= Html::e($note) ?></p>
        <?php if ($bundled): ?>
            <p>This one comes with Lumora Fiction. A later update of the whole site keeps your copy while its version is higher than the one that release ships, and otherwise puts the bundled copy back.</p>
        <?php endif; ?>
        <?php if ($notesHtml !== null && $notesHtml !== ''): ?>
            <h3>What changed</h3>
            <div class="lf-release-notes"><?= $notesHtml ?></div>
        <?php elseif ($notesText !== ''): ?>
            <h3>What changed</h3>
            <pre class="lf-release-notes"><?= Html::e($notesText) ?></pre>
        <?php endif; ?>
        <?php if ($releaseUrl !== ''): ?>
            <p><a href="<?= Html::e($releaseUrl) ?>" target="_blank" rel="noopener noreferrer">View the release on GitHub<span class="lf-visually-hidden"> (opens in a new tab)</span></a></p>
        <?php endif; ?>
        <p>
            <button type="submit" class="lf-button">Update to <?= Html::e($available) ?></button>
            <a href="<?= Html::e($backUrl) ?>">Cancel</a>
        </p>
    </div>
</form>
