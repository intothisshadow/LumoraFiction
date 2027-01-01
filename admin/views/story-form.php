<?php

/**
 * The story form: details and classification, plus visibility and chapter links once the story exists.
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
use LumoraFiction\Models\PublicationState;
use LumoraFiction\Models\Story;
use LumoraFiction\Models\Term;
use LumoraFiction\Models\TermType;
use LumoraFiction\Models\WorkStatus;

/** @var \LumoraFiction\Services\ClassificationLabels $labels */
/** @var array{options: list<array{id: int, title: string}>, current: int, position: string, manageUrl: string}|null $seriesChoice null when series are off or the story is new */
/** @var string $exportUrl the address that exports this story, or an empty string where ZIP files cannot be made */
/** @var string $exportToken */
/** @var Story|null $story */
/** @var array{title: string, summary: string, notes: string, end_notes: string, disclaimer: string, language: string, work_status: string, cover_alt: string} $values */
/** @var list<array{type: TermType, style: string, options: list<Term>, ids: list<int>, text: string, required: bool}> $fields */
/** @var array<string, string> $languages */
/** @var list<WorkStatus> $workStatuses */
/** @var array<string, string> $errors */
/** @var string $errorSummary trusted markup from the error-summary view */
/** @var string $csrfToken */
/** @var string $action */
/** @var string $listUrl */
/** @var bool $unrated whether the story is public or waiting and has no rating yet */
/** @var bool $trusted whether this story goes straight to readers when the writer publishes it */
/** @var array<string, string> $urls */
/** @var int $chapterCount */
/** @var list<array{value: string, label: string, selected: bool}> $downloadChoices the story's download choices, empty when the story is new */
/** @var bool $authorAllowsDownloads whether the owner's default allows downloads */
/** @var bool $downloadsSiteOn whether downloads are switched on for the whole site */
/** @var int $publishedChapters how many of the story's chapters are published */
/** @var array{allowed: bool, count: int, site: bool}|null $kudosPanel the story's kudos switch and count, null for a story not yet saved */
/** @var string $authorProfileUrl */
/** @var list<array{title: string, html: string}> $panels panels added by plugins; the markup is trusted, so the plugin must escape it */
/** @var array{title: int, summary: int, notes: int, disclaimer: int, cover_alt: int} $limits */
/** @var array{thumb: string, full: string, alt: string} $cover the story's current cover, empty strings for none */
/** @var bool $coverAvailable whether this server can process pictures */
/** @var array{images: list<array{image: \LumoraFiction\Models\AuthorImage, uses: int, suggestion: string}>, total: int, pages: int, page: int}|null $picker the signed-in writer's pictures, null when there is no library */
/** @var array<int, string> $pictureThumbs picture id => thumbnail address */
/** @var string $picturesUrl */
/** @var string $coverLimit the largest upload in megabytes */
/** @var string $commentAction */
/** @var string $commentToken */
/** @var string $assetVersion */

/** The attributes that tie a field to its hint and, when it failed, its message. */
$describe = static function (string $name, bool $hint = true) use ($errors): string {
    $ids = array_filter([$hint ? $name . '_hint' : '', isset($errors[$name]) ? $name . '_error' : '']);

    return $ids === [] ? '' : ' aria-describedby="' . Html::e(implode(' ', $ids)) . '"';
};
$problem = static fn (string $name): string => isset($errors[$name]) ? '<p class="lf-error" id="' . Html::e($name) . '_error">' . Html::e($errors[$name]) . '</p>' : '';
?>
<?= $errorSummary ?>

<p><a href="<?= Html::e($listUrl) ?>">&larr; My stories</a></p>

