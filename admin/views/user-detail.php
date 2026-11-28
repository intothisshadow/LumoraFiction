<?php

/**
 * Admin view: one person's account, with the forms that change their role and publishing rights.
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

use LumoraFiction\Core\Security\PublishingPolicy;
use LumoraFiction\Helpers\Html;
use LumoraFiction\Models\PublicationState;
use LumoraFiction\Models\PublishingOverride;
use LumoraFiction\Models\User;
use LumoraFiction\Models\UserRole;
use LumoraFiction\Models\UserStatus;

/** @var User $person */
/** @var bool $isSelf */
/** @var array<string, int> $counts stories by publication state */
/** @var list<PublicationState> $states */
/** @var string $publicUrl empty until the person has a public story */
/** @var list<UserRole> $roles */
/** @var list<PublishingOverride> $overrides */
/** @var bool $siteHoldsFirst */
/** @var string $csrfToken */
/** @var string $roleUrl */
/** @var string $publishingUrl */
/** @var string $suspendUrl */
/** @var string $reinstateUrl */
/** @var string $listUrl */
/** @var array{about_html: string, avatar_url: string} $profile */
/** @var string $clearAboutUrl */
/** @var string $removePictureUrl */
/** @var 'password'|'confirmation'|null $pendingLink */
/** @var string $linkUrl */

$roleHints = [
    UserRole::Administrator->value => 'Manages the whole site, including accounts and settings.',
    UserRole::Editor->value => 'Reviews and edits every story, and publishes without review.',
    UserRole::Author->value => 'Writes and manages their own stories.',
    UserRole::Reader->value => 'Reads, and keeps bookmarks. Cannot write.',
];
$statusClass = match ($person->status) {
    UserStatus::Active => ' lf-status--ok',
    UserStatus::Pending => ' lf-status--warning',
    UserStatus::Suspended => ' lf-status--error',
    UserStatus::Deleted => '',
};
?>
<p><a href="<?= Html::e($listUrl) ?>">&larr; All users</a></p>

<div class="lf-card">
    <h2><?= Html::e($person->displayName) ?></h2>
    <table class="lf-table lf-user-summary">
        <tbody>
            <tr><th scope="row">Login name</th><td><?= Html::e($person->loginName) ?></td></tr>
            <tr><th scope="row">Role</th><td><?= Html::e($person->role->label()) ?></td></tr>
            <tr><th scope="row">Publishing</th><td><?= PublishingPolicy::allowsWriting($person->role) ? 'Can publish' : 'Reader only' ?><?= $person->role === UserRole::Author && !PublishingPolicy::allowsWriting($person->role) ? ' <span class="lf-hint">(the site lets only staff publish, so this account has a Reader&rsquo;s abilities for now)</span>' : '' ?></td></tr>
            <tr><th scope="row">Status</th><td><span class="lf-status<?= Html::e($statusClass) ?>"><?= Html::e(ucfirst($person->status->value)) ?></span></td></tr>
            <tr><th scope="row">Joined</th><td><?= Html::e(\LumoraFiction\Core\Time\LocalTime::format($person->createdAt, 'Y-m-d')) ?></td></tr>
            <tr><th scope="row">Email address</th><td><?= Html::e($person->email) ?> (<?= $person->emailVerifiedAt === null ? 'not confirmed' : 'confirmed' ?>)</td></tr>
            <tr>
                <th scope="row">Public page</th>
                <td><?php if ($publicUrl !== ''): ?><a href="<?= Html::e($publicUrl) ?>" target="_blank" rel="noopener">View their author page<span class="lf-visually-hidden"> (opens in a new tab)</span></a><?php else: ?>None yet. It appears once they have published a story.<?php endif; ?></td>
            </tr>
            <tr>
                <th scope="row">Stories</th>
                <td><?= Html::e(implode(' · ', array_map(static fn (PublicationState $state): string => $state->label() . ': ' . (int) ($counts[$state->value] ?? 0), $states))) ?></td>
            </tr>
        </tbody>
    </table>
</div>

