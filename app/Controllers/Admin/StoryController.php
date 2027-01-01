<?php

/**
 * The writer's story screens: lists, the story form with its classification, publishing, bulk actions, deletion and preview.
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
use LumoraFiction\Core\Admin\BulkResult;
use LumoraFiction\Core\Configuration;
use LumoraFiction\Core\Http\FlashMessages;
use LumoraFiction\Core\Http\Request;
use LumoraFiction\Core\Http\Response;
use LumoraFiction\Core\Media\CoverImageStore;
use LumoraFiction\Core\Security\Csrf;
use LumoraFiction\Core\Theme\ThemeRenderer;
use LumoraFiction\Models\Capability;
use LumoraFiction\Models\Chapter;
use LumoraFiction\Models\DownloadChoice;
use LumoraFiction\Models\PublicationState;
use LumoraFiction\Models\Story;
use LumoraFiction\Models\Term;
use LumoraFiction\Models\TermType;
use LumoraFiction\Models\User;
use LumoraFiction\Models\WorkStatus;
use LumoraFiction\Services\AuthorMediaService;
use LumoraFiction\Services\AuthService;
use LumoraFiction\Services\ChapterService;
use LumoraFiction\Services\CommentService;
use LumoraFiction\Services\DownloadAccess;
use LumoraFiction\Services\DownloadSettings;
use LumoraFiction\Services\ExportService;
use LumoraFiction\Services\GroupingException;
use LumoraFiction\Services\GroupingSettings;
use LumoraFiction\Services\ImportSettings;
use LumoraFiction\Services\SeriesService;
use LumoraFiction\Services\KudosService;
use LumoraFiction\Services\StoryBulkService;
use LumoraFiction\Services\StoryPermissionException;
use LumoraFiction\Services\StoryPresenter;
use LumoraFiction\Services\StoryService;
use LumoraFiction\Services\StoryValidationException;
use LumoraFiction\Services\TaxonomyService;
use LumoraFiction\Services\UserService;

/**
 * Every action asks the story service, which decides ownership on the server. A story that is missing and
 * a story that belongs to someone else both come back as "not available", so an address cannot be used to
 * find out which drafts exist. A form that fails is shown again with what was typed.
 */
final class StoryController extends WriterController
{
    private const PATH = 'stories';

    private const PER_PAGE = 25;

    /** More names than this in one field is refused before any is looked up. */
    private const NAMES_PER_FIELD = 100;

    private const LANGUAGES = [
        'en' => 'English', 'fi' => 'Finnish', 'sv' => 'Swedish', 'de' => 'German', 'fr' => 'French', 'es' => 'Spanish',
        'it' => 'Italian', 'pt' => 'Portuguese', 'nl' => 'Dutch', 'pl' => 'Polish', 'ru' => 'Russian', 'ja' => 'Japanese',
        'zh' => 'Chinese', 'ko' => 'Korean',
    ];

    public function __construct(
        AuthService $auth,
        AdminView $view,
        FlashMessages $flash,
        private readonly StoryService $stories,
        private readonly ChapterService $chapters,
        private readonly TaxonomyService $taxonomy,
        private readonly UserService $users,
        private readonly ThemeRenderer $themes,
        private readonly StoryPresenter $presenter,
        private readonly ?DownloadAccess $downloads = null,
        private readonly ?Configuration $config = null,
        private readonly ?CommentService $comments = null,
        private readonly ?SeriesService $series = null,
        private readonly ?StoryBulkService $bulkService = null,
        private readonly ?KudosService $kudos = null,
        private readonly ?AuthorMediaService $media = null,
    ) {
        parent::__construct($auth, $view, $flash);
    }

    /**
     * @param array<string, string> $params
     */
    public function index(array $params, Request $request): Response
    {
        return $this->listScreen($request, 'mine');
    }

    /**
     * @param array<string, string> $params
     */
    public function all(array $params, Request $request): Response
    {
        return $this->listScreen($request, 'all');
    }

    /**
     * @param array<string, string> $params
     */
    public function showCreate(array $params, Request $request): Response
    {
        $user = $this->writer($request, self::PATH);

        return $user instanceof Response ? $user : $this->formPage($request, $user, null, $this->defaultValues(), $this->termState(null, null), [], 200);
    }

    /**
     * @param array<string, string> $params
     */
    public function create(array $params, Request $request): Response
    {
        $user = $this->writer($request, self::PATH, self::PATH . '/new', $this->keptFields());

        if ($user instanceof Response) {
            return $user;
        }

        $values = $this->postedValues($request);
        $state = $this->termState($request, null);

        if (!$this->validToken($request, self::TOKEN_ACTION)) {
            return $this->formPage($request, $user, null, $values, $state, ['form' => self::STALE_FORM], 400);
        }

        try {
            $story = $this->stories->create($user, $values, $request->ip());
        } catch (StoryValidationException $exception) {
            return $this->formPage($request, $user, null, $values, $state, $exception->errors, 422);
        } catch (StoryPermissionException $exception) {
            return $this->missing($exception->getMessage());
        }

        try {
            $this->stories->classify($user, $story->id, $this->selection($state), $request->ip());
        } catch (StoryValidationException $exception) {
            // The story exists now, so the form continues as an edit of it rather than creating a second one.
            $this->flash->add('warning', 'The story was saved, but its classification was not. Please fix the problems below.');

            return $this->formPage($request, $user, $story, $values, $state, $exception->errors, 422);
        }

        try {
            $this->stories->applyCover($user, $story->id, $request->upload('cover'), $values['cover_alt'], $request->checked('cover_remove'), $request->ip(), $this->postedCrop($request), $this->postedChoice($request));
        } catch (StoryValidationException $exception) {
            $this->flash->add('warning', 'The story was saved, but its cover was not. Please fix the problems below.');

            return $this->formPage($request, $user, $story, $values, $state, $exception->errors, 422);
        }

        $this->flash->add('success', 'The story was saved as a draft. You can add its chapters now.');

        return Response::redirect(AdminUrl::to(self::PATH . '/' . $story->id), 303);
    }