<form method="post" action="<?= Html::e($action) ?>" class="lf-form" enctype="multipart/form-data" novalidate data-lf-guard>
    <input type="hidden" name="csrf_token" value="<?= Html::e($csrfToken) ?>">

    <section class="lf-card" aria-labelledby="details-heading">
        <h2 id="details-heading">Details</h2>

        <div class="lf-field<?= isset($errors['title']) ? ' lf-field--error' : '' ?>">
            <label for="title">Title</label>
            <input type="text" id="title" name="title" value="<?= Html::e($values['title']) ?>" maxlength="<?= (int) $limits['title'] ?>" required<?= $describe('title', false) ?>>
            <?= $problem('title') ?>
        </div>

        <div class="lf-field<?= isset($errors['summary']) ? ' lf-field--error' : '' ?>">
            <label for="summary">Summary</label>
            <textarea id="summary" name="summary" rows="5"<?= $describe('summary') ?>><?= Html::e($values['summary']) ?></textarea>
            <p class="lf-hint" id="summary_hint">A short description readers see before they start. Up to <?= number_format($limits['summary']) ?> characters.</p>
            <?= $problem('summary') ?>
        </div>

        <div class="lf-field<?= isset($errors['notes']) ? ' lf-field--error' : '' ?>">
            <label for="notes">Author&rsquo;s notes</label>
            <textarea id="notes" name="notes" rows="3"<?= $describe('notes') ?>><?= Html::e($values['notes']) ?></textarea>
            <p class="lf-hint" id="notes_hint">Notes about the story as a whole. Optional.</p>
            <?= $problem('notes') ?>
        </div>

        <div class="lf-field<?= isset($errors['end_notes']) ? ' lf-field--error' : '' ?>">
            <label for="end_notes">End notes</label>
            <textarea id="end_notes" name="end_notes" rows="3"<?= $describe('end_notes') ?>><?= Html::e($values['end_notes']) ?></textarea>
            <p class="lf-hint" id="end_notes_hint">A closing word shown on the story page after the list of chapters, and after the last chapter once the story is marked complete. Optional.</p>
            <?= $problem('end_notes') ?>
        </div>

        <div class="lf-field<?= isset($errors['disclaimer']) ? ' lf-field--error' : '' ?>">
            <label for="disclaimer">Disclaimer</label>
            <textarea id="disclaimer" name="disclaimer" rows="3"<?= $describe('disclaimer') ?>><?= Html::e($values['disclaimer']) ?></textarea>
            <p class="lf-hint" id="disclaimer_hint">For example who owns the characters. Optional.</p>
            <?= $problem('disclaimer') ?>
        </div>

        <div class="lf-field<?= isset($errors['language']) ? ' lf-field--error' : '' ?>">
            <label for="language">Language</label>
            <select id="language" name="language"<?= $describe('language', false) ?>>
                <?php foreach ($languages as $code => $name): ?>
                    <option value="<?= Html::e($code) ?>"<?= $values['language'] === $code ? ' selected' : '' ?>><?= Html::e($name) ?></option>
                <?php endforeach; ?>
            </select>
            <?= $problem('language') ?>
        </div>

        <div class="lf-field<?= isset($errors['work_status']) ? ' lf-field--error' : '' ?>">
            <label for="work_status">Where the story stands</label>
            <select id="work_status" name="work_status"<?= $describe('work_status', false) ?>>
                <?php foreach ($workStatuses as $status): ?>
                    <option value="<?= Html::e($status->value) ?>"<?= $values['work_status'] === $status->value ? ' selected' : '' ?>><?= Html::e($status->label()) ?></option>
                <?php endforeach; ?>
            </select>
            <?= $problem('work_status') ?>
        </div>

        <?php if ($seriesChoice !== null): ?>
            <div class="lf-field">
                <label for="series_id">Series</label>
                <select id="series_id" name="series_id" aria-describedby="series_id_hint">
                    <option value="0">Not in a series</option>
                    <?php foreach ($seriesChoice['options'] as $option): ?>
                        <option value="<?= (int) $option['id'] ?>"<?= $seriesChoice['current'] === $option['id'] ? ' selected' : '' ?>><?= Html::e($option['title']) ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="lf-hint" id="series_id_hint">Pick one of the series you made to make this story a part of it. <a href="<?= Html::e($seriesChoice['manageUrl']) ?>">Manage series</a></p>
            </div>
            <div class="lf-field">
                <label for="series_position">Part number</label>
                <input type="text" id="series_position" name="series_position" value="<?= Html::e($seriesChoice['position']) ?>" inputmode="numeric" maxlength="4" aria-describedby="series_position_hint">
                <p class="lf-hint" id="series_position_hint">Where the story sits in the series. Leave it empty to put a newly added story at the end.</p>
            </div>
        <?php endif; ?>
    </section>

    <?php if ($coverAvailable): ?>
        <section class="lf-card" aria-labelledby="cover-heading">
            <h2 id="cover-heading">Cover</h2>

            <div class="lf-cover-field">
                <?php if ($cover['full'] !== ''): ?>
                    <p class="lf-cover-field__current">
                        <img class="lf-cover-field__image" src="<?= Html::e($cover['thumb']) ?>" alt="<?= Html::e($cover['alt']) ?>">
                    </p>
                <?php endif; ?>

                <div class="lf-cover-field__controls">
                    <div class="lf-field<?= isset($errors['cover']) ? ' lf-field--error' : '' ?>">
                        <label for="cover"><?= $cover['full'] !== '' ? 'Replace the cover' : 'Cover picture' ?></label>
                        <input type="file" id="cover" name="cover" accept="image/jpeg,image/png,image/webp"<?= $describe('cover') ?>>
                        <p class="lf-hint" id="cover_hint">A JPEG, PNG or WebP picture, up to <?= Html::e($coverLimit) ?> MB. It is resized and saved again on this site; other details in the file, such as where a photo was taken, are not kept. Optional.</p>
                        <?= $problem('cover') ?>
                    </div>

                    <?php $cropInput = 'cover'; require __DIR__ . '/cover-cropper.php'; ?>

                    <?php if ($picker !== null && $picker['images'] !== []): ?>
                        <fieldset class="lf-picture-picker" id="cover_choice" tabindex="-1" data-lf-picture-picker>
                            <legend>Or choose from my pictures</legend>
                            <?= $problem('cover_choice') ?>
                            <p class="lf-hint">Newest first. Choosing a picture uses the same file, so it is stored once. A new upload wins over a choice here. <a href="<?= Html::e($picturesUrl) ?>">Manage my pictures</a></p>
                            <ul class="lf-picture-picker__list">
                                <li class="lf-picture-picker__item">
                                    <input type="radio" id="cover_choice_0" name="cover_choice" value="0" checked>
                                    <label for="cover_choice_0">No change from this list</label>
                                </li>
                                <?php foreach ($picker['images'] as $entry): ?>
                                    <?php $image = $entry['image']; $name = $image->label !== '' ? $image->label : 'Picture added ' . \LumoraFiction\Core\Time\LocalTime::format($image->createdAt, 'j M Y'); ?>
                                    <li class="lf-picture-picker__item">
                                        <input type="radio" id="cover_choice_<?= (int) $image->id ?>" name="cover_choice" value="<?= (int) $image->id ?>" data-lf-alt="<?= Html::e($entry['suggestion']) ?>">
                                        <label for="cover_choice_<?= (int) $image->id ?>">
                                            <img src="<?= Html::e($pictureThumbs[$image->id] ?? '') ?>" width="<?= (int) $image->thumbWidth ?>" height="<?= (int) $image->thumbHeight ?>" alt="" loading="lazy">
                                            <span class="lf-picture-picker__meta"><?= Html::e($name) ?><?= $story !== null && $story->coverImageId === $image->id ? ' (the current cover)' : '' ?> &middot; used by <?= (int) $entry['uses'] ?> <?= $entry['uses'] === 1 ? 'story' : 'stories' ?></span>
                                            <?php if ($entry['suggestion'] !== ''): ?><span class="lf-picture-picker__meta">Suggested description: <?=Html::e($entry['suggestion']) ?></span><?php endif; ?>
                                        </label>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                            <?php if ($picker['pages'] > 1): ?>
                                <nav class="lf-pagination" aria-label="Pages of my pictures">
                                    <?php if ($picker['page'] > 1): ?><a href="<?= Html::e($action . '?pictures=' . ($picker['page'] - 1)) ?>" rel="prev">Newer</a><?php endif; ?>
                                    <span>Page <?= (int) $picker['page'] ?> of <?= (int) $picker['pages'] ?></span>
                                    <?php if ($picker['page'] < $picker['pages']): ?><a href="<?= Html::e($action . '?pictures=' . ($picker['page'] + 1)) ?>" rel="next">Older</a><?php endif; ?>
                                </nav>
                            <?php endif; ?>
                        </fieldset>
                    <?php endif; ?>

                    <div class="lf-field<?= isset($errors['cover_alt']) ? ' lf-field--error' : '' ?>">
                        <label for="cover_alt">Describe the cover</label>
                        <input type="text" id="cover_alt" name="cover_alt" value="<?= Html::e($values['cover_alt']) ?>" maxlength="<?= (int) $limits['cover_alt'] ?>" autocomplete="off"<?= $describe('cover_alt') ?>>
                        <p class="lf-hint" id="cover_alt_hint">What the picture shows, for readers who cannot see it. Needed whenever a cover is set.</p>
                        <?= $problem('cover_alt') ?>
                    </div>

                    <?php if ($cover['full'] !== ''): ?>
                        <div class="lf-choice">
                            <input type="checkbox" id="cover_remove" name="cover_remove" value="1">
                            <label for="cover_remove">Remove the cover</label>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($fields !== []): ?>
        <section class="lf-card" aria-labelledby="classification-heading">
            <h2 id="classification-heading">Classification</h2>
            <?php if ($unrated): ?>
                <p class="lf-notice lf-notice--warning">This story has no rating. Readers can still see it, but choose one below and save: a rating is needed before a story can be published or changed.</p>
            <?php endif; ?>
            <p class="lf-hint">A rating says who the story suits and a warning says what it contains. They are separate on purpose, so fill in both.</p>

            <?php foreach ($fields as $field): ?>
                <?php
                $type = $field['type'];
                $kind = $type->value;
                $label = $type->isSingleChoice() ? $labels->singular($type) : $labels->plural($type);
                $required = $field['required'] ? ' <span class="lf-required">(needed before publishing)</span>' : '';

                // A list with nothing to choose from is left off the form, not shown empty, and is never required.
                if ($field['style'] !== 'names' && $field['options'] === []) {
                    // The rating is the exception: a story cannot be published without one, so say why it cannot be chosen.
                    if ($type->isSingleChoice() && $field['required']) {
                        echo '<p class="lf-notice lf-notice--warning" id="', Html::e($kind), '">No ratings have been set up yet, and a story needs one before it can be published. Ask an administrator to add the ratings under Classification.</p>';
                    }

                    continue;
                }

                $described = array_values(array_filter($field['options'], static fn (Term $term): bool => $term->description !== ''));
                ?>
                <?php if ($field['style'] === 'single'): ?>
                    <div class="lf-field<?= isset($errors[$kind]) ? ' lf-field--error' : '' ?>">
                        <label for="<?= Html::e($kind) ?>"><?= Html::e($label) ?><?= $required ?></label>
                        <select id="<?= Html::e($kind) ?>" name="term_<?= Html::e($kind) ?>"<?= $describe($kind, $described !== []) ?>>
                            <option value="">Not chosen</option>
                            <?php foreach ($field['options'] as $term): ?>
                                <option value="<?= (int) $term->id ?>"<?= in_array($term->id, $field['ids'], true) ? ' selected' : '' ?>><?= Html::e($term->name) ?><?= $term->hidden ? ' (no longer offered)' : '' ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($described !== []): ?>
                            <p class="lf-hint" id="<?= Html::e($kind) ?>_hint"><?= Html::e(implode(' ', array_map(static fn (Term $term): string => $term->name . ': ' . $term->description, $described))) ?></p>
                        <?php endif; ?>
                        <?= $problem($kind) ?>
                    </div>
                <?php elseif ($field['style'] === 'choices'): ?>
                    <fieldset class="lf-fieldset<?= isset($errors[$kind]) ? ' lf-field--error' : '' ?>" id="<?= Html::e($kind) ?>" tabindex="-1"<?= $describe($kind, false) ?>>
                        <legend><?= Html::e($label) ?><?= $required ?></legend>
                        <?php foreach ($field['options'] as $term): ?>
                            <div class="lf-choice">
                                <input type="checkbox" id="<?= Html::e($kind) ?>_<?= (int) $term->id ?>" name="terms_<?= Html::e($kind) ?>[]" value="<?= (int) $term->id ?>"<?= in_array($term->id, $field['ids'], true) ? ' checked' : '' ?><?= $term->description !== '' ? ' aria-describedby="' . Html::e($kind) . '_' . (int) $term->id . '_hint"' : '' ?>>
                                <label for="<?= Html::e($kind) ?>_<?= (int) $term->id ?>"><?= Html::e($term->name) ?><?= $term->hidden ? ' (no longer offered)' : '' ?></label>
                                <?php if ($term->description !== ''): ?><p class="lf-hint" id="<?= Html::e($kind) ?>_<?= (int) $term->id ?>_hint"><?= Html::e($term->description) ?></p><?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                        <?= $problem($kind) ?>
                    </fieldset>
                <?php else: ?>
                    <div class="lf-field<?= isset($errors[$kind]) ? ' lf-field--error' : '' ?>">
                        <label for="<?= Html::e($kind) ?>"><?= Html::e($label) ?><?= $required ?></label>
                        <input type="text" id="<?= Html::e($kind) ?>" name="names_<?= Html::e($kind) ?>" value="<?= Html::e($field['text']) ?>" autocomplete="off" data-lf-suggest="<?= Html::e($kind) ?>"<?= $describe($kind) ?>>
                        <p class="lf-hint" id="<?= Html::e($kind) ?>_hint">Separate with commas, up to <?= (int) $type->maximumPerStory() ?>. Matching entries appear as you type. A name that matches an existing entry or its alias uses it; a new one is added and checked by an administrator.</p>
                        <?= $problem($kind) ?>
                    </div>
                <?php endif; ?>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>

    <?php if ($story !== null && $downloadChoices !== []): ?>
        <section class="lf-card" aria-labelledby="downloads-heading">
            <h2 id="downloads-heading">Downloads</h2>
            <div class="lf-field">
                <label for="download_choice">Can readers download this story?</label>
                <select id="download_choice" name="download_choice" aria-describedby="download_choice_hint">
                    <?php foreach ($downloadChoices as $choice): ?>
                        <option value="<?= Html::e($choice['value']) ?>"<?= $choice['selected'] ? ' selected' : '' ?>><?= Html::e($choice['label']) ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="lf-hint" id="download_choice_hint">The author's default for all their stories is <?= $authorAllowsDownloads ? 'to allow downloads' : 'not to allow downloads' ?><?= $authorProfileUrl === '' ? '' : ', which you can change on <a href="' . Html::e($authorProfileUrl) . '">your author profile</a>' ?>. A choice made here for this one story wins over that default.<?= $downloadsSiteOn ? '' : ' Downloads are switched off for the whole site at the moment, so nothing here has an effect until an Administrator switches them on.' ?></p>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($kudosPanel !== null): ?>
        <section class="lf-card" aria-labelledby="kudos-heading">
            <h2 id="kudos-heading">Kudos</h2>
            <div class="lf-choice">
                <input type="hidden" name="kudos_sent" value="1">
                <input type="checkbox" id="allow_kudos" name="allow_kudos" value="1"<?= $kudosPanel['allowed'] ? ' checked' : '' ?> aria-describedby="allow_kudos_hint">
                <label for="allow_kudos">Allow kudos on this story</label>
                <p class="lf-hint" id="allow_kudos_hint">Readers and guests can leave a one-click kudos for the whole story. This story has <?= Html::e(number_format($kudosPanel['count'])) ?> kudos. Switching it off hides the button and the count from readers and stops new kudos; the ones already given are kept and come back if you switch it on again.<?= $kudosPanel['site'] ? '' : ' Kudos are switched off for the whole site at the moment, so nothing here has an effect until an Administrator switches them on.' ?></p>
            </div>
        </section>
    <?php endif; ?>

    <p><button type="submit" class="lf-button"><?= $story === null ? 'Save story' : 'Save changes' ?></button></p>