<?php if ($profile['about_html'] !== '' || $profile['avatar_url'] !== ''): ?>
    <div class="lf-card">
        <h2>Author information</h2>
        <p class="lf-hint">What this person has written about themselves for their public author page.</p>
        <?php if ($profile['avatar_url'] !== ''): ?>
            <p><img class="lf-avatar-field__image" src="<?= Html::e($profile['avatar_url']) ?>" width="100" height="100" alt="Their picture"></p>
        <?php endif; ?>
        <?php if ($profile['about_html'] !== ''): ?>
            <?php // Already through the content sanitiser, the same markup the public page prints. ?>
            <div class="lf-user-about"><?= $profile['about_html'] ?></div>
        <?php endif; ?>
        <?php if (!$isSelf): ?>
            <div class="lf-actions">
                <?php if ($profile['about_html'] !== ''): ?>
                    <form method="post" action="<?= Html::e($clearAboutUrl) ?>" class="lf-inline-form">
                        <input type="hidden" name="csrf_token" value="<?= Html::e($csrfToken) ?>">
                        <button type="submit" class="lf-button lf-button--secondary">Clear author information</button>
                    </form>
                <?php endif; ?>
                <?php if ($profile['avatar_url'] !== ''): ?>
                    <form method="post" action="<?= Html::e($removePictureUrl) ?>" class="lf-inline-form">
                        <input type="hidden" name="csrf_token" value="<?= Html::e($csrfToken) ?>">
                        <button type="submit" class="lf-button lf-button--secondary">Remove picture</button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($pendingLink !== null): ?>
    <form method="post" action="<?= Html::e($linkUrl) ?>" class="lf-form">
        <input type="hidden" name="csrf_token" value="<?= Html::e($csrfToken) ?>">
        <div class="lf-card">
            <h2>Waiting for a link</h2>
            <?php if ($pendingLink === 'password'): ?>
                <p>They have not chosen a password yet. The link in the email lasts seven days; sending a new one replaces it.</p>
                <p><button type="submit" class="lf-button lf-button--secondary">Email a link to choose a password</button></p>
            <?php else: ?>
                <p>They have not confirmed their email address yet. The link in the email lasts two days; sending a new one replaces it.</p>
                <p><button type="submit" class="lf-button lf-button--secondary">Send the confirmation email again</button></p>
            <?php endif; ?>
        </div>
    </form>
<?php endif; ?>

<?php if ($isSelf): ?>
    <p class="lf-hint">This is your own account. You cannot change your role or suspend yourself here; change your details from your account page, or ask another administrator.</p>
<?php else: ?>
    <form method="post" action="<?= Html::e($roleUrl) ?>" class="lf-form">
        <input type="hidden" name="csrf_token" value="<?= Html::e($csrfToken) ?>">
        <div class="lf-card">
            <h2>Role</h2>
            <div class="lf-field">
                <label for="role">Role</label>
                <select id="role" name="role" aria-describedby="role_hint">
                    <?php foreach ($roles as $role): ?>
                        <option value="<?= Html::e($role->value) ?>"<?= $person->role === $role ? ' selected' : '' ?>><?= Html::e($role->label()) ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="lf-hint" id="role_hint"><?= Html::e(implode(' ', array_map(static fn (UserRole $role): string => $role->label() . ': ' . $roleHints[$role->value], $roles))) ?> The site always keeps at least one active administrator.<?= PublishingPolicy::mode() === PublishingPolicy::STAFF ? ' Because only staff can publish on this site, an Author stays reader-only until that setting changes.' : (PublishingPolicy::mode() === PublishingPolicy::APPROVED ? ' This site lets only Authors an administrator has approved publish, so giving the Author role is that approval.' : '') ?></p>
            </div>
            <div class="lf-field">
                <label for="role_reason">Reason (optional)</label>
                <input type="text" id="role_reason" name="reason" maxlength="1000" aria-describedby="role_reason_hint">
                <p class="lf-hint" id="role_reason_hint">Kept in the activity log with this change.</p>
            </div>
            <p><button type="submit" class="lf-button">Change role</button></p>
        </div>
    </form>

    <?php if ($person->role === UserRole::Author): ?>
        <form method="post" action="<?= Html::e($publishingUrl) ?>" class="lf-form">
            <input type="hidden" name="csrf_token" value="<?= Html::e($csrfToken) ?>">
            <div class="lf-card">
                <h2>Publishing rights</h2>
                <div class="lf-field">
                    <label for="publishing">When this author sends a story</label>
                    <select id="publishing" name="publishing" aria-describedby="publishing_hint">
                        <option value=""<?= $person->publishingOverride === null ? ' selected' : '' ?>>Follow the site setting</option>
                        <?php foreach ($overrides as $override): ?>
                            <option value="<?= Html::e($override->value) ?>"<?= $person->publishingOverride === $override ? ' selected' : '' ?>><?= Html::e($override->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="lf-hint" id="publishing_hint">
                        <strong>Follow the site setting</strong>:
                        <?= $siteHoldsFirst ? 'their first story waits for approval, and later ones publish directly once one of theirs has been published.' : 'their stories publish directly.' ?>
                        <strong>Publishes without review</strong>: every story they send goes live at once.
                        <strong>Every story is reviewed</strong>: every story they send waits for an editor, however many they have published.
                        This applies from their next submission; stories already published stay published.<?= PublishingPolicy::mode() === PublishingPolicy::STAFF ? ' It has no effect while the site lets only staff publish.' : '' ?>
                    </p>
                </div>
                <p><button type="submit" class="lf-button">Save publishing rights</button></p>
            </div>
        </form>
    <?php endif; ?>

    <div class="lf-card">
        <h2>Access</h2>
        <?php if ($person->status === UserStatus::Suspended): ?>
            <p>This account is suspended. They cannot sign in or write.</p>
            <p><a href="<?= Html::e($reinstateUrl) ?>" class="lf-button">Reinstate this account&hellip;</a></p>
        <?php else: ?>
            <p>Suspending signs them out and stops them signing in or writing. Their stories stay as they are unless you choose to take them out of view.</p>
            <p><a href="<?= Html::e($suspendUrl) ?>" class="lf-button lf-button--secondary">Suspend this account&hellip;</a></p>
        <?php endif; ?>
    </div>
<?php endif; ?>
