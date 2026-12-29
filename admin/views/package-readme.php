<?php

/**
 * The "View README" panel of one theme or plugin.
 *
 * @package LumoraFiction
 * @subpackage Admin
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later
 * @link https://coding.unloved-heart.net/scripts/lumorafiction
 * @source https://github.com/intothisshadow/LumoraFiction
 * @since 1.9.0
 */

declare(strict_types=1);

use LumoraFiction\Helpers\Html;

/** @var array{html: string|null, text: string, truncated: bool} $readme html is sanitised by PackageReadme */
/** @var string $readmeName the theme or plugin the README belongs to */
?>
<details class="lf-readme">
    <summary>View README<span class="lf-visually-hidden"> of <?= Html::e($readmeName) ?></span></summary>
    <?php // The box scrolls, so it takes focus for keyboard users. ?>
    <div class="lf-readme__body" role="region" aria-label="README of <?= Html::e($readmeName) ?>" tabindex="0">
        <?php if ($readme['html'] !== null): ?>
            <?= $readme['html'] ?>
        <?php else: ?>
            <pre class="lf-readme__text"><?= Html::e($readme['text']) ?></pre>
        <?php endif; ?>
        <?php if ($readme['truncated']): ?>
            <p class="lf-hint">The file is too long to show in full.</p>
        <?php endif; ?>
    </div>
</details>
