<?php

/**
 * A button that opens or closes every section of the admin menu, drawn above and below it. Hidden until the script that works it has run.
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

/** @var 'top'|'bottom' $menuEdge */
?>
<button type="button" class="lf-menu-all lf-menu-all--<?= Html::e($menuEdge) ?>" data-lf-menu-all aria-controls="lf-admin-menu" hidden>
    <svg class="lf-menu-all__icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M6 5l6 6 6-6M6 13l6 6 6-6"/></svg>
    <span data-lf-menu-all-label>Expand all</span>
</button>
