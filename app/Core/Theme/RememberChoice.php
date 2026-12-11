<?php

/**
 * Draws the "Keep me signed in" box on the sign-in form, so themes do not have to build it.
 *
 * @package LumoraFiction
 * @subpackage Theme
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later
 * @link https://coding.unloved-heart.net/scripts/lumorafiction
 * @source https://github.com/intothisshadow/LumoraFiction
 * @since 1.8.0
 */

declare(strict_types=1);

namespace LumoraFiction\Core\Theme;

use LumoraFiction\Core\Hooks\HookManager;
use LumoraFiction\Core\Security\RememberMe;

final class RememberChoice
{
    public function __construct(private readonly RememberMe $remember)
    {
    }

    public function register(HookManager $hooks): void
    {
        $hooks->addAction('lf_form_options', $this->print(...));
    }

    public function print(string $formId = ''): void
    {
        // Always unticked: the choice is never stored or echoed back.
        if ($formId !== 'account_sign_in' || !$this->remember->enabled()) {
            return;
        }

        echo '<div class="lf-form__field lf-form__choice">',
            '<input type="checkbox" class="lf-form__checkbox" id="lf-field-remember" name="remember" value="1">',
            '<label for="lf-field-remember">Keep me signed in</label>',
            '</div>', "\n";
    }
}
