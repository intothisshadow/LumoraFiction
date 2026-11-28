<?php

/**
 * The picture library screens: an author's own "My pictures", and the staff list of every author's pictures with the
 * allowance setting.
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

namespace LumoraFiction\Controllers\Admin;

use LumoraFiction\Core\Admin\AdminUrl;
use LumoraFiction\Core\Admin\AdminView;
use LumoraFiction\Core\Admin\BulkResult;
use LumoraFiction\Core\Http\FlashMessages;
use LumoraFiction\Core\Http\Request;
use LumoraFiction\Core\Http\Response;
use LumoraFiction\Core\Media\CoverImageStore;
use LumoraFiction\Core\Media\ImageStore;
use LumoraFiction\Core\Security\Csrf;
use LumoraFiction\Models\Capability;
use LumoraFiction\Models\User;
use LumoraFiction\Services\AuthService;
use LumoraFiction\Services\AuthorMediaException;
use LumoraFiction\Services\AuthorMediaService;
use LumoraFiction\Services\AuthorMediaSettings;

/**
 * Who owns a picture is checked by the service on every call; these screens only choose which list to show. The staff
 * screens ask for the site administration capability on each route.
 */
final class AuthorMediaController extends WriterController
{
    private const PATH = 'my-pictures';

    private const STAFF_PATH = 'media/authors';

    private const TOKEN = 'admin_my_pictures';

    public function __construct(
        AuthService $auth,
        AdminView $view,
        FlashMessages $flash,
        private readonly AuthorMediaService $media,
        private readonly AuthorMediaSettings $settings,
    ) {
        parent::__construct($auth, $view, $flash);
    }

    /**
     * @param array<string, string> $params
     */
    public function index(array $params, Request $request): Response
    {
        $user = $this->writer($request, self::PATH);

        if ($user instanceof Response) {
            return $user;
        }

        $sort = $request->queryValue('sort') === 'name' ? 'name' : 'date';
        $found = $this->media->listFor($user, $sort, (int) ($request->queryValue('page') ?? 1));

        foreach ($found['images'] as &$entry) {
            $entry['stories'] = $this->media->storiesUsing($entry['image']->id);
        }

        unset($entry);

        return $this->view->render('my-pictures', [
            'found' => $found,
            'sort' => $sort,
            'files' => $this->media->files(),
            'used' => $this->media->usedBytes($user->id),
            'allowance' => $this->media->allowanceBytes(),
            'importable' => $this->media->importableCount($user),
            'available' => CoverImageStore::isAvailable(),
            'limit' => (string) round(ImageStore::limitBytes() / 1048576, 1),
            'labelMax' => AuthorMediaService::LABEL_MAX,
            'urls' => [
                'list' => AdminUrl::to(self::PATH),
                'upload' => AdminUrl::to(self::PATH . '/upload'),
                'delete' => AdminUrl::to(self::PATH . '/delete'),
                'import' => AdminUrl::to(self::PATH . '/import'),
                'stories' => AdminUrl::to('stories'),
            ],
            'csrfToken' => Csrf::token(self::TOKEN),
        ], $user, 'My pictures', self::PATH, $this->flash->pull($request->cookies));
    }

    /**
     * @param array<string, string> $params
     */
    public function upload(array $params, Request $request): Response
    {
        $user = $this->writer($request, self::PATH);

        if ($user instanceof Response) {
            return $user;
        }

        $back = Response::redirect(AdminUrl::to(self::PATH), 303);

        if (!$this->validToken($request, self::TOKEN)) {
            $this->flash->add('error', self::STALE_FORM);

            return $back;
        }

        $crop = CoverImageStore::parseCrop($request->input('crop_x'), $request->input('crop_y'), $request->input('crop_w'), $request->input('crop_h'));

        try {
            $this->media->add($user, $request->upload('picture'), $crop, (string) $request->input('label'), $request->ip());
            $this->flash->add('success', 'The picture was added.');
        } catch (AuthorMediaException $exception) {
            $this->flash->add('error', $exception->getMessage());
        }

        return $back;
    }