    /**
     * @param array<string, string> $params
     */
    public function showEdit(array $params, Request $request): Response
    {
        $user = $this->writer($request, self::PATH);

        if ($user instanceof Response) {
            return $user;
        }

        $story = $this->storyFrom($user, $params);

        if ($story === null) {
            return $this->missing('That story is not available.');
        }

        return $this->formPage($request, $user, $story, $this->valuesOf($story), $this->termState(null, $story), [], 200);
    }

    /**
     * @param array<string, string> $params
     */
    public function update(array $params, Request $request): Response
    {
        $id = $this->idFrom($params);
        $user = $this->writer($request, self::PATH, self::PATH . '/' . $id, $this->keptFields());

        if ($user instanceof Response) {
            return $user;
        }

        $story = $this->storyFrom($user, $params);

        if ($story === null) {
            return $this->missing('That story is not available.');
        }

        $values = $this->postedValues($request);
        $state = $this->termState($request, $story);

        if (!$this->validToken($request, self::TOKEN_ACTION)) {
            return $this->formPage($request, $user, $story, $values, $state, ['form' => self::STALE_FORM], 400);
        }

        try {
            $selection = $this->selection($state);

            // A form without the rating field at all (an older page left open, or a site with no ratings yet) leaves the
            // rating as it was; only a field sent empty ("Not chosen") clears it.
            if ($request->input('term_rating') === null) {
                unset($selection['rating']);
            }

            $this->stories->update($user, $story->id, $values, $request->ip());
            $this->stories->classify($user, $story->id, $selection, $request->ip());
            $this->stories->applyCover($user, $story->id, $request->upload('cover'), $values['cover_alt'], $request->checked('cover_remove'), $request->ip(), $this->postedCrop($request), $this->postedChoice($request));

            // A form that does not carry the field (an older page left open) leaves the choice as it was.
            $choice = DownloadChoice::tryFrom((string) $request->input('download_choice'));

            if ($choice !== null) {
                $this->downloads?->setChoice($user, $story->id, $choice, $request->ip());
            }

            // The marker says the form carried the box, so a form without it (an older page left open) leaves the switch alone.
            if ($request->input('kudos_sent') !== null) {
                $this->kudos?->setAllowed($user, $story->id, $request->checked('allow_kudos'), $request->ip());
            }
        } catch (StoryValidationException $exception) {
            return $this->formPage($request, $user, $story, $values, $state, $exception->errors, 422);
        } catch (StoryPermissionException $exception) {
            return $this->missing($exception->getMessage());
        }

        $seriesProblem = $this->assignSeries($user, $story, $request);

        $this->flash->add('success', 'The story was saved.');

        if ($seriesProblem !== '') {
            $this->flash->add('error', 'The story was saved, but its series was not changed: ' . $seriesProblem);
        }

        return Response::redirect(AdminUrl::to(self::PATH . '/' . $story->id), 303);
    }

    /**
     * Applies the series choice of the story form. A form that does not carry the field (an older page left open, or one
     * made while series were off) leaves the story where it is.
     *
     * @return string the reason it could not be done, or an empty string
     */
    private function assignSeries(User $user, Story $story, Request $request): string
    {
        if ($this->series === null || $this->config === null || !GroupingSettings::seriesEnabled($this->config) || $request->input('series_id') === null) {
            return '';
        }

        $seriesId = (int) $request->input('series_id');
        $position = preg_match('/^[1-9][0-9]{0,3}\z/', trim((string) $request->input('series_position'))) === 1 ? (int) trim((string) $request->input('series_position')) : null;

        try {
            $this->series->assign($user, $story->id, $seriesId > 0 ? $seriesId : null, $position, $request->ip());
        } catch (GroupingException $exception) {
            return $exception->getMessage();
        }

        return '';
    }

    /**
     * What the story form shows for series: the person's own series to choose from, and where this story stands now.
     *
     * @return array{options: list<array{id: int, title: string}>, current: int, position: string, manageUrl: string}|null
     */
    private function seriesChoice(?Story $story): ?array
    {
        if ($story === null || $this->series === null || $this->config === null || !GroupingSettings::seriesEnabled($this->config)) {
            return null;
        }

        $current = $this->series->forStory($story->id);
        $position = $current === null ? null : $this->series->positionOf($story->id);

        return [
            'options' => array_map(static fn ($series): array => ['id' => $series->id, 'title' => $series->title], $this->series->ownedBy($story->ownerId)),
            'current' => $current === null ? 0 : $current->id,
            'position' => $position === null ? '' : (string) $position,
            'manageUrl' => AdminUrl::to('series'),
        ];
    }

    /**
     * @param array<string, string> $params
     */
    public function publish(array $params, Request $request): Response
    {
        return $this->changeVisibility($params, $request, true);
    }

    /**
     * @param array<string, string> $params
     */
    public function unpublish(array $params, Request $request): Response
    {
        return $this->changeVisibility($params, $request, false);
    }

    /**
     * @param array<string, string> $params
     */
    public function showDelete(array $params, Request $request): Response
    {
        $user = $this->writer($request, self::PATH);

        if ($user instanceof Response) {
            return $user;
        }

        $story = $this->storyFrom($user, $params);

        return $story === null ? $this->missing('That story is not available.') : $this->deletePage($request, $user, $story, [], 200);
    }

