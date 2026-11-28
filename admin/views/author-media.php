<?php

/**
 * The staff list of every author's library pictures, with the allowance each author has.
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

use LumoraFiction\Core\Admin\BulkBar;
use LumoraFiction\Core\Media\ImageStore;
use LumoraFiction\Core\Time\LocalTime;
use LumoraFiction\Helpers\Html;

/** @var list<array{image: \LumoraFiction\Models\AuthorImage, uses: int, owner: string}> $rows */
/** @var ImageStore $files */
/** @var list<array{id: int, name: string}> $owners */
/** @var int $owner the account filtered on, 0 for everyone */
/** @var int $count */
/** @var int $bytes */
/** @var int $found */
/** @var int $page */
/** @var int $pages */
/** @var int $allowance megabytes per author, 0 for no limit */
/** @var array{news: string, list: string, delete: string, allowance: string} $urls */
/** @var string $csrfToken */
/** @var string $assetVersion */

$bulkForm = 'lf-bulk-form';
$size = static fn (int $amount): string => $amount >= 1048576 ? number_format($amount / 1048576, 1) . ' MB' : number_format((int) ceil($amount / 1024)) . ' KB';
$pageLink = static fn (int $number): string => '?' . http_build_query(($owner > 0 ? ['owner' => $owner] : []) + ['page' => $number]);
?>
<p><a href="<?= Html::e($urls['news']) ?>">&larr; News pictures</a></p>

<p class="lf-hint"><?= (int) $count ?> <?= $count === 1 ? 'picture takes' : 'pictures take' ?> <?= Html::e($size($bytes)) ?> on this site. These are the pictures in authors&rsquo; own libraries.</p>

<form method="post" action="<?= Html::e($urls['allowance']) ?>" class="lf-form" novalidate>
    <input type="hidden" name="csrf_token" value="<?= Html::e($csrfToken) ?>">
    <section class="lf-card" aria-labelledby="allowance-heading">
        <h2 id="allowance-heading">Space for each author</h2>
        <div class="lf-field">
            <label for="allowance_mb">Megabytes per author</label>
            <input type="text" id="allowance_mb" name="allowance_mb" value="<?= (int) $allowance ?>" inputmode="numeric" maxlength="6" aria-describedby="allowance_mb_hint">
            <p class="lf-hint" id="allowance_mb_hint">How much each author&rsquo;s pictures may take together. A picture used on several stories counts once. Use 0 for no limit. Lowering it removes nothing; an author over it cannot upload until there is room.</p>
        </div>
        <p><button type="submit" class="lf-button">Save</button></p>
    </section>
</form>

<form method="get" action="<?= Html::e($urls['list']) ?>" class="lf-form lf-filter" role="search">
    <div class="lf-field">
        <label for="owner">Author</label>
        <select id="owner" name="owner">
            <option value="">Anyone</option>
            <?php foreach ($owners as $person): ?>
                <option value="<?= (int) $person['id'] ?>"<?= $owner === $person['id'] ? ' selected' : '' ?>><?= Html::e($person['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <p><button type="submit" class="lf-button lf-button--secondary">Filter</button></p>
</form>

<?php if ($rows === []): ?>
    <p class="lf-hint"><?= $owner > 0 ? 'No picture matches.' : 'No author has any pictures yet.' ?></p>
<?php else: ?>
    <p class="lf-hint"><?= (int) $found ?> found.</p>

    <?= BulkBar::form($bulkForm, $urls['delete'], $csrfToken, []) ?>
    <?= BulkBar::bar($bulkForm, 'pictures', ['delete' => 'Delete…']) ?>

    <table class="lf-table lf-table--selectable lf-media-table">
        <caption class="lf-visually-hidden">Authors’ pictures</caption>
        <thead>
            <tr>
                <?= BulkBar::selectAllHeader('picture_ids', $bulkForm, 'pictures') ?>
                <th scope="col">Picture</th>
                <th scope="col">Name</th>
                <th scope="col">Author</th>
                <th scope="col">Added</th>
                <th scope="col">Size</th>
                <th scope="col">Dimensions</th>
                <th scope="col">Used by</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($rows as $row): ?>
                <?php $image = $row['image']; $name = $image->label !== '' ? $image->label : $image->fileName; ?>
                <tr>
                    <?= BulkBar::checkbox('picture_ids', $bulkForm, $image->id, 'Select the picture ' . $name) ?>
                    <td><img class="lf-media-table__thumb" src="<?= Html::e($files->url($image->fileName, true)) ?>" width="<?= (int) $image->thumbWidth ?>" height="<?= (int) $image->thumbHeight ?>" alt="" loading="lazy"></td>
                    <th scope="row"><?= Html::e($name) ?></th>
                    <td><?= $row['owner'] !== '' ? Html::e($row['owner']) : '&mdash;' ?></td>
                    <td><time datetime="<?= Html::e(LocalTime::format($image->createdAt, 'c')) ?>"><?= Html::e(LocalTime::format($image->createdAt, 'Y-m-d H:i')) ?></time></td>
                    <td><?= Html::e($size($image->sizeBytes)) ?></td>
                    <td><?= (int) $image->width ?> &times; <?= (int) $image->height ?></td>
                    <td><?= $row['uses'] > 0 ? (int) $row['uses'] . ($row['uses'] === 1 ? ' story' : ' stories') : 'Unused' ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <?php if ($pages > 1): ?>
        <nav class="lf-pagination" aria-label="Pages">
            <?php if ($page > 1): ?><a href="<?= Html::e($urls['list'] . $pageLink($page - 1)) ?>" rel="prev">Previous</a><?php endif; ?>
            <span>Page <?= (int) $page ?> of <?= (int) $pages ?></span>
            <?php if ($page < $pages): ?><a href="<?= Html::e($urls['list'] . $pageLink($page + 1)) ?>" rel="next">Next</a><?php endif; ?>
        </nav>
    <?php endif; ?>

    <?= BulkBar::script($assetVersion) ?>
<?php endif; ?>