    /**
     * Saves one picture's name and default description.
     *
     * @param array<string, string> $params
     */
    public function rename(array $params, Request $request): Response
    {
        $user = $this->writer($request, self::PATH);

        if ($user instanceof Response) {
            return $user;
        }

        $back = Response::redirect(AdminUrl::to(self::PATH), 303);

        if (!$this->validToken($request, self::TOKEN)) {
            $this->flash->add('error', self::STALE_FORM);

            return $back;
        }

        try {
            $this->media->rename($user, $this->idFrom($params), (string) $request->input('label'), (string) $request->input('default_alt'), $request->ip());
            $this->flash->add('success', 'The picture was saved.');
        } catch (AuthorMediaException $exception) {
            $this->flash->add('error', $exception->getMessage());
        }

        return $back;
    }

    /**
     * @param array<string, string> $params
     */
    public function import(array $params, Request $request): Response
    {
        $user = $this->writer($request, self::PATH);

        if ($user instanceof Response) {
            return $user;
        }

        $back = Response::redirect(AdminUrl::to(self::PATH), 303);

        if (!$this->validToken($request, self::TOKEN)) {
            $this->flash->add('error', self::STALE_FORM);

            return $back;
        }

        $added = $this->media->importCovers($user, $request->ip());
        $this->flash->add('success', $added === 0 ? 'There was no cover to add.' : ($added === 1 ? '1 cover was added to your pictures.' : $added . ' covers were added to your pictures.'));

        return $back;
    }

    /**
     * @param array<string, string> $params
     */
    public function showDelete(array $params, Request $request): Response
    {
        $user = $this->writer($request, self::PATH);

        return $user instanceof Response ? $user : $this->confirmPage($request, $user, [$this->idFrom($params)], false);
    }

    /**
     * @param array<string, string> $params
     */
    public function delete(array $params, Request $request): Response
    {
        $user = $this->writer($request, self::PATH);

        return $user instanceof Response ? $user : $this->deleteChosen($request, $user, false);
    }

    /**
     * @param array<string, string> $params
     */
    public function staff(array $params, Request $request): Response
    {
        $user = $this->personWith(Capability::ManageSite, $request, 'media');

        if ($user instanceof Response) {
            return $user;
        }

        $owner = preg_match('/^[1-9][0-9]{0,9}\z/', (string) $request->queryValue('owner')) === 1 ? (int) $request->queryValue('owner') : 0;
        $total = $this->media->countAll($owner);
        $pages = max(1, (int) ceil($total / AuthorMediaService::PAGE_SIZE));
        $page = min($pages, max(1, (int) ($request->queryValue('page') ?? 1)));

        return $this->view->render('author-media', [
            'rows' => $this->media->listAll($user, $owner, AuthorMediaService::PAGE_SIZE, ($page - 1) * AuthorMediaService::PAGE_SIZE),
            'files' => $this->media->files(),
            'owners' => $this->media->owners(),
            'owner' => $owner,
            'count' => $this->media->countAll(),
            'bytes' => $this->media->totalBytes(),
            'found' => $total,
            'page' => $page,
            'pages' => $pages,
            'allowance' => $this->settings->current()['allowance_mb'],
            'urls' => [
                'news' => AdminUrl::to('media'),
                'list' => AdminUrl::to(self::STAFF_PATH),
                'delete' => AdminUrl::to(self::STAFF_PATH . '/delete'),
                'allowance' => AdminUrl::to(self::STAFF_PATH . '/allowance'),
            ],
            'csrfToken' => Csrf::token(self::TOKEN),
        ], $user, 'Authors’ pictures', 'media', $this->flash->pull($request->cookies));
    }

