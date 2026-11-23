<?php

/**
 * Storybook theme: the Leave kudos button and the kudos count for a story.
 *
 * @package LumoraFiction
 * @subpackage Theme
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later
 * @link https://coding.unloved-heart.net/scripts/lumorafiction
 * @source https://github.com/intothisshadow/LumoraFiction
 * @since 1.6.0
 */

declare(strict_types=1);

$forms = lf_items('kudos.forms');

?>
<?php if (lf_has('kudos.count_label')): ?>
    <div class="lf-kudos<?= lf_has('kudos.given') ? ' lf-kudos--given' : '' ?>" id="kudos">
        <?php foreach ($forms as $form): ?>
            <form class="lf-kudos__form" method="post" action="<?= lf_e($form['action'] ?? '') ?>">
                <input type="hidden" name="csrf_token" value="<?= lf_e($form['csrf_token'] ?? '') ?>">
                <?php foreach (is_array($form['hidden'] ?? null) ? $form['hidden'] : [] as $name => $value): ?>
                    <input type="hidden" name="<?= lf_e($name) ?>" value="<?= lf_e($value) ?>">
                <?php endforeach; ?>
                <button class="lf-button lf-kudos__button lf-kudos__button--<?= lf_e($form['kind'] ?? 'give') ?>" type="submit"><?= lf_e($form['submit'] ?? 'Leave kudos') ?></button>
            </form>
        <?php endforeach; ?>
        <?php if (lf_has('kudos.given')): ?>
            <p class="lf-kudos__given">You left kudos on this story.</p>
        <?php endif; ?>
        <p class="lf-kudos__count"><span class="lf-screen-reader-text">Kudos given to this story: </span><?php lf_field('kudos.count_label'); ?></p>
    </div>
<?php endif; ?>
