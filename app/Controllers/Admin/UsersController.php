<?php

/**
 * The Users screen: make an account, find one, change its role, suspend or reinstate it, and set an author's publishing rights.
 *
 * @package LumoraFiction
 * @subpackage Controllers
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later
 * @link https://coding.unloved-heart.net/scripts/lumorafiction
 * @source https://github.com/intothisshadow/LumoraFiction
 * @since 0.1.0
 */

declare(strict_types=1);

namespace LumoraFiction\Controllers\Admin;

use LumoraFiction\Core\Admin\AdminUrl;
use LumoraFiction\Core\Admin\AdminView;
use LumoraFiction\Core\Admin\BulkBar;
use LumoraFiction\Core\Configuration;
use LumoraFiction\Core\Http\FlashMessages;
use LumoraFiction\Core\Http\PublicUrl;
use LumoraFiction\Core\Http\Request;
use LumoraFiction\Core\Http\Response;
use LumoraFiction\Core\Security\Csrf;
use LumoraFiction\Core\Security\PasswordPolicy;
use LumoraFiction\Models\Capability;
use LumoraFiction\Models\PublicationState;
use LumoraFiction\Models\PublishingOverride;
use LumoraFiction\Models\User;
use LumoraFiction\Models\UserRole;
use LumoraFiction\Models\UserStatus;
use LumoraFiction\Services\AuthorProfileException;
use LumoraFiction\Services\AuthorProfileService;
use LumoraFiction\Services\AuthService;
use LumoraFiction\Services\StoryService;
use LumoraFiction\Services\UserAdminException;
use LumoraFiction\Services\UserAdminService;
use LumoraFiction\Services\UserService;

/**
 * Every action is refused by the service unless the person may manage users; this is the only screen that prints
 * other people's login names, so an administrator can tell accounts apart and find one by it. Each change asks for its
 * own token, and the two that take someone's access away or give it back have a page of their own.
 */
final class UsersController extends WriterController
{
    private const PATH = 'users';

    private const PER_PAGE = 25;

    private const TOKEN = 'admin_users';

    public function __construct(
        AuthService $auth,
        AdminView $view,
        FlashMessages $flash,
        private readonly UserAdminService $admin,
        private readonly UserService $users,
        private readonly StoryService $stories,
        private readonly Configuration $config,
        private readonly AuthorProfileService $profiles,
        private readonly PasswordPolicy $passwords,
    ) {
        parent::__construct($auth, $view, $flash);
    }

    /**
     * @param array<string, string> $params
     */
    public function index(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageUsers, self::PATH);

        if ($user instanceof Response) {
            return $user;
        }

        $filters = [
            'search' => mb_substr(trim($request->queryValue('q') ?? ''), 0, 100),
            'role' => UserRole::tryFrom($request->queryValue('role') ?? '')?->value ?? '',
            'status' => UserStatus::tryFrom($request->queryValue('status') ?? '')?->value ?? '',
        ];

        $sort = UserAdminService::sortFrom($request->queryValue('sort'), $request->queryValue('dir'));
        $total = $this->admin->count($user, $filters);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $requested = $request->queryValue('page');
        $page = min($pages, max(1, $requested !== null && ctype_digit($requested) ? (int) min((int) $requested, 100000) : 1));

