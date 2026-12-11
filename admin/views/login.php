<?php

/**
 * The admin sign-in form.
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

use LumoraFiction\Helpers\Html;

/** @var string|null $error */
/** @var string $identity */
/** @var string $csrfToken */
/** @var list<array{type: string, message: string}> $messages */
/** @var string $loginUrl */
/** @var bool $offerRemember */
/** @var bool $confirm */
?>
<h1>Sign in</h1>

<?php if ($confirm): ?>
    <p class="lf-notice lf-notice--info" role="status">Please enter your password to open the admin area.</p>
<?php endif; ?>

<?php foreach ($messages as $message): ?>
    <p class="lf-notice lf-notice--<?= Html::e($message['type']) ?>" role="<?= in_array($message['type'], ['error', 'warning'], true) ? 'alert' : 'status' ?>"><?= Html::e($message['message']) ?></p>
<?php endforeach; ?>

<?php if ($error !== null): ?>
    <p class="lf-notice lf-notice--error" role="alert" id="lf-login-error"><?= Html::e($error) ?></p>
<?php endif; ?>

<form method="post" action="<?= Html::e($loginUrl) ?>" class="lf-form">
    <input type="hidden" name="csrf_token" value="<?= Html::e($csrfToken) ?>">

    <div class="lf-field">
        <label for="login_name">Login name or email address</label>
        <input type="text" id="login_name" name="login_name" value="<?= Html::e($identity) ?>" required autofocus autocomplete="username" autocapitalize="none" spellcheck="false"<?= $error !== null ? ' aria-describedby="lf-login-error"' : '' ?>>
    </div>

    <div class="lf-field">
        <label for="password">Password</label>
        <input type="password" id="password" name="password" required autocomplete="current-password"<?= $error !== null ? ' aria-describedby="lf-login-error"' : '' ?>>
    </div>

    <?php if ($offerRemember): ?>
        <div class="lf-choice">
            <input type="checkbox" id="remember" name="remember" value="1"<?= $confirm ? ' checked' : '' ?>>
            <label for="remember">Keep me signed in</label>
        </div>
    <?php endif; ?>

    <p><button type="submit" class="lf-button">Sign in</button></p>
</form>