    /**
     * @param array<string, string> $params
     */
    public function delete(array $params, Request $request): Response
    {
        $user = $this->writer($request, self::PATH);

        if ($user instanceof Response) {
            return $user;
        }

        $story = $this->storyFrom($user, $params);

        if ($story === null) {
            return $this->missing('That story is not available.');
        }

        if (!$this->validToken($request, self::TOKEN_ACTION)) {
            return $this->deletePage($request, $user, $story, ['form' => self::STALE_FORM], 400);
        }

        try {
            $this->stories->delete($user, $story->id, $request->ip());
        } catch (StoryPermissionException $exception) {
            return $this->missing($exception->getMessage());
        }

        $this->flash->add('success', '"' . $story->title . '" and its chapters were deleted.');

        return Response::redirect(AdminUrl::to(self::PATH), 303);
    }

    /**
     * Moves the story to the trash. Nothing is lost, so there is nothing to confirm.
     *
     * @param array<string, string> $params
     */
    public function trash(array $params, Request $request): Response
    {
        $user = $this->writer($request, self::PATH);

        if ($user instanceof Response) {
            return $user;
        }

        $story = $this->storyFrom($user, $params);

        if ($story === null) {
            return $this->missing('That story is not available.');
        }

        if (!$this->validToken($request, self::TOKEN_ACTION)) {
            return $this->formPage($request, $user, $story, $this->valuesOf($story), $this->termState(null, $story), ['form' => self::STALE_FORM], 400);
        }

        try {
            $this->stories->trash($user, $story->id, $request->ip());
        } catch (StoryPermissionException $exception) {
            return $this->missing($exception->getMessage());
        }

        $this->flash->add('success', '"' . $story->title . '" was moved to the trash. You can restore it from the Trash page.');

        return Response::redirect(AdminUrl::to(self::PATH), 303);
    }

    /**
     * Makes a copy of the story, with its chapters as drafts, and opens it.
     *
     * @param array<string, string> $params
     */
    public function duplicate(array $params, Request $request): Response
    {
        $user = $this->writer($request, self::PATH);

        if ($user instanceof Response) {
            return $user;
        }

        $story = $this->storyFrom($user, $params);

        if ($story === null) {
            return $this->missing('That story is not available.');
        }

        if (!$this->validToken($request, self::TOKEN_ACTION)) {
            return $this->formPage($request, $user, $story, $this->valuesOf($story), $this->termState(null, $story), ['form' => self::STALE_FORM], 400);
        }

        try {
            $copy = $this->stories->duplicate($user, $story->id, $request->ip());
        } catch (StoryPermissionException $exception) {
            return $this->missing($exception->getMessage());
        }

        $this->flash->add('success', 'This is a copy of "' . $story->title . '". Its chapters are drafts, and it has no cover picture.');

        return Response::redirect(AdminUrl::to(self::PATH . '/' . $copy->id), 303);
    }

    /**
     * Deleting asks for confirmation on a page of its own, so the first post only shows that page.
     *
     * @param array<string, string> $params
     */
    public function bulk(array $params, Request $request): Response
    {
        $user = $this->writer($request, self::PATH);

        if ($user instanceof Response) {
            return $user;
        }

        $action = $request->input('bulk_action') ?? '';
        $ids = $this->postedIds($request);
        $kept = $this->keptForBulk($request, $user);
        $back = BulkBar::listUrl(AdminUrl::to($kept['scope'] === 'all' ? self::PATH . '/all' : self::PATH), array_diff_key($kept, ['scope' => true]));
        $named = $this->bulkService !== null && in_array($action, StoryBulkService::ACTIONS, true);

        if (!$this->validToken($request, self::TOKEN_ACTION)) {
            $this->flash->add('error', self::STALE_FORM);

            return Response::redirect($back, 303);
        }

        if (!$named && !in_array($action, ['publish', 'unpublish', 'trash', 'delete'], true)) {
            $this->flash->add('error', 'Choose what to do with the selected stories.');

            return Response::redirect($back, 303);
        }

        if (BulkResult::tooMany($request->inputList('ids'))) {
            $this->flash->add('error', 'Too many stories were selected at once.');

            return Response::redirect($back, 303);
        }

        if ($ids === []) {
            $this->flash->add('error', 'Tick at least one story first.');

            return Response::redirect($back, 303);
        }

        if ($named) {
            return $this->bulkDetails($request, $user, $action, $ids, $kept, $back);
        }

        if ($action === 'delete' && !$request->checked('confirmed')) {
            return $this->bulkDeletePage($request, $user, $ids, $kept);
        }

        try {
            $result = $this->stories->bulk($user, $action, $ids, $request->ip());
        } catch (StoryValidationException $exception) {
            $this->flash->add('error', implode(' ', $exception->errors));

            return Response::redirect($back, 303);
        }

        $this->flash->add(
            $result['done'] > 0 ? 'success' : 'warning',
            $result['done'] . ($result['done'] === 1 ? ' story was ' : ' stories were ') . ['publish' => 'published or sent for approval', 'unpublish' => 'unpublished', 'trash' => 'moved to the trash', 'delete' => 'deleted'][$action] . '.'
            . ($result['skipped'] > 0 ? ' ' . $result['skipped'] . ' could not be changed (it may not be yours, or it still lacks required classification).' : ''),
        );

        // Asking about chapters for every story would make a bulk action unusable, so it says afterwards which stories are
        // published but still hidden from readers.
        if ($action === 'publish') {
            $hidden = $this->hiddenAfterPublish($ids);

            if ($hidden !== []) {
                $shown = array_slice($hidden, 0, 5);
                $this->flash->add('warning', count($hidden) . (count($hidden) === 1 ? ' of them has' : ' of them have') . ' no published chapter and stays hidden from readers: ' . implode(', ', $shown) . (count($hidden) > count($shown) ? ' and ' . (count($hidden) - count($shown)) . ' more' : '') . '. They are marked "Published, but hidden" in the list.');
            }
        }

        return Response::redirect($back, 303);
    }

