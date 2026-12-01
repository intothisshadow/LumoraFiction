<?php

/**
 * Loads the search box script on the account form where a reader chooses their time zone.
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

namespace LumoraFiction\Core\Theme;

use LumoraFiction\Core\Hooks\HookManager;
use LumoraFiction\Helpers\Html;

/**
 * Every theme already fires lf_form_fields inside each account form, so no theme needs a change to get the script.
 */
final class TimeZoneSearchScript
{
    private const FORM = 'account_time_zone';

    public function register(HookManager $hooks): void
    {
        $hooks->addAction('lf_form_fields', $this->print(...));
    }

    public function print(string $formId = ''): void
    {
        $url = $formId === self::FORM ? (ThemeContext::current()?->assetUrl('js/time-zone.js') ?? '') : '';

        if ($url !== '') {
            echo '<script src="', Html::e($url), '" defer data-lf-time-zone></script>', "\n";
        }
    }
}
