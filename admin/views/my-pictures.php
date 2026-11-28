<?php

/**
 * An author's own picture library: upload, name and describe, and delete.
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

use LumoraFiction\Core\Admin\AdminUrl;
use LumoraFiction\Core\Admin\BulkBar;
use LumoraFiction\Core\Media\ImageStore;
use LumoraFiction\Core\Time\LocalTime;
use LumoraFiction\Helpers\Html;

/** @var array{images: list<array{image: \LumoraFiction\Models\AuthorImage, uses: int, stories: list<array{id: int, title: string, trashed: bool}>}>, total: int, pages: int, page: int} $found */
/** @var string $sort */
/** @var ImageStore $files */
/** @var int $used bytes the person's pictures take */
/** @var int $allowance bytes allowed, 0 for no limit */
/** @var int $importable */
/** @var bool $available */
/** @var string $limit */
/** @var int $labelMax */
/** @var array{list: string, upload: string, delete: string, import: string, stories: string} $urls */
/** @var string $csrfToken */
/** @var string $assetVersion */

$bulkForm = 'lf-bulk-form';
$size = static fn (int $bytes): string => $bytes >= 1048576 ? number_format($bytes / 1048576, 1) . ' MB' : number_format((int) ceil($bytes / 1024)) . ' KB';
$pageLink = static fn (int $number): string => '?' . http_build_query(['sort' => $sort, 'page' => $number]);
?>
<p class="lf-hint">
    <?php if ($allowance > 0): ?>
        Your pictures take <?= Html::e($size($used)) ?> of <?= Html::e($size($allowance)) ?>; <?= Html::e($size(max(0, $allowance - $used))) ?> left.
    <?php else: ?>
        Your pictures take <?= Html::e($size($used)) ?>. There is no limit.
    <?php endif; ?>
    Only you and the site&rsquo;s administrators see this list. A picture on one of your stories is public like any cover.
</p>

<?php if ($available): ?>
    <form method="post" action="<?= Html::e($urls['upload']) ?>" enctype="multipart/form-data" class="lf-form" novalidate>
        <input type="hidden" name="csrf_token" value="<?= Html::e($csrfToken) ?>">
        <section class="lf-card" aria-labelledby="upload-heading">
            <h2 id="upload-heading">Upload a picture</h2>
            <div class="lf-field">
                <label for="picture">Picture</label>
                <input type="file" id="picture" name="picture" accept="image/jpeg,image/png,image/webp" aria-describedby="picture_hint">
                <p class="lf-hint" id="picture_hint">A JPEG, PNG or WebP picture, up to <?= Html::e($limit) ?> MB. It is resized and saved again on this site; other details in the file, such as where a photo was taken, are not kept.</p>
            </div>
            <?php $cropInput = 'picture'; require __DIR__ . '/cover-cropper.php'; ?>
            <div class="lf-field">
                <label for="label">Name</label>
                <input type="text" id="label" name="label" maxlength="<?= (int) $labelMax ?>" aria-describedby="label_hint">
                <p class="lf-hint" id="label_hint">Only for finding the picture again. Optional.</p>
            </div>
            <p><button type="submit" class="lf-button">Upload</button></p>
        </section>
    </form>
<?php else: ?>
    <p class="lf-notice lf-notice--warning" role="status">This server cannot process pictures, so pictures cannot be uploaded.</p>
<?php endif; ?>

<?php if ($importable > 0): ?>
    <form method="post" action="<?= Html::e($urls['import']) ?>" class="lf-form">
        <input type="hidden" name="csrf_token" value="<?= Html::e($csrfToken) ?>">
        <p><?= (int) $importable ?> of your stories <?= $importable === 1 ? 'has a cover that is' : 'have covers that are' ?> not in this list yet.</p>
        <p><button type="submit" class="lf-button lf-button--secondary">Add my existing covers</button></p>
    </form>
<?php endif; ?>

<?php if ($found['images'] === []): ?>
    <p class="lf-hint">You have no pictures yet. A cover you upload on one of your stories appears here too.</p>