    /**
     * The bulk actions beyond publish and delete that this site offers, with the words for the menu. A kind of
     * classification is named as the administrator named it.
     *
     * @return array<string, string> action => menu text
     */
    private function bulkMore(): array
    {
        if ($this->bulkService === null) {
            return [];
        }

        $labels = $this->taxonomy->labels();
        $menu = [
            'rating' => 'Set the rating…',
            'status' => 'Set where it stands…',
            'series' => 'Add to a series…',
            'collection' => 'Add to a collection…',
            'downloads' => 'Downloads…',
            'tag_add' => 'Add a ' . $labels->lower(TermType::Tag) . '…',
            'tag_remove' => 'Remove a ' . $labels->lower(TermType::Tag) . '…',
            'fandom_add' => 'Add a ' . $labels->lower(TermType::Fandom) . '…',
            'fandom_remove' => 'Remove a ' . $labels->lower(TermType::Fandom) . '…',
            'character_add' => 'Add a ' . $labels->lower(TermType::Character) . '…',
            'character_remove' => 'Remove a ' . $labels->lower(TermType::Character) . '…',
        ];

        return array_filter($menu, fn (string $text, string $action): bool => $this->bulkService->offers($action), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * The sort, filters and page the person was on, and which list it was, so a bulk action comes back to the same view.
     *
     * @return array<string, string>
     */
    private function keptForBulk(Request $request, User $user): array
    {
        $kept = BulkBar::kept($request, StoryService::writerSort($request->input('sort'), $request->input('dir')), [
            'q' => mb_substr($request->input('q') ?? '', 0, 100),
            'state' => PublicationState::tryFrom($request->input('state') ?? '')->value ?? '',
            'rating' => $request->input('rating') === 'none' ? 'none' : '',
        ]);

        // Only a person who may edit every story has the list of every story to come back to.
        return $kept + ['scope' => $request->input('scope') === 'all' && $user->can(Capability::EditAnyStory) ? 'all' : 'mine'];
    }

    /**
     * Rating, where the story stands, series, collection, downloads and tags by name: each needs a choice, which is asked for
     * on a page that names the stories, and then applied story by story.
     *
     * @param list<int> $ids
     * @param array<string, string> $kept
     */
    private function bulkDetails(Request $request, User $user, string $action, array $ids, array $kept, string $back): Response
    {
        if ($this->bulkService === null || !$this->bulkService->offers($action)) {
            $this->flash->add('error', 'That is not available on this site.');

            return Response::redirect($back, 303);
        }

        if (!$request->checked('confirmed')) {
            return $this->bulkDetailsPage($request, $user, $action, $ids, $kept, $back, [], 200);
        }

        try {
            $result = $this->bulkService->apply($user, $action, $ids, [
                'rating' => (int) ($request->input('rating_choice') ?? 0),
                'status' => $request->input('status_choice') ?? '',
                'series' => (int) ($request->input('series_choice') ?? 0),
                'collection' => (int) ($request->input('collection_choice') ?? 0),
                'choice' => $request->input('downloads_choice') ?? '',
                'name' => $request->input('name') ?? '',
            ], $request->ip());
        } catch (StoryValidationException $exception) {
            return $this->bulkDetailsPage($request, $user, $action, $ids, $kept, $back, $exception->errors, 422);
        }

        $what = match ($action) {
            'rating' => 'given the rating',
            'status' => 'updated with where they stand',
            'series' => 'added to the series',
            'collection' => 'added to the collection or offered to its curator',
            'downloads' => 'updated with the download choice',
            default => str_ends_with($action, '_add') ? 'given the ' . strtok($action, '_') : 'taken off the ' . strtok($action, '_'),
        };

        $this->flash->add($result->flashType(), $result->summary($what, 'story', 'stories'));

        return Response::redirect($back, 303);
    }

    /**
     * @param list<int> $ids
     * @param array<string, string> $kept
     * @param array<string, string> $errors
     */
    private function bulkDetailsPage(Request $request, User $user, string $action, array $ids, array $kept, string $back, array $errors, int $status): Response
    {
        // Only stories the person may change are listed, so the page never confirms that anyone else's exist.
        $items = [];

        foreach ($ids as $id) {
            try {
                $story = $this->stories->manageable($user, $id);
                $items[] = ['id' => $story->id, 'label' => $story->title];
            } catch (StoryPermissionException) {
                continue;
            }
        }

        $kind = explode('_', $action)[0];
        $type = TermType::tryFrom($kind);
        $nameLabel = $type === null || !str_contains($action, '_') ? '' : ucfirst($this->taxonomy->labels()->lower($type)) . (str_ends_with($action, '_add') ? ' to add' : ' to remove');

        return $this->view->render('stories-bulk', [
            'action' => $action,
            'items' => $items,
            'choices' => $this->bulkService?->choices($user) ?? [],
            'nameLabel' => $nameLabel,
            'values' => ['name' => $request->input('name') ?? ''],
            'errors' => $errors,
            'errorSummary' => $this->errorSummary($errors),
            'fields' => ['bulk_action' => $action] + $kept,
            'csrfToken' => Csrf::token(self::TOKEN_ACTION),
            'formUrl' => AdminUrl::to(self::PATH . '/bulk'),
            'backUrl' => $back,
        ], $user, 'Change several stories', self::PATH, $this->flash->pull($request->cookies), $status);
    }

    /**
     * @param array<string, string> $params
     */
    public function preview(array $params, Request $request): Response
    {
        $user = $this->writer($request, self::PATH);

        if ($user instanceof Response) {
            return $user;
        }

        $story = $this->storyFrom($user, $params);

        if ($story === null) {
            return $this->missing('That story is not available.');
        }

        $data = $this->presenter->story(
            $story,
            $this->users->displayNames([$story->ownerId])[$story->ownerId] ?? '',
            $this->taxonomy->termsForStory($story->id),
            $this->chapters->listForWriter($user, $story->id),
            AdminUrl::to(self::PATH . '/' . $story->id . '/preview'),
            static fn (Chapter $chapter): string => AdminUrl::to('chapters/' . $chapter->id . '/preview'),
            true,
            null,
            '',
            static fn (Chapter $chapter): string => AdminUrl::to('chapters/' . $chapter->id),
        );

        // A preview is the page readers will get, so it goes through the active theme; it is private and never indexed.
        return $this->themes->render('story', $data, 200, [
            'title' => $story->title,
            'noindex' => true,
            'preview' => ['label' => strtolower($story->state->label()), 'edit_url' => AdminUrl::to(self::PATH . '/' . $story->id)],
        ])->withHeader('Cache-Control', 'private, no-store');
    }

    private function listScreen(Request $request, string $scope): Response
    {
        $path = $scope === 'all' ? self::PATH . '/all' : self::PATH;
        $user = $scope === 'all' ? $this->guard($request, Capability::EditAnyStory, $path) : $this->writer($request, $path);

        if ($user instanceof Response) {
            return $user;
        }

        $filters = [
            'scope' => $scope,
            'state' => PublicationState::tryFrom($request->queryValue('state') ?? '')->value ?? '',
            'search' => $request->queryValue('q') ?? '',
            'rating' => $request->queryValue('rating') === 'none' ? 'none' : '',
        ];

        $sort = StoryService::writerSort($request->queryValue('sort'), $request->queryValue('dir'));
        $total = $this->stories->countForWriter($user, $filters);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($pages, max(1, (int) ($request->queryValue('page') ?? 1)));
        $stories = $this->stories->listForWriter($user, $filters, self::PER_PAGE, ($page - 1) * self::PER_PAGE, $sort);
        $ids = array_map(static fn (Story $story): int => $story->id, $stories);

        return $this->view->render('stories-list', [
            'stories' => $stories,
            'owners' => $scope === 'all' ? $this->users->displayNames(array_map(static fn (Story $story): int => $story->ownerId, $stories)) : [],
            'chapterCounts' => $this->chapters->countsForStories($ids),
            'kudosCounts' => $this->kudos?->countsFor($ids) ?? [],
            'unrated' => $this->taxonomy->withoutRating(array_map(static fn (Story $story): int => $story->id, array_values(array_filter($stories, static fn (Story $story): bool => in_array($story->state, [PublicationState::Published, PublicationState::Pending], true))))),
            'sort' => $sort,
            'filters' => $filters,
            'scope' => $scope,
            'states' => PublicationState::cases(),
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'listUrl' => AdminUrl::to($path),
            'newUrl' => AdminUrl::to(self::PATH . '/new'),
            'importUrl' => $this->config !== null && ImportSettings::mayImport($this->config, $user) ? AdminUrl::to('import') : '',
            'storyUrl' => AdminUrl::to(self::PATH),
            'bulkUrl' => AdminUrl::to(self::PATH . '/bulk'),
            'bulkMore' => $this->bulkMore(),
            'csrfToken' => Csrf::token(self::TOKEN_ACTION),
        ], $user, $scope === 'all' ? 'All stories' : 'My stories', $path, $this->flash->pull($request->cookies));
    }

    /**
     * @param array<string, string> $params
     */
    private function changeVisibility(array $params, Request $request, bool $publish): Response
    {
        $user = $this->writer($request, self::PATH);

        if ($user instanceof Response) {
            return $user;
        }

        $story = $this->storyFrom($user, $params);

        if ($story === null) {
            return $this->missing('That story is not available.');
        }

        if (!$this->validToken($request, self::TOKEN_ACTION)) {
            return $this->formPage($request, $user, $story, $this->valuesOf($story), $this->termState(null, $story), ['form' => self::STALE_FORM], 400);
        }

        // Readers see a story only once it has a published chapter, so before publishing the writer is asked about the
        // chapters still in draft. Nothing is ever published for them without their say-so.
        if ($publish && $request->input('chosen') !== '1') {
            try {
                $chapters = $this->chapters->listForWriter($user, $story->id);
            } catch (StoryPermissionException $exception) {
                return $this->missing($exception->getMessage());
            }

            $drafts = array_values(array_filter($chapters, static fn (Chapter $chapter): bool => $chapter->state !== PublicationState::Published));

            if ($chapters === [] || $drafts !== []) {
                return $this->publishStep($request, $user, $story, $chapters, $drafts);
            }
        }

        try {
            $result = $publish ? $this->stories->publish($user, $story->id, $request->ip()) : $this->stories->unpublish($user, $story->id, $request->ip());
        } catch (StoryValidationException $exception) {
            return $this->formPage($request, $user, $story, $this->valuesOf($story), $this->termState(null, $story), $exception->errors, 422);
        } catch (StoryPermissionException $exception) {
            return $this->missing($exception->getMessage());
        }

        $published = $publish && $request->input('choice') === 'with' ? $this->publishChosenChapters($user, $story, $request) : 0;
        $withChapters = $published > 0 ? ' ' . ($published === 1 ? 'Its ticked chapter is published too.' : 'Its ' . $published . ' ticked chapters are published too.') : '';

        $this->flash->add('success', match ($result->state) {
            PublicationState::Published => 'The story is published.' . $withChapters,
            PublicationState::Pending => 'The story was sent for approval. It stays hidden from readers until it is approved.' . $withChapters,
            PublicationState::Unpublished => 'The story is no longer visible to readers.',
            PublicationState::Draft => 'The story is a draft again.',
        });

        // A story with no published chapter is public in name only, so the writer is told, not left to find out later.
        if ($publish && $result->state === PublicationState::Published && ($this->chapters->countsForStories([$story->id])[$story->id]['published'] ?? 0) === 0) {
            $this->flash->add('warning', 'No chapter of this story is published yet, so readers cannot see it. Publish a chapter to make it visible.');
        }

        return Response::redirect(AdminUrl::to(self::PATH . '/' . $story->id), 303);
    }

    /**
     * The titles of those stories that are now published but have no published chapter.
     *
     * @param list<int> $ids
     * @return list<string>
     */
    private function hiddenAfterPublish(array $ids): array
    {
        $counts = $this->chapters->countsForStories($ids);
        $titles = [];

        foreach ($ids as $id) {
            $story = $this->stories->find($id);

            if ($story !== null && $story->state === PublicationState::Published && ($counts[$id]['published'] ?? 0) === 0) {
                $titles[] = $story->title;
            }
        }

        return $titles;
    }

    /**
     * The short step shown before a story is published while it has chapters in draft, or none at all. The first chapter is
     * ticked when nothing is public yet, since a story with no published chapter would stay hidden.
     *
     * @param list<Chapter> $chapters every chapter of the story
     * @param list<Chapter> $drafts the ones not published
     */
    private function publishStep(Request $request, User $user, Story $story, array $chapters, array $drafts): Response
    {
        $nothingPublic = count($chapters) === count($drafts);
        $rows = [];

        foreach ($drafts as $index => $chapter) {
            $rows[] = ['id' => $chapter->id, 'number' => $chapter->number, 'title' => $chapter->title, 'checked' => $nothingPublic && $index === 0];
        }

        return $this->view->render('story-publish-step', [
            'story' => $story,
            'chapters' => $rows,
            'noChapters' => $chapters === [],
            'trusted' => $this->stories->publishesDirectly($user, $story),
            'csrfToken' => Csrf::token(self::TOKEN_ACTION),
            'action' => AdminUrl::to(self::PATH . '/' . $story->id . '/publish'),
            'backUrl' => AdminUrl::to(self::PATH . '/' . $story->id),
            'addChapterUrl' => AdminUrl::to(self::PATH . '/' . $story->id . '/chapters/new'),
        ], $user, 'Publish the story', self::PATH, $this->flash->pull($request->cookies));
    }

    /**
     * Publishes the chapters the writer ticked, one at a time through the chapter service, so each is checked for who may
     * change it and recorded on its own. A chapter that is not this story's, or cannot be changed, is skipped.
     *
     * @return int how many were published
     */
    private function publishChosenChapters(User $user, Story $story, Request $request): int
    {
        $count = 0;

        foreach (array_slice(array_values(array_unique(BulkResult::ids($request->inputList('chapters')))), 0, BulkResult::LIMIT) as $id) {
            $chapter = $this->chapters->find($id);

            if ($chapter === null || $chapter->storyId !== $story->id || $chapter->isTrashed() || $chapter->state === PublicationState::Published) {
                continue;
            }

            try {
                $this->chapters->publish($user, $id, $request->ip());
                $count++;
            } catch (StoryPermissionException) {
                continue;
            }
        }

        return $count;
    }

    /**
     * @param array<string, string> $params
     */
    private function storyFrom(User $user, array $params): ?Story
    {
        $id = $this->idFrom($params);

        if ($id === 0) {
            return null;
        }

        try {
            return $this->stories->manageable($user, $id);
        } catch (StoryPermissionException) {
            return null;
        }
    }

    /**
     * @param array{title: string, summary: string, notes: string, end_notes: string, disclaimer: string, language: string, work_status: string, cover_alt: string} $values
     * @param array<string, array{ids: list<int>, text: string}> $state
     * @param array<string, string> $errors
     */
    private function formPage(Request $request, User $user, ?Story $story, array $values, array $state, array $errors, int $status): Response
    {
        $required = array_map(static fn (TermType $type): string => $type->value, $this->taxonomy->requiredTypes());
        $fields = [];

        foreach ($this->taxonomy->enabledTypes() as $type) {
            $single = $type->isSingleChoice();
            $names = !$single && $this->taxonomy->writersMayPropose($type);
            $options = $names ? [] : $this->taxonomy->list($type, ['visible' => true], 200);

            // A value that was hidden after this story chose it stays on the list, so saving the form does not drop it.
            if (!$names) {
                $listed = array_map(static fn (Term $term): int => $term->id, $options);

                foreach ($state[$type->value]['ids'] ?? [] as $chosen) {
                    $kept = in_array($chosen, $listed, true) ? null : $this->taxonomy->find($chosen);

                    if ($kept !== null && $kept->type === $type) {
                        $options[] = $kept;
                    }
                }
            }

            $fields[] = [
                'type' => $type,
                'style' => $single ? 'single' : ($names ? 'names' : 'choices'),
                'options' => $options,
                'ids' => $state[$type->value]['ids'] ?? [],
                'text' => $state[$type->value]['text'] ?? '',
                // Another kind with nothing to choose from is never enforced (see TaxonomyService::missingRequired()), so it is not marked either.
                'required' => in_array($type->value, $required, true) && ($names || $options !== [] || $type === TermType::Rating),
            ];
        }

        $languages = self::LANGUAGES;

        if (!isset($languages[$values['language']])) {
            $languages[$values['language']] = strtoupper($values['language']);
        }

        $trusted = $story !== null && $this->stories->publishesDirectly($user, $story);
        $base = $story === null ? AdminUrl::to(self::PATH) : AdminUrl::to(self::PATH . '/' . $story->id);

        return $this->view->render('story-form', [
            'labels' => $this->taxonomy->labels(),
            'seriesChoice' => $this->seriesChoice($story),
            'exportUrl' => $story !== null && ExportService::available() ? AdminUrl::to('export/story') : '',
            'exportToken' => Csrf::token('admin_export'),
            'story' => $story,
            'values' => $values,
            'fields' => $fields,
            'languages' => $languages,
            'workStatuses' => $this->stories->offeredStatuses($story),
            'errors' => $errors,
            'errorSummary' => $this->errorSummary($errors),
            'csrfToken' => Csrf::token(self::TOKEN_ACTION),
            'action' => $story === null ? AdminUrl::to(self::PATH . '/new') : $base,
            'listUrl' => AdminUrl::to(self::PATH),
            'trusted' => $trusted,
            // A story from before the rating became mandatory: still shown to readers, but asks for one on the next save.
            'unrated' => $story !== null && in_array($story->state, [PublicationState::Published, PublicationState::Pending], true) && $this->taxonomy->withoutRating([$story->id]) !== [],
            'urls' => $story === null ? [] : [
                'chapters' => $base . '/chapters',
                'addChapter' => $base . '/chapters/new',
                'preview' => $base . '/preview',
                'delete' => $base . '/delete',
                'trash' => $base . '/trash',
                'duplicate' => $base . '/duplicate',
                'publish' => $base . '/publish',
                'unpublish' => $base . '/unpublish',
            ],
            'commentControl' => $story === null ? null : $this->comments?->control($user, $story->id, 0, $story->ownerId),
            'commentAction' => AdminUrl::to('comments/closure'),
            'commentToken' => Csrf::token('admin_comments'),
            'chapterCount' => $story === null ? 0 : ($this->chapters->countsForStories([$story->id])[$story->id]['total'] ?? 0),
            'publishedChapters' => $story === null ? 0 : ($this->chapters->countsForStories([$story->id])[$story->id]['published'] ?? 0),
            'panels' => $story === null ? [] : $this->pluginPanels($story, $user),
            'downloadChoices' => $story === null ? [] : $this->downloadChoices($story),
            'authorAllowsDownloads' => $story !== null && $this->downloads !== null && $this->downloads->authorAllows($story->ownerId),
            'downloadsSiteOn' => $this->config !== null && DownloadSettings::enabled($this->config),
            'kudosPanel' => $story === null || $this->kudos === null ? null : ['allowed' => $this->kudos->storyAllows($story->id), 'count' => $this->kudos->count($story->id), 'site' => $this->config === null || KudosService::siteEnabled($this->config)],
            'authorProfileUrl' => $story !== null && $story->ownerId === $user->id ? AdminUrl::to('profile') : '',
            'cover' => $story === null ? StoryPresenter::NO_COVER : $this->presenter->cover($story),
            'coverAvailable' => CoverImageStore::isAvailable(),
            ...$this->picturePanel($user, $request),
            'coverLimit' => (string) round(CoverImageStore::limitBytes() / 1048576, 1),
            'limits' => [
                'title' => StoryService::TITLE_MAX,
                'summary' => StoryService::SUMMARY_MAX,
                'notes' => StoryService::NOTES_MAX,
                'end_notes' => StoryService::END_NOTES_MAX,
                'disclaimer' => StoryService::DISCLAIMER_MAX,
                'cover_alt' => StoryService::COVER_ALT_MAX,
            ],
        ], $user, $story === null ? 'New story' : 'Edit story', $story === null ? self::PATH . '/new' : self::PATH, $this->flash->pull($request->cookies), $status);
    }

    /**
     * @return list<array{value: string, label: string, selected: bool}>
     */
    private function downloadChoices(Story $story): array
    {
        if ($this->downloads === null) {
            return [];
        }

        $current = $this->downloads->choiceFor($story->id);

        return array_map(
            static fn (DownloadChoice $choice): array => ['value' => $choice->value, 'label' => $choice->label(), 'selected' => $choice === $current],
            DownloadChoice::cases(),
        );
    }

    /**
     * @return list<array{title: string, html: string}>
     */
    private function pluginPanels(Story $story, User $user): array
    {
        $panels = [];

        // The person is already known to manage this story, so a plugin only has to decide what to show.
        foreach ((array) apply_filters('admin_story_panels', [], $story, $user) as $panel) {
            if (is_array($panel) && is_string($panel['title'] ?? null) && is_string($panel['html'] ?? null)) {
                $panels[] = ['title' => $panel['title'], 'html' => $panel['html']];
            }
        }

        return $panels;
    }

    /**
     * @param array<string, string> $errors
     */
    private function deletePage(Request $request, User $user, Story $story, array $errors, int $status): Response
    {
        return $this->view->render('story-delete', [
            'story' => $story,
            'chapterCount' => $this->chapters->countsForStories([$story->id])[$story->id]['total'] ?? 0,
            'errors' => $errors,
            'errorSummary' => $this->errorSummary($errors),
            'csrfToken' => Csrf::token(self::TOKEN_ACTION),
            'action' => AdminUrl::to(self::PATH . '/' . $story->id . '/delete'),
            'backUrl' => AdminUrl::to(self::PATH . '/' . $story->id),
        ], $user, 'Delete ' . $story->title, self::PATH, $this->flash->pull($request->cookies), $status);
    }

    /**
     * @param list<int> $ids
     * @param array<string, string> $kept
     */
    private function bulkDeletePage(Request $request, User $user, array $ids, array $kept = []): Response
    {
        // Only stories the caller may change are listed, so the page never confirms that anyone else's exist.
        $stories = [];

        foreach ($ids as $id) {
            try {
                $stories[] = $this->stories->manageable($user, $id);
            } catch (StoryPermissionException) {
                continue;
            }
        }

        return $this->view->render('stories-bulk-delete', [
            'stories' => $stories,
            'csrfToken' => Csrf::token(self::TOKEN_ACTION),
            'action' => AdminUrl::to(self::PATH . '/bulk'),
            'kept' => $kept,
            'backUrl' => BulkBar::listUrl(AdminUrl::to(($kept['scope'] ?? '') === 'all' ? self::PATH . '/all' : self::PATH), array_diff_key($kept, ['scope' => true])),
        ], $user, 'Delete stories', self::PATH, $this->flash->pull($request->cookies));
    }

    /**
     * @return list<int>
     */
    private function postedIds(Request $request): array
    {
        $ids = [];

        foreach ($request->inputList('ids') as $value) {
            if (preg_match('/^[1-9][0-9]{0,9}\z/', $value) === 1) {
                $ids[] = (int) $value;
            }
        }

        return array_slice(array_values(array_unique($ids)), 0, 100);
    }

    /**
     * @return array{title: string, summary: string, notes: string, end_notes: string, disclaimer: string, language: string, work_status: string, cover_alt: string}
     */
    private function defaultValues(): array
    {
        return ['title' => '', 'summary' => '', 'notes' => '', 'end_notes' => '', 'disclaimer' => '', 'language' => 'en', 'work_status' => WorkStatus::Ongoing->value, 'cover_alt' => ''];
    }

    /**
     * @return array{title: string, summary: string, notes: string, end_notes: string, disclaimer: string, language: string, work_status: string, cover_alt: string}
     */
    private function valuesOf(Story $story): array
    {
        return [
            'title' => $story->title,
            'summary' => $story->summary,
            'notes' => $story->notes,
            'end_notes' => $story->endNotes,
            'disclaimer' => $story->disclaimer,
            'language' => $story->language,
            'work_status' => $story->workStatus->value,
            'cover_alt' => $story->coverAlt,
        ];
    }

    /**
     * A field the form did not send is read as empty, never as "keep the old value": the form always sends
     * every field, so a missing one means the request was not made by this form.
     *
     * @return array{title: string, summary: string, notes: string, end_notes: string, disclaimer: string, language: string, work_status: string, cover_alt: string}
     */
    private function postedValues(Request $request): array
    {
        $values = $this->defaultValues();

        foreach (array_keys($values) as $field) {
            $values[$field] = $request->input($field) ?? $values[$field];
        }

        return $values;
    }

    /**
     * What each classification field shows: the ticked or chosen term ids, and the typed names. Taken from the
     * posted form when there is one, otherwise from what the story already carries.
     *
     * @return array<string, array{ids: list<int>, text: string}>
     */
    private function termState(?Request $request, ?Story $story): array
    {
        $current = $story === null ? [] : $this->taxonomy->termsForStory($story->id);
        $state = [];

        foreach ($this->taxonomy->enabledTypes() as $type) {
            $kind = $type->value;

            if ($request === null || !$request->isPost()) {
                $terms = $current[$kind] ?? [];
                $state[$kind] = [
                    'ids' => array_map(static fn (Term $term): int => $term->id, $terms),
                    'text' => implode(', ', array_map(static fn (Term $term): string => $term->name, $terms)),
                ];

                continue;
            }

            $raw = $type->isSingleChoice() ? array_filter([$request->input('term_' . $kind)], static fn (?string $value): bool => $value !== null && $value !== '') : $request->inputList('terms_' . $kind);
            $ids = [];

            foreach ($raw as $value) {
                if (preg_match('/^[1-9][0-9]{0,9}\z/', $value) === 1) {
                    $ids[] = (int) $value;
                }
            }

            $state[$kind] = ['ids' => array_values(array_unique($ids)), 'text' => $request->input('names_' . $kind) ?? ''];
        }

        return $state;
    }

    /**
     * @param array<string, array{ids: list<int>, text: string}> $state
     * @return array<string, list<int|string>>
     */
    private function selection(array $state): array
    {
        $selection = [];

        foreach ($this->taxonomy->enabledTypes() as $type) {
            $entry = $state[$type->value] ?? ['ids' => [], 'text' => ''];

            if ($type->isSingleChoice() || !$this->taxonomy->writersMayPropose($type)) {
                $selection[$type->value] = $entry['ids'];

                continue;
            }

            $names = [];

            foreach (preg_split('/[,\n]+/', $entry['text']) ?: [] as $name) {
                $name = trim($name);

                if ($name !== '') {
                    $names[] = $name;
                }
            }

            $selection[$type->value] = array_slice(array_values(array_unique($names)), 0, self::NAMES_PER_FIELD);
        }

        return $selection;
    }

    /**
     * The area of a new cover the writer chose to keep, or null for the whole picture.
     *
     * @return array{x: float, y: float, w: float, h: float}|null
     */
    private function postedCrop(Request $request): ?array
    {
        return CoverImageStore::parseCrop($request->input('crop_x'), $request->input('crop_y'), $request->input('crop_w'), $request->input('crop_h'));
    }

    /** The library picture ticked in the form, or 0; the service decides whether this person may use it. */
    private function postedChoice(Request $request): int
    {
        $choice = (string) $request->input('cover_choice');

        return preg_match('/^[1-9][0-9]{0,9}\z/', $choice) === 1 ? (int) $choice : 0;
    }

    /**
     * @return array{picker: array<string, mixed>|null, pictureThumbs: array<int, string>, picturesUrl: string}
     */
    private function picturePanel(User $user, Request $request): array
    {
        $picker = $this->media?->pickerFor($user, (int) ($request->queryValue('pictures') ?? 1));
        $thumbs = [];

        foreach ($picker['images'] ?? [] as $entry) {
            $thumbs[$entry['image']->id] = $this->media->files()->url($entry['image']->fileName, true);
        }

        return ['picker' => $picker, 'pictureThumbs' => $thumbs, 'picturesUrl' => AdminUrl::to('my-pictures')];
    }

    /**
     * @return list<string> the form fields whose text is handed back if the session has ended
     */
    private function keptFields(): array
    {
        $fields = ['title', 'summary', 'notes', 'end_notes', 'disclaimer', 'language', 'work_status', 'cover_alt'];

        foreach (TermType::cases() as $type) {
            array_push($fields, 'term_' . $type->value, 'terms_' . $type->value, 'names_' . $type->value);
        }

        return $fields;
    }
}