        return $this->view->render('users-list', [
            'people' => $this->admin->list($user, $filters, self::PER_PAGE, ($page - 1) * self::PER_PAGE, $sort),
            'sort' => $sort,
            'filters' => $filters,
            'roles' => UserRole::cases(),
            'statuses' => UserStatus::cases(),
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'listUrl' => AdminUrl::to(self::PATH),
            'newUrl' => AdminUrl::to(self::PATH . '/new'),
            'personUrl' => AdminUrl::to(self::PATH),
            'selfId' => $user->id,
            'bulkUrl' => AdminUrl::to(self::PATH . '/bulk'),
            'csrfToken' => Csrf::token(self::TOKEN),
        ], $user, 'Users', self::PATH, $this->flash->pull($request->cookies));
    }

    /**
     * Suspends, reinstates, changes the role or publishing setting of, or sends a password reset to, the ticked accounts.
     * Every one of them asks first on a page that names the accounts and takes the shared reason or choice.
     *
     * @param array<string, string> $params
     */
    public function bulk(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageUsers, self::PATH);

        if ($user instanceof Response) {
            return $user;
        }

        $kept = BulkBar::kept($request, UserAdminService::sortFrom($request->input('sort'), $request->input('dir')), [
            'q' => mb_substr(trim($request->input('q') ?? ''), 0, 100),
            'role' => UserRole::tryFrom($request->input('role') ?? '')?->value ?? '',
            'status' => UserStatus::tryFrom($request->input('status') ?? '')?->value ?? '',
        ]);
        $back = BulkBar::listUrl(AdminUrl::to(self::PATH), $kept);
        $input = $this->bulkInput($request, self::TOKEN, UserAdminService::BULK_ACTIONS, 'accounts', $back);

        if ($input instanceof Response) {
            return $input;
        }

        $action = $input['action'];
        $role = UserRole::tryFrom($request->input('role_choice') ?? '');
        $choice = $request->input('publishing') ?? '';
        $override = PublishingOverride::tryFrom($choice);
        $errors = [];

        if ($action === 'role' && $role === null && $request->checked('confirmed')) {
            $errors['role_choice'] = 'Choose one of the roles listed.';
        }

        if ($action === 'publishing' && $choice !== '' && $override === null) {
            $errors['publishing'] = 'Choose one of the options listed.';
        }

        if (!$request->checked('confirmed') || $errors !== []) {
            return $this->bulkPage($request, $user, $action, $input['ids'], $kept, $request->input('reason') ?? '', $errors, $errors === [] ? 200 : 422);
        }

        $options = ['publishing' => $override, 'reason' => $request->input('reason') ?? '', 'unpublish' => $request->checked('unpublish')];

        if ($role !== null) {
            $options['role'] = $role;
        }

        try {
            $result = $this->admin->bulk($user, $action, $input['ids'], $options, $request->ip());
        } catch (UserAdminException $exception) {
            return $this->bulkPage($request, $user, $action, $input['ids'], $kept, $request->input('reason') ?? '', ['reason' => $exception->getMessage()], 422);
        }

        $this->flash->add($result->flashType(), $result->summary([
            'suspend' => 'suspended and signed out',
            'reinstate' => 'reinstated',
            'role' => 'given the new role',
            'publishing' => 'given the new publishing setting',
            'reset' => 'sent a password reset link',
        ][$action], 'account'));

        return Response::redirect($back, 303);
    }

    /**
     * @param list<int> $ids
     * @param array<string, string> $kept
     * @param array<string, string> $errors
     */
    private function bulkPage(Request $request, User $user, string $action, array $ids, array $kept, string $reason, array $errors, int $status): Response
    {
        // Only accounts that exist and are not the person's own are listed, so the page never names anything else.
        $items = [];

        foreach ($ids as $id) {
            $person = $id === $user->id ? null : $this->users->findById($id);

            if ($person !== null && $person->status !== UserStatus::Deleted) {
                $items[] = ['id' => $person->id, 'label' => $person->displayName . ' (' . $person->loginName . ')'];
            }
        }

        return $this->view->render('users-bulk', [
            'action' => $action,
            'items' => $items,
            'roles' => UserRole::cases(),
            'reason' => $reason,
            'limit' => StoryService::REASON_MAX,
            'errors' => $errors,
            'errorSummary' => $this->errorSummary($errors),
            'fields' => ['bulk_action' => $action] + $kept,
            'csrfToken' => Csrf::token(self::TOKEN),
            'formUrl' => AdminUrl::to(self::PATH . '/bulk'),
            'backUrl' => BulkBar::listUrl(AdminUrl::to(self::PATH), $kept),
        ], $user, 'Change several accounts', self::PATH, $this->flash->pull($request->cookies), $status);
    }

    /**
     * @param array<string, string> $params
     */
    public function showCreate(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageUsers, self::PATH);

        if ($user instanceof Response) {
            return $user;
        }

        return $this->createPage($request, $user, ['role' => UserRole::Reader->value, 'password_choice' => 'link', 'confirmation' => 'confirmed'], [], 200);
    }

    /**
     * @param array<string, string> $params
     */
    public function create(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageUsers, self::PATH);

        if ($user instanceof Response) {
            return $user;
        }

        // The password is read apart from these so it can never be printed back into the form.
        $values = [
            'login_name' => trim($request->input('login_name') ?? ''),
            'display_name' => trim($request->input('display_name') ?? ''),
            'email' => trim($request->input('email') ?? ''),
            'role' => $request->input('role') ?? '',
            'password_choice' => $request->input('password_choice') === 'type' ? 'type' : 'link',
            'confirmation' => $request->input('confirmation') === 'email' ? 'email' : 'confirmed',
        ];

        if (!$this->validToken($request, self::TOKEN)) {
            return $this->createPage($request, $user, $values, ['form' => self::STALE_FORM], 400);
        }

        $role = UserRole::tryFrom($values['role']);

        if ($role === null) {
            return $this->createPage($request, $user, $values, ['role' => 'Choose one of the roles listed.'], 422);
        }

        $byLink = $values['password_choice'] === 'link';

        try {
            $made = $this->admin->createAccount(
                $user,
                $values['login_name'],
                $values['display_name'],
                $values['email'],
                $role,
                $byLink ? null : ($request->input('password') ?? ''),
                $values['confirmation'] === 'confirmed',
                $request->ip(),
            );
        } catch (UserAdminException $exception) {
            return $this->createPage($request, $user, $values, ['form' => $exception->getMessage()], 422);
        }

        if ($made->user === null) {
            return $this->createPage($request, $user, $values, $made->errors, 422);
        }

        $message = 'The account for ' . $made->user->displayName . ' was made.';

        if ($made->emailSent === false) {
            return $this->back($made->user, 'warning', $message . ' The email could not be sent, so use the button under Waiting for a link to send it again.');
        }

        if ($made->emailSent === true) {
            $message .= $byLink ? ' A link to choose a password was emailed to them.' : ' An email asking them to confirm their address was sent.';
        }

        return $this->back($made->user, 'success', $message);
    }

    /**
     * Sends the password or confirmation link an account is waiting for.
     *
     * @param array<string, string> $params
     */
    public function sendLink(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageUsers, self::PATH);

        if ($user instanceof Response) {
            return $user;
        }

        $person = $this->person($params);

        if ($person === null) {
            return $this->missing('That account does not exist.', self::PATH);
        }

        if (!$this->validToken($request, self::TOKEN)) {
            return $this->back($person, 'error', self::STALE_FORM);
        }

        try {
            $link = $this->admin->resendAccountLink($user, $person->id, $request->ip());
        } catch (UserAdminException $exception) {
            return $this->back($person, 'error', $exception->getMessage());
        }

        return $this->back($person, 'success', $link === 'password'
            ? 'A link to choose a password was emailed to ' . $person->displayName . '.'
            : 'The confirmation email was sent to ' . $person->displayName . ' again.');
    }

    /**
     * @param array<string, string> $values never the password
     * @param array<string, string> $errors
     */
    private function createPage(Request $request, User $user, array $values, array $errors, int $status): Response
    {
        return $this->view->render('user-new', [
            'values' => $values + ['login_name' => '', 'display_name' => '', 'email' => ''],
            'roles' => UserRole::cases(),
            'passwordMinimum' => $this->passwords->minLength(),
            'errors' => $errors,
            'errorSummary' => $this->errorSummary($errors),
            'csrfToken' => Csrf::token(self::TOKEN),
            'action' => AdminUrl::to(self::PATH . '/new'),
            'listUrl' => AdminUrl::to(self::PATH),
        ], $user, 'Add new user', self::PATH, $this->flash->pull($request->cookies), $status);
    }

    /**
     * @param array<string, string> $params
     */
    public function show(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageUsers, self::PATH);

        if ($user instanceof Response) {
            return $user;
        }

        $person = $this->person($params);

        return $person === null ? $this->missing('That account does not exist.', self::PATH) : $this->personPage($request, $user, $person);
    }

    /**
     * @param array<string, string> $params
     */
    public function changeRole(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageUsers, self::PATH);

        if ($user instanceof Response) {
            return $user;
        }

        $person = $this->person($params);

        if ($person === null) {
            return $this->missing('That account does not exist.', self::PATH);
        }

        if (!$this->validToken($request, self::TOKEN)) {
            return $this->back($person, 'error', self::STALE_FORM);
        }

        $role = UserRole::tryFrom($request->input('role') ?? '');

        if ($role === null) {
            return $this->back($person, 'error', 'Choose one of the roles listed.');
        }

        try {
            $this->admin->changeRole($user, $person->id, $role, $request->input('reason') ?? '', $request->ip());
        } catch (UserAdminException $exception) {
            return $this->back($person, 'error', $exception->getMessage());
        }

        return $this->back($person, 'success', $person->displayName . ' is now ' . $this->article($role) . ' ' . strtolower($role->label()) . '.');
    }

    /**
     * @param array<string, string> $params
     */
    public function setPublishing(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageUsers, self::PATH);

        if ($user instanceof Response) {
            return $user;
        }

        $person = $this->person($params);

        if ($person === null) {
            return $this->missing('That account does not exist.', self::PATH);
        }

        if (!$this->validToken($request, self::TOKEN)) {
            return $this->back($person, 'error', self::STALE_FORM);
        }

        $choice = $request->input('publishing') ?? '';
        $override = PublishingOverride::tryFrom($choice);

        // An empty choice means "follow the site setting"; anything else that is not a known value is refused.
        if ($choice !== '' && $override === null) {
            return $this->back($person, 'error', 'Choose one of the options listed.');
        }

        try {
            $this->admin->setPublishingRights($user, $person->id, $override, $request->ip());
        } catch (UserAdminException $exception) {
            return $this->back($person, 'error', $exception->getMessage());
        }

        return $this->back($person, 'success', 'Publishing rights saved for ' . $person->displayName . '.');
    }

    /**
     * @param array<string, string> $params
     */
    public function showSuspend(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageUsers, self::PATH);

        if ($user instanceof Response) {
            return $user;
        }

        $person = $this->person($params);

        if ($person === null) {
            return $this->missing('That account does not exist.', self::PATH);
        }

        if ($person->id === $user->id || $person->status === UserStatus::Suspended) {
            return $this->back($person, 'error', $person->id === $user->id ? 'You cannot suspend your own account.' : 'That account is already suspended.');
        }

        return $this->suspendPage($request, $user, $person, '', false, [], 200);
    }

    /**
     * @param array<string, string> $params
     */
    public function suspend(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageUsers, self::PATH);

        if ($user instanceof Response) {
            return $user;
        }

        $person = $this->person($params);

        if ($person === null) {
            return $this->missing('That account does not exist.', self::PATH);
        }

        $reason = $request->input('reason') ?? '';
        $unpublish = $request->checked('unpublish');

        if (!$this->validToken($request, self::TOKEN)) {
            return $this->suspendPage($request, $user, $person, $reason, $unpublish, ['form' => self::STALE_FORM], 400);
        }

        try {
            $count = $this->admin->suspend($user, $person->id, $unpublish, $reason, $request->ip());
        } catch (UserAdminException $exception) {
            return $this->suspendPage($request, $user, $person, $reason, $unpublish, ['form' => $exception->getMessage()], 422);
        }

        $message = $person->displayName . ' is suspended and signed out.';

        if ($unpublish) {
            $message .= ' ' . $count . ($count === 1 ? ' story was' : ' stories were') . ' taken out of view.';
        }

        return $this->back($person, 'success', $message);
    }

    /**
     * @param array<string, string> $params
     */
    public function showReinstate(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageUsers, self::PATH);

        if ($user instanceof Response) {
            return $user;
        }

        $person = $this->person($params);

        if ($person === null) {
            return $this->missing('That account does not exist.', self::PATH);
        }

        if ($person->status !== UserStatus::Suspended) {
            return $this->back($person, 'error', 'That account is not suspended.');
        }

        return $this->reinstatePage($request, $user, $person, '', [], 200);
    }

    /**
     * @param array<string, string> $params
     */
    public function reinstate(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageUsers, self::PATH);

        if ($user instanceof Response) {
            return $user;
        }

        $person = $this->person($params);

        if ($person === null) {
            return $this->missing('That account does not exist.', self::PATH);
        }

        $reason = $request->input('reason') ?? '';

        if (!$this->validToken($request, self::TOKEN)) {
            return $this->reinstatePage($request, $user, $person, $reason, ['form' => self::STALE_FORM], 400);
        }

        try {
            $changed = $this->admin->reinstate($user, $person->id, $reason, $request->ip());
        } catch (UserAdminException $exception) {
            return $this->reinstatePage($request, $user, $person, $reason, ['form' => $exception->getMessage()], 422);
        }

        return $this->back($person, 'success', $changed->status === UserStatus::Pending
            ? $person->displayName . ' can sign in again once they confirm their email address.'
            : $person->displayName . ' can sign in again.');
    }

    /**
     * @param array<string, string> $params
     */
    private function person(array $params): ?User
    {
        $id = $this->idFrom($params);

        return $id === 0 ? null : $this->users->findById($id);
    }

    private function personPage(Request $request, User $user, User $person): Response
    {
        $counts = $this->stories->countsByState($person->id);
        $published = $counts[PublicationState::Published->value] ?? 0;

        return $this->view->render('user-detail', [
            'person' => $person,
            'isSelf' => $person->id === $user->id,
            'counts' => $counts,
            'states' => PublicationState::cases(),
            // The author page only answers once something is public, so no dead link is offered before that.
            'publicUrl' => $published > 0 ? PublicUrl::author($person->slug) : '',
            'roles' => UserRole::cases(),
            'overrides' => PublishingOverride::cases(),
            'siteHoldsFirst' => $this->config->setting('publishing.hold_first_story') === true,
            'csrfToken' => Csrf::token(self::TOKEN),
            'roleUrl' => AdminUrl::to(self::PATH . '/' . $person->id . '/role'),
            'publishingUrl' => AdminUrl::to(self::PATH . '/' . $person->id . '/publishing'),
            'suspendUrl' => AdminUrl::to(self::PATH . '/' . $person->id . '/suspend'),
            'reinstateUrl' => AdminUrl::to(self::PATH . '/' . $person->id . '/reinstate'),
            'pendingLink' => $person->id === $user->id ? null : $this->admin->pendingLink($person),
            'linkUrl' => AdminUrl::to(self::PATH . '/' . $person->id . '/send-link'),
            'profile' => $this->profiles->publicView($person->id),
            'clearAboutUrl' => AdminUrl::to(self::PATH . '/' . $person->id . '/author-clear'),
            'removePictureUrl' => AdminUrl::to(self::PATH . '/' . $person->id . '/author-picture-remove'),
            'listUrl' => AdminUrl::to(self::PATH),
        ], $user, $person->displayName, self::PATH, $this->flash->pull($request->cookies));
    }

    /**
     * @param array<string, string> $params
     */
    public function clearAuthorInformation(array $params, Request $request): Response
    {
        return $this->moderateProfile($params, $request, fn (User $admin, User $person): bool => $this->profiles->clearAbout($admin, $person->id, $request->ip()), 'Their author information was cleared.', 'They have no author information to clear.');
    }

    /**
     * @param array<string, string> $params
     */
    public function removeAuthorPicture(array $params, Request $request): Response
    {
        return $this->moderateProfile($params, $request, fn (User $admin, User $person): bool => $this->profiles->removeAvatar($admin, $person->id, $request->ip()), 'Their picture was removed.', 'They have no picture to remove.');
    }

    /**
     * @param array<string, string> $params
     * @param \Closure(User, User): bool $action true when something was changed
     */
    private function moderateProfile(array $params, Request $request, \Closure $action, string $done, string $nothing): Response
    {
        $user = $this->guard($request, Capability::ManageUsers, self::PATH);

        if ($user instanceof Response) {
            return $user;
        }

        $person = $this->person($params);

        if ($person === null) {
            return $this->missing('That account does not exist.', self::PATH);
        }

        if (!$this->validToken($request, self::TOKEN)) {
            return $this->back($person, 'error', self::STALE_FORM);
        }

        // An administrator edits their own profile on their own screen, so the moderation actions never act on oneself.
        if ($person->id === $user->id) {
            return $this->back($person, 'error', 'Change your own author profile from the Author profile screen.');
        }

        try {
            $changed = $action($user, $person);

            return $this->back($person, $changed ? 'success' : 'info', $changed ? $done : $nothing);
        } catch (AuthorProfileException) {
            return $this->back($person, 'error', 'You may not do that.');
        }
    }

    /**
     * @param array<string, string> $errors
     */
    private function suspendPage(Request $request, User $user, User $person, string $reason, bool $unpublish, array $errors, int $status): Response
    {
        $counts = $this->stories->countsByState($person->id);

        return $this->view->render('user-suspend', [
            'person' => $person,
            'reason' => $reason,
            'unpublish' => $unpublish,
            'liveStories' => ($counts[PublicationState::Published->value] ?? 0) + ($counts[PublicationState::Pending->value] ?? 0),
            'limit' => StoryService::REASON_MAX,
            'errors' => $errors,
            'errorSummary' => $this->errorSummary($errors),
            'csrfToken' => Csrf::token(self::TOKEN),
            'action' => AdminUrl::to(self::PATH . '/' . $person->id . '/suspend'),
            'backUrl' => AdminUrl::to(self::PATH . '/' . $person->id),
        ], $user, 'Suspend ' . $person->displayName, self::PATH, $this->flash->pull($request->cookies), $status);
    }

    /**
     * @param array<string, string> $errors
     */
    private function reinstatePage(Request $request, User $user, User $person, string $reason, array $errors, int $status): Response
    {
        return $this->view->render('user-reinstate', [
            'person' => $person,
            'needsConfirmation' => $this->admin->statusAfterReinstating($person) === UserStatus::Pending,
            'reason' => $reason,
            'limit' => StoryService::REASON_MAX,
            'errors' => $errors,
            'errorSummary' => $this->errorSummary($errors),
            'csrfToken' => Csrf::token(self::TOKEN),
            'action' => AdminUrl::to(self::PATH . '/' . $person->id . '/reinstate'),
            'backUrl' => AdminUrl::to(self::PATH . '/' . $person->id),
        ], $user, 'Reinstate ' . $person->displayName, self::PATH, $this->flash->pull($request->cookies), $status);
    }

    private function back(User $person, string $kind, string $message): Response
    {
        $this->flash->add($kind, $message);

        return Response::redirect(AdminUrl::to(self::PATH . '/' . $person->id), 303);
    }

    private function article(UserRole $role): string
    {
        return $role === UserRole::Administrator || $role === UserRole::Editor ? 'an' : 'a';
    }
}