</form>

<?php if ($coverAvailable): ?>
    <script src="<?= Html::e(AdminUrl::asset('js/cover-crop.js', $assetVersion ?? '')) ?>" defer></script>
    <script src="<?= Html::e(AdminUrl::asset('js/cover-picker.js', $assetVersion ?? '')) ?>" defer></script>
<?php endif; ?>

<?php if ($fields !== []): ?>
    <script src="<?= Html::e(AdminUrl::asset('js/term-suggest.js', $assetVersion ?? '')) ?>" data-lf-suggest-url="<?= Html::e(AdminUrl::to('taxonomy/suggest')) ?>" defer></script>
<?php endif; ?>

<?php if ($story !== null): ?>
    <section class="lf-card" aria-labelledby="visibility-heading">
        <h2 id="visibility-heading">Visibility</h2>
        <p>This story is <strong><?= Html::e(strtolower($story->state->label())) ?></strong>.
            <?php if ($story->state === PublicationState::Pending): ?>
                It is waiting for approval and is hidden from readers until then.
            <?php elseif ($story->state === PublicationState::Published && (int) $publishedChapters === 0): ?>
                <span class="lf-badge lf-badge--quiet">Published, but hidden</span> No chapter is published yet, so readers cannot see it. Publish a chapter to make it visible.
            <?php elseif ($story->state === PublicationState::Published): ?>
                Readers can see it, since it has a published chapter.
            <?php else: ?>
                Only you and the site staff can see it.
            <?php endif; ?>
        </p>

        <?php if ($story->wasRejected()): ?>
            <div class="lf-notice lf-notice--warning lf-rejection" role="note">
                <p><strong>This story was not approved.</strong> The reviewer wrote:</p>
                <blockquote class="lf-rejection__reason"><?= nl2br(Html::e($story->rejectionReason)) ?></blockquote>
                <p>Change what they asked for, then send it for approval again.</p>
            </div>
        <?php endif; ?>

        <?php if ($story->state === PublicationState::Published || $story->state === PublicationState::Pending): ?>
            <form method="post" action="<?= Html::e($urls['unpublish']) ?>" class="lf-form">
                <input type="hidden" name="csrf_token" value="<?= Html::e($csrfToken) ?>">
                <p><button type="submit" class="lf-button lf-button--secondary"><?= $story->state === PublicationState::Pending ? 'Withdraw from approval' : 'Unpublish' ?></button></p>
            </form>
        <?php endif; ?>

        <?php if ($story->state !== PublicationState::Published && ($story->state !== PublicationState::Pending || $trusted)): ?>
            <form method="post" action="<?= Html::e($urls['publish']) ?>" class="lf-form">
                <input type="hidden" name="csrf_token" value="<?= Html::e($csrfToken) ?>">
                <p><button type="submit" class="lf-button"><?= $trusted ? 'Publish the story' : 'Send for approval' ?></button></p>
            </form>
        <?php endif; ?>
    </section>

    <section class="lf-card" aria-labelledby="chapters-heading">
        <h2 id="chapters-heading">Chapters</h2>
        <p><?= (int) $chapterCount === 0 ? 'This story has no chapters yet.' : (int) $chapterCount . ($chapterCount === 1 ? ' chapter' : ' chapters') . ' &middot; ' . number_format($story->wordCount) . ' words' ?></p>
        <p>
            <a href="<?= Html::e($urls['addChapter']) ?>" class="lf-button lf-button--secondary">Add a chapter</a>
            <?php if ($chapterCount > 0): ?><a href="<?= Html::e($urls['chapters']) ?>">Manage chapters</a><?php endif; ?>
        </p>
    </section>

    <?php foreach ($panels as $index => $panel): ?>
        <section class="lf-card" aria-labelledby="lf-story-panel-<?= (int) $index ?>">
            <h2 id="lf-story-panel-<?= (int) $index ?>"><?= Html::e($panel['title']) ?></h2>
            <?= $panel['html'] ?>
        </section>
    <?php endforeach; ?>

    <section class="lf-card" aria-labelledby="more-heading">
        <h2 id="more-heading">More</h2>
        <p><a href="<?= Html::e($urls['preview']) ?>">Preview the story</a> &middot; <a href="<?= Html::e($urls['delete']) ?>">Delete the story</a></p>
        <div class="lf-inline-actions">
            <form method="post" action="<?= Html::e($urls['duplicate']) ?>" class="lf-inline-form">
                <input type="hidden" name="csrf_token" value="<?= Html::e($csrfToken) ?>">
                <button type="submit" class="lf-button lf-button--secondary">Make a copy</button>
            </form>
            <form method="post" action="<?= Html::e($urls['trash']) ?>" class="lf-inline-form">
                <input type="hidden" name="csrf_token" value="<?= Html::e($csrfToken) ?>">
                <button type="submit" class="lf-button lf-button--secondary">Move to the trash</button>
            </form>
            <?php if ($exportUrl !== ''): ?>
                <form method="post" action="<?= Html::e($exportUrl) ?>" class="lf-inline-form">
                    <input type="hidden" name="csrf_token" value="<?= Html::e($exportToken) ?>">
                    <input type="hidden" name="story_id" value="<?= (int) $story->id ?>">
                    <input type="hidden" name="return" value="story">
                    <button type="submit" class="lf-button lf-button--secondary">Export the story</button>
                </form>
            <?php endif; ?>
        </div>
        <p class="lf-hint">A copy has the same details and classification, and its chapters as drafts, but no cover picture. The trash keeps a story, unpublished, until you restore it or the retention period ends.</p>
    </section>
<?php endif; ?>

<?php if (is_array($commentControl ?? null)): ?>
    <section class="lf-card" aria-labelledby="comments-heading">
        <h2 id="comments-heading">Comments</h2>
        <form method="post" action="<?= Html::e($commentAction) ?>" class="lf-inline-form">
            <input type="hidden" name="csrf_token" value="<?= Html::e($commentToken) ?>">
            <input type="hidden" name="story" value="<?= (int) $commentControl['story'] ?>">
            <input type="hidden" name="chapter" value="0">
            <input type="hidden" name="return" value="story">
            <input type="hidden" name="closed" value="<?= $commentControl['closed'] ? '0' : '1' ?>">
            <p><?= $commentControl['closed'] ? 'Comments are turned off for this whole story.' : 'Readers may comment on this story&rsquo;s chapters.' ?>
                <button type="submit" class="lf-button lf-button--secondary"><?= $commentControl['closed'] ? 'Turn comments on' : 'Turn comments off' ?></button></p>
        </form>
    </section>
<?php endif; ?>
