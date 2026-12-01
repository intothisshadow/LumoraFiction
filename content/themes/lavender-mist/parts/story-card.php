<?php

/**
 * Lavender Mist theme: one story in a list, from a "story" array with title, url, author, author_url, summary,
 * status, words, chapters, term_groups, updated and cover (thumb, full, alt). Any missing key is left out.
 *
 * @package LumoraFiction
 * @subpackage Theme
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later
 * @link https://coding.unloved-heart.net/scripts/lumorafiction
 * @source https://github.com/intothisshadow/LumoraFiction
 * @since 1.2.0
 */

declare(strict_types=1);

$story = is_array($story ?? null) ? $story : [];
$meta = array_filter([
    (string) ($story['status'] ?? ''),
    ($story['words'] ?? '') !== '' ? $story['words'] . ' words' : '',
    (string) ($story['chapters'] ?? ''),
], static fn (string $part): bool => $part !== '');
$updated = (string) ($story['updated'] ?? '');

?>
<article class="lf-story-card">
    <?php // The picture repeats the title link beside it, so it is hidden from keyboards and screen readers here; the story page describes it. ?>
    <a class="lf-story-card__cover" href="<?= lf_e($story['url'] ?? '') ?>" tabindex="-1" aria-hidden="true">
        <?php if (($story['cover']['thumb'] ?? '') !== ''): ?>
            <img class="lf-cover lf-cover--thumb lf-cover--<?= lf_e($story['cover']['orientation'] ?? 'portrait') ?>" src="<?= lf_e($story['cover']['thumb']) ?>"<?php if ((int) ($story['cover']['thumb_width'] ?? 0) > 0): ?> width="<?= (int) $story['cover']['thumb_width'] ?>" height="<?= (int) $story['cover']['thumb_height'] ?>"<?php endif; ?> alt="" loading="lazy" decoding="async">
        <?php else: ?>
            <span class="lf-cover lf-cover--placeholder"></span>
        <?php endif; ?>
    </a>
    <div class="lf-story-card__body">
        <h3 class="lf-story-card__title"><a href="<?= lf_e($story['url'] ?? '') ?>"><?= lf_e($story['title'] ?? '') ?></a></h3>
        <?php if (($story['author'] ?? '') !== ''): ?>
            <p class="lf-story-card__byline">by <?php if (($story['author_url'] ?? '') !== ''): ?><a href="<?= lf_e($story['author_url']) ?>"><?= lf_e($story['author']) ?></a><?php else: ?><?= lf_e($story['author']) ?><?php endif; ?></p>
        <?php endif; ?>
        <?php $series = is_array($story['series'] ?? null) ? $story['series'] : []; ?>
        <?php $collections = is_array($story['collections'] ?? null) ? $story['collections'] : []; ?>
        <?php if (($series['title'] ?? '') !== '' || $collections !== []): ?>
            <p class="lf-story-card__groupings">
                <?php if (($series['title'] ?? '') !== ''): ?>
                    <span class="lf-story-card__series"><?= lf_e($series['label'] ?? '') ?> in <a href="<?= lf_e($series['url'] ?? '') ?>"><?= lf_e($series['title']) ?></a></span>
                <?php endif; ?>
                <?php if ($collections !== []): ?>
                    <span class="lf-story-card__collections"><?= count($collections) === 1 ? 'In the collection' : 'In the collections' ?> <?php foreach (array_slice($collections, 0, 2) as $index => $collection): ?><?= $index > 0 ? ', ' : '' ?><a href="<?= lf_e($collection['url'] ?? '') ?>"><?= lf_e($collection['title'] ?? '') ?></a><?php endforeach; ?><?php if (count($collections) > 2): ?> and <?= count($collections) - 2 ?> more<?php endif; ?></span>
                <?php endif; ?>
            </p>
        <?php endif; ?>
        <?php if ($meta !== [] || $updated !== ''): ?>
            <p class="lf-story-card__meta"><?= lf_e(implode(' · ', $meta)) ?><?php if ($updated !== ''): ?><?= $meta !== [] ? ' · ' : '' ?>Updated <?php lf_time($updated, $story['updated_datetime'] ?? ''); ?><?php endif; ?></p>
        <?php endif; ?>
        <?php if (is_array($story['term_groups'] ?? null) && $story['term_groups'] !== []): ?>
            <dl class="lf-story-card__terms">
                <?php foreach ($story['term_groups'] as $group): ?>
                    <div class="lf-story-card__term-group lf-story-card__term-group--<?= lf_e($group['type'] ?? '') ?>">
                        <dt class="lf-story-card__term-label"><?= lf_e($group['label'] ?? '') ?></dt>
                        <dd class="lf-story-card__term-list">
                            <?php foreach (is_array($group['terms'] ?? null) ? $group['terms'] : [] as $term): ?><?php if (($term['url'] ?? '') !== ''): ?><a class="lf-term-link lf-story-card__term" href="<?= lf_e($term['url']) ?>"><?= lf_e($term['name'] ?? '') ?></a><?php else: ?><span class="lf-term-link lf-story-card__term"><?= lf_e($term['name'] ?? '') ?></span><?php endif; ?><?php endforeach; ?>
                            <?php if ((int) ($group['more'] ?? 0) > 0): ?><span class="lf-story-card__term-more">and <?= (int) $group['more'] ?> more</span><?php endif; ?>
                        </dd>
                    </div>
                <?php endforeach; ?>
            </dl>
        <?php endif; ?>
        <?php if (($story['summary'] ?? '') !== ''): ?>
            <p class="lf-story-card__summary"><?= lf_e($story['summary']) ?></p>
        <?php endif; ?>
    </div>
</article>
