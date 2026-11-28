<?php

/**
 * Admin view: the form that makes an account by hand.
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
use LumoraFiction\Models\UserRole;
use LumoraFiction\Services\AccountRules;

/** @var array{login_name: string, display_name: string, email: string, role: string, password_choice: string, confirmation: string} $values */
/** @var list<UserRole> $roles */
/** @var int $passwordMinimum */
/** @var array<string, string> $errors */
/** @var string $errorSummary */
/** @var string $csrfToken */
/** @var string $action */
/** @var string $listUrl */

$invalid = static fn (string $field): string => isset($errors[$field]) ? ' aria-invalid="true"' : '';
$described = static fn (string $field): string => ' aria-describedby="' . $field . '_hint' . (isset($errors[$field]) ? ' ' . $field . '_error' : '') . '"';
$problem = static fn (string $field): string => isset($errors[$field]) ? '<p class="lf-error" id="' . $field . '_error">' . Html::e($errors[$field]) . '</p>' : '';
$fieldClass = static fn (string $field): string => 'lf-field' . (isset($errors[$field]) ? ' lf-field--error' : '');
$texts = [
    'login_name' => ['Login name', 'text', AccountRules::LOGIN_NAME_MAX, 'Private. They use it to sign in, and it is never shown to other people.'],
    'display_name' => ['Display name', 'text', AccountRules::DISPLAY_NAME_MAX, 'Public. It must be different from the login name.'],
    'email' => ['Email address', 'email', AccountRules::EMAIL_MAX, 'Each account needs its own address.'],
];
?>
<p><a href="<?= Html::e($listUrl) ?>">&larr; All users</a></p>

<?= $errorSummary ?>

<form method="post" action="<?= Html::e($action) ?>" class="lf-form" autocomplete="off">
    <input type="hidden" name="csrf_token" value="<?= Html::e($csrfToken) ?>">

    <div class="lf-card">
        <h2>Account</h2>
        <?php foreach ($texts as $field => [$label, $type, $length, $hint]): ?>
            <div class="<?= $fieldClass($field) ?>">
                <label for="<?= $field ?>"><?= $label ?></label>
                <input type="<?= $type ?>" id="<?= $field ?>" name="<?= $field ?>" value="<?= Html::e($values[$field]) ?>" maxlength="<?= (int) $length ?>" required autocomplete="off" autocapitalize="none" spellcheck="false"<?= $described($field) . $invalid($field) ?>>
                <p class="lf-hint" id="<?= $field ?>_hint"><?= $hint ?></p>
                <?= $problem($field) ?>
            </div>
        <?php endforeach; ?>
        <div class="<?= $fieldClass('role') ?>">
            <label for="role">Role</label>
            <select id="role" name="role" aria-describedby="role_hint<?= isset($errors['role']) ? ' role_error' : '' ?>">
                <?php foreach ($roles as $role): ?>
                    <option value="<?= Html::e($role->value) ?>"<?= $values['role'] === $role->value ? ' selected' : '' ?>><?= Html::e($role->label()) ?></option>
                <?php endforeach; ?>
            </select>
            <p class="lf-hint" id="role_hint">An Administrator manages the whole site, an Editor reviews and edits every story, an Author writes their own, and a Reader only reads.</p>
            <?= $problem('role') ?>
        </div>
    </div>

    <fieldset class="lf-card">
        <legend>Password</legend>
        <div class="lf-choice">
            <input type="radio" id="password_choice_link" name="password_choice" value="link"<?= $values['password_choice'] === 'link' ? ' checked' : '' ?> aria-describedby="password_choice_link_hint">
            <label for="password_choice_link">Let them choose it</label>
            <p class="lf-hint" id="password_choice_link_hint">They are emailed a link that lasts seven days. Nobody else ever sees their password.</p>
        </div>
        <div class="lf-choice">
            <input type="radio" id="password_choice_type" name="password_choice" value="type"<?= $values['password_choice'] === 'type' ? ' checked' : '' ?> aria-describedby="password_choice_type_hint">
            <label for="password_choice_type">I will type one</label>
            <p class="lf-hint" id="password_choice_type_hint">It is not emailed or shown again, so pass it to them yourself.</p>
        </div>
        <div class="<?= $fieldClass('password') ?>">
            <label for="password">Password (only when you type one)</label>
            <input type="password" id="password" name="password" autocomplete="new-password"<?= $described('password') . $invalid('password') ?>>
            <p class="lf-hint" id="password_hint">At least <?= (int) $passwordMinimum ?> characters. It has to be typed again if the form comes back.</p>
            <?= $problem('password') ?>
        </div>
    </fieldset>

    <fieldset class="lf-card">
        <legend>Email address</legend>
        <div class="lf-choice">
            <input type="radio" id="confirmation_confirmed" name="confirmation" value="confirmed"<?= $values['confirmation'] === 'confirmed' ? ' checked' : '' ?> aria-describedby="confirmation_confirmed_hint">
            <label for="confirmation_confirmed">Count it as confirmed</label>
            <p class="lf-hint" id="confirmation_confirmed_hint">The account is active at once.</p>
        </div>
        <div class="lf-choice">
            <input type="radio" id="confirmation_email" name="confirmation" value="email"<?= $values['confirmation'] === 'email' ? ' checked' : '' ?> aria-describedby="confirmation_email_hint">
            <label for="confirmation_email">Ask them to confirm it</label>
            <p class="lf-hint" id="confirmation_email_hint">The account waits until they follow an emailed link. When they choose their own password, the password link does this too.</p>
        </div>
    </fieldset>

    <p><button type="submit" class="lf-button">Add new user</button></p>
</form>