    /**
     * @param array<string, string> $params
     */
    public function staffDelete(array $params, Request $request): Response
    {
        $user = $this->personWith(Capability::ManageSite, $request, 'media');

        return $user instanceof Response ? $user : $this->deleteChosen($request, $user, true);
    }

    /**
     * @param array<string, string> $params
     */
    public function allowance(array $params, Request $request): Response
    {
        $user = $this->personWith(Capability::ManageSite, $request, 'media');

        if ($user instanceof Response) {
            return $user;
        }

        $back = Response::redirect(AdminUrl::to(self::STAFF_PATH), 303);

        if (!$this->validToken($request, self::TOKEN)) {
            $this->flash->add('error', self::STALE_FORM);

            return $back;
        }

        $result = $this->settings->validate((string) $request->input('allowance_mb'));

        if ($result['errors'] !== []) {
            $this->flash->add('error', $result['errors']['allowance_mb']);

            return $back;
        }

        $this->settings->save($result['values'], $user, $request->ip());
        $this->flash->add('success', 'The allowance was saved.');

        return $back;
    }

    private function deleteChosen(Request $request, User $user, bool $staff): Response
    {
        $path = $staff ? self::STAFF_PATH : self::PATH;
        $back = Response::redirect(AdminUrl::to($path), 303);

        if (!$this->validToken($request, self::TOKEN)) {
            $this->flash->add('error', self::STALE_FORM);

            return $back;
        }

        $ids = BulkResult::tooMany($request->inputList('ids')) ? [] : BulkResult::ids($request->inputList('ids'));

        if ($ids === []) {
            $this->flash->add('error', 'Tick at least one picture first, and not too many at once.');

            return $back;
        }

        if (!$request->checked('confirmed')) {
            return $this->confirmPage($request, $user, $ids, $staff);
        }

        $result = $this->media->delete($user, $ids, $request->checked('remove_from_stories'), $request->ip());
        $parts = [$result['deleted'] === 1 ? '1 picture was deleted.' : $result['deleted'] . ' pictures were deleted.'];

        if ($result['cleared'] > 0) {
            $parts[] = $result['cleared'] === 1 ? '1 story lost its cover.' : $result['cleared'] . ' stories lost their cover.';
        }

        if ($result['refused'] > 0) {
            $parts[] = $result['refused'] === 1 ? '1 picture is still used by a story and was kept.' : $result['refused'] . ' pictures are still used by stories and were kept.';
        }

        $this->flash->add($result['refused'] === 0 ? 'success' : 'warning', implode(' ', $parts));

        return $back;
    }

    /**
     * @param list<int> $ids
     */
    private function confirmPage(Request $request, User $user, array $ids, bool $staff): Response
    {
        $path = $staff ? self::STAFF_PATH : self::PATH;
        $items = [];
        $used = 0;

        foreach (array_slice($ids, 0, BulkResult::LIMIT) as $id) {
            // The author screen offers only the person's own pictures, even to an administrator on their own page.
            $image = $this->media->usableBy($user, $id);

            if ($image === null || (!$staff && $image->ownerId !== $user->id)) {
                continue;
            }

            $stories = $this->media->storiesUsing($image->id);
            $used += $stories === [] ? 0 : 1;
            $items[] = ['image' => $image, 'thumb' => $this->media->files()->url($image->fileName, true), 'stories' => $stories];
        }

        if ($items === []) {
            $this->flash->add('error', 'Those pictures are not available.');

            return Response::redirect(AdminUrl::to($path), 303);
        }

        return $this->view->render('my-pictures-delete', [
            'items' => $items,
            'used' => $used,
            'csrfToken' => Csrf::token(self::TOKEN),
            'action' => AdminUrl::to($path . '/delete'),
            'backUrl' => AdminUrl::to($path),
            'storiesUrl' => AdminUrl::to('stories'),
        ], $user, 'Delete pictures', $staff ? 'media' : self::PATH, $this->flash->pull($request->cookies));
    }
}
