<?php

/**
 * The short step before a story is published while it has chapters still in draft, or none at all.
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
use LumoraFiction\Models\Story;

/** @var Story $story */
/** @var list<array{id: int, number: int, title: string, checked: bool}> $chapters the chapters not published yet */
/** @var bool $noChapters whether the story has no chapters at all */
/** @var bool $trusted whether publishing goes straight to readers, or is sent for approval */
/** @var string $csrfToken */
/** @var string $action */
/** @var string $backUrl */
/** @var string $addChapterUrl */

$count = count($chapters);
?>
<form method="post" action="<?= Html::e($action) ?>" class="lf-form lf-publish-step">
    <input type="hidden" name="csrf_token" value="<?= Html::e($csrfToken) ?>">
    <input type="hidden" name="chosen" value="1">

    <div class="lf-card">
        <h2><?= $trusted ? 'Publish' : 'Send for approval' ?>: <?= Html::e($story->title) ?></h2>

        <?php if ($noChapters): ?>
            <p class="lf-notice lf-notice--warning" role="note">This story has no chapters yet, so readers will not see it. Readers can only see a story once it has a published chapter. <a href="<?= Html::e($addChapterUrl) ?>">Add a chapter</a> first, or <?= $trusted ? 'publish' : 'send' ?> the story anyway and fill it in later.</p>
            <p>
                <button type="submit" class="lf-button" name="choice" value="only"><?= $trusted ? 'Publish anyway' : 'Send for approval anyway' ?></button>
                <a href="<?= Html::e($backUrl) ?>">Cancel</a>
            </p>
        <?php else: ?>
            <p class="lf-notice lf-notice--warning" role="note">This story has <?= $count === 1 ? '1 chapter that is still a draft' : $count . ' chapters that are still drafts' ?>. Readers can only see a story once it has a published chapter. A chapter you leave as a draft stays hidden, and you can publish it later from the story's chapters.</p>

            <fieldset class="lf-fieldset">
                <legend>Publish these chapters with the story</legend>
                <?php foreach ($chapters as $chapter): ?>
                    <div class="lf-choice">
                        <input type="checkbox" id="chapter_<?= (int) $chapter['id'] ?>" name="chapters[]" value="<?= (int) $chapter['id'] ?>"<?= $chapter['checked'] ? ' checked' : '' ?>>
                        <label for="chapter_<?= (int) $chapter['id'] ?>">Chapter <?= (int) $chapter['number'] ?><?= $chapter['title'] !== '' ? ': ' . Html::e($chapter['title']) : '' ?></label>
                    </div>
                <?php endforeach; ?>
            </fieldset>

            <p>
                <button type="submit" class="lf-button" name="choice" value="with"><?= $trusted ? 'Publish story and the ticked chapters' : 'Send for approval with the ticked chapters' ?></button>
                <button type="submit" class="lf-button lf-button--secondary" name="choice" value="only"><?= $trusted ? 'Publish the story only' : 'Send the story only' ?></button>
                <a href="<?= Html::e($backUrl) ?>">Cancel</a>
            </p>
        <?php endif; ?>
    </div>
</form>
