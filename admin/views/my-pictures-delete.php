<?php

/**
 * Asks before deleting library pictures, naming the stories that show each one.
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

use LumoraFiction\Core\Time\LocalTime;
use LumoraFiction\Helpers\Html;

/** @var list<array{image: \LumoraFiction\Models\AuthorImage, thumb: string, stories: list<array{id: int, title: string, trashed: bool}>}> $items */
/** @var int $used how many of the pictures are still used by a story */
/** @var string $csrfToken */
/** @var string $action */
/** @var string $backUrl */
/** @var string $storiesUrl */

$count = count($items);
?>
<form method="post" action="<?= Html::e($action) ?>" class="lf-form">
    <input type="hidden" name="csrf_token" value="<?= Html::e($csrfToken) ?>">
    <input type="hidden" name="confirmed" value="1">

    <div class="lf-card">
        <h2>Delete <?= $count === 1 ? 'this picture' : 'these ' . $count . ' pictures' ?>?</h2>
        <ul class="lf-media-delete">
            <?php foreach ($items as $item): ?>
                <li>
                    <input type="hidden" name="ids[]" value="<?= (int) $item['image']->id ?>">
                    <img src="<?= Html::e($item['thumb']) ?>" width="<?= (int) $item['image']->thumbWidth ?>" height="<?= (int) $item['image']->thumbHeight ?>" alt="">
                    <span><?= Html::e($item['image']->label !== '' ? $item['image']->label : 'Picture added ' . LocalTime::format($item['image']->createdAt, 'j M Y')) ?></span>
                    <?php if ($item['stories'] === []): ?>
                        <span class="lf-hint">No story uses it.</span>
                    <?php else: ?>
                        <span class="lf-hint">Used by <?= count($item['stories']) ?> <?= count($item['stories']) === 1 ? 'story' : 'stories' ?>:
                            <?php foreach ($item['stories'] as $index => $story): ?><?= $index > 0 ? ', ' : '' ?><?php if ($story['trashed']): ?><?= Html::e($story['title']) ?> (in the trash)<?php else: ?><a href="<?= Html::e($storiesUrl . '/' . $story['id']) ?>"><?= Html::e($story['title']) ?></a><?php endif; ?><?php endforeach; ?>
                        </span>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>

        <?php if ($used > 0): ?>
            <div class="lf-choice">
                <input type="checkbox" id="remove_from_stories" name="remove_from_stories" value="1" aria-describedby="remove_from_stories_hint">
                <label for="remove_from_stories">Also remove <?= $used === 1 ? 'it' : 'them' ?> from the stories that use <?= $used === 1 ? 'it' : 'them' ?></label>
                <p class="lf-hint" id="remove_from_stories_hint">Those stories lose their cover and its description. Leave this unticked to keep the pictures that stories still show and delete only the others.</p>
            </div>
        <?php endif; ?>

        <p>This removes the files from the site and cannot be undone.</p>
        <p>
            <button type="submit" class="lf-button">Delete</button>
            <a href="<?= Html::e($backUrl) ?>">Cancel</a>
        </p>
    </div>
</form>