<?php else: ?>
    <p class="lf-hint">
        <?= (int) $found['total'] ?> <?= $found['total'] === 1 ? 'picture' : 'pictures' ?>. Sort by
        <?php if ($sort === 'date'): ?><strong>date</strong> &middot; <a href="<?= Html::e($urls['list'] . '?sort=name') ?>">name</a><?php else: ?><a href="<?= Html::e($urls['list']) ?>">date</a> &middot; <strong>name</strong><?php endif; ?>
    </p>

    <?= BulkBar::form($bulkForm, $urls['delete'], $csrfToken, []) ?>
    <?= BulkBar::bar($bulkForm, 'pictures', ['delete' => 'Delete…']) ?>

    <ul class="lf-picture-grid">
        <?php foreach ($found['images'] as $entry): ?>
            <?php $image = $entry['image']; $added = LocalTime::format($image->createdAt, 'j M Y'); $name = $image->label !== '' ? $image->label : 'Picture added ' . $added; ?>
            <li class="lf-picture-grid__item">
                <img class="lf-picture-grid__image" src="<?= Html::e($files->url($image->fileName, true)) ?>" width="<?= (int) $image->thumbWidth ?>" height="<?= (int) $image->thumbHeight ?>" alt="" loading="lazy">
                <p class="lf-picture-grid__name"><?= BulkBar::input('picture_ids', $bulkForm, $image->id, 'Select ' . $name) ?> <?= Html::e($name) ?></p>
                <p class="lf-hint">Added <?= Html::e($added) ?> &middot; <?= (int) $image->width ?> &times; <?= (int) $image->height ?> &middot; <?= Html::e($size($image->sizeBytes)) ?></p>
                <?php if ($entry['stories'] === []): ?>
                    <p class="lf-hint">Not used by a story.</p>
                <?php else: ?>
                    <p class="lf-hint">Used by:
                        <?php foreach ($entry['stories'] as $index => $story): ?><?= $index > 0 ? ', ' : '' ?><?php if ($story['trashed']): ?><?= Html::e($story['title']) ?> (in the trash)<?php else: ?><a href="<?= Html::e($urls['stories'] . '/' . $story['id']) ?>"><?= Html::e($story['title']) ?></a><?php endif; ?><?php endforeach; ?>
                    </p>
                <?php endif; ?>
                <details>
                    <summary>Name and description<span class="lf-visually-hidden"> of <?= Html::e($name) ?></span></summary>
                    <form method="post" action="<?= Html::e($urls['list'] . '/' . $image->id) ?>" class="lf-form">
                        <input type="hidden" name="csrf_token" value="<?= Html::e($csrfToken) ?>">
                        <div class="lf-field">
                            <label for="label_<?= (int) $image->id ?>">Name</label>
                            <input type="text" id="label_<?= (int) $image->id ?>" name="label" value="<?= Html::e($image->label) ?>" maxlength="<?= (int) $labelMax ?>">
                        </div>
                        <div class="lf-field">
                            <label for="alt_<?= (int) $image->id ?>">Default description</label>
                            <input type="text" id="alt_<?= (int) $image->id ?>" name="default_alt" value="<?= Html::e($image->defaultAlt) ?>" maxlength="<?= (int) \LumoraFiction\Services\StoryService::COVER_ALT_MAX ?>">
                            <p class="lf-hint">Suggested when you choose this picture for a story. Each story keeps its own description.</p>
                        </div>
                        <p><button type="submit" class="lf-button lf-button--secondary">Save</button></p>
                    </form>
                </details>
                <p><a href="<?= Html::e($urls['list'] . '/' . $image->id . '/delete') ?>">Delete&hellip;<span class="lf-visually-hidden"> <?= Html::e($name) ?></span></a></p>
            </li>
        <?php endforeach; ?>
    </ul>

    <?php if ($found['pages'] > 1): ?>
        <nav class="lf-pagination" aria-label="Pages">
            <?php if ($found['page'] > 1): ?><a href="<?= Html::e($urls['list'] . $pageLink($found['page'] - 1)) ?>" rel="prev">Previous</a><?php endif; ?>
            <span>Page <?= (int) $found['page'] ?> of <?= (int) $found['pages'] ?></span>
            <?php if ($found['page'] < $found['pages']): ?><a href="<?= Html::e($urls['list'] . $pageLink($found['page'] + 1)) ?>" rel="next">Next</a><?php endif; ?>
        </nav>
    <?php endif; ?>

    <?= BulkBar::script($assetVersion) ?>
<?php endif; ?>

<script src="<?= Html::e(AdminUrl::asset('js/cover-crop.js', $assetVersion ?? '')) ?>" defer></script>
