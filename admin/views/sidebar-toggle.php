<?php

/**
 * A button that collapses and expands the admin menu, drawn above and below it. Hidden until the script that works it has run.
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

/** @var 'top'|'bottom' $sidebarEdge */
?>
<button type="button" class="lf-sidebar-toggle lf-sidebar-toggle--<?= Html::e($sidebarEdge) ?>" data-lf-sidebar-toggle aria-controls="lf-admin-menu" aria-expanded="true" title="Collapse menu" hidden>
    <svg class="lf-sidebar-toggle__icon" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M11 6l-6 6 6 6M19 6l-6 6 6 6"/></svg>
    <span class="lf-visually-hidden">Admin menu</span>
</button>
