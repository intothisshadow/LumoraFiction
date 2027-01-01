<?php

/**
 * The public archive: the home page, stories, chapters, authors and term listings.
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

namespace LumoraFiction\Controllers;

use Closure;
use LumoraFiction\Core\Admin\AdminUrl;
use LumoraFiction\Core\Configuration;
use LumoraFiction\Core\Http\FlashMessages;
use LumoraFiction\Core\Http\PublicUrl;
use LumoraFiction\Core\Http\Request;
use LumoraFiction\Core\Http\Response;
use LumoraFiction\Core\Theme\FeedLinks;
use LumoraFiction\Core\Theme\ReadingPositionScript;
use LumoraFiction\Core\Theme\SafeHtml;
use LumoraFiction\Core\Theme\SearchHead;
use LumoraFiction\Core\Theme\ThemeRenderer;
use LumoraFiction\Models\Chapter;
use LumoraFiction\Models\Story;
use LumoraFiction\Models\Term;
use LumoraFiction\Models\TermType;
use LumoraFiction\Models\User;
use LumoraFiction\Models\WorkStatus;
use LumoraFiction\Services\AuthorProfileService;
use LumoraFiction\Services\AuthService;
use LumoraFiction\Services\BookmarkPresenter;
use LumoraFiction\Services\ChapterService;
use LumoraFiction\Services\CollectionService;
use LumoraFiction\Services\CommentPresenter;
use LumoraFiction\Services\FeedService;
use LumoraFiction\Services\GroupingSettings;
use LumoraFiction\Services\SeriesService;
use LumoraFiction\Services\ContentRenderer;
use LumoraFiction\Services\DownloadPresenter;
use LumoraFiction\Services\FollowPresenter;
use LumoraFiction\Services\KudosPresenter;
use LumoraFiction\Services\FrontPageSettings;
use LumoraFiction\Services\NewsPresenter;
use LumoraFiction\Services\NewsService;
use LumoraFiction\Services\NewsSettings;
use LumoraFiction\Services\PublicArchive;
use LumoraFiction\Services\ReaderPreferences;
use LumoraFiction\Services\ReadingProgressService;
use LumoraFiction\Services\SearchPresenter;
use LumoraFiction\Services\SearchQueryParser;
use LumoraFiction\Services\StoryFollowService;
use LumoraFiction\Services\StoryPermissionException;
use LumoraFiction\Services\StoryPresenter;
use LumoraFiction\Services\StoryCardFacts;
use LumoraFiction\Services\StoryService;
use LumoraFiction\Services\TaxonomyService;
use LumoraFiction\Services\UserService;
use LumoraFiction\Services\WholeStoryPresenter;
use LumoraFiction\Services\WholeStorySettings;

/**
 * Every page here answers for a visitor, so a story that is not public is treated exactly like one that does not
 * exist: the same page, the same status. Only its owner and the staff who may edit it are sent on to the private
 * preview instead.
 */
final class ArchiveController
{
    /** Pages beyond this are refused outright, so a huge number in an address cannot become a huge database offset. */
    private const MAX_PAGE = 10000;

    /** Terms per page on a Browse index; names are short, so a page holds many more than a page of stories. */
    private const INDEX_PAGE_SIZE = 100;

    /** How many characters or relationships a fandom's page links to. */
    private const RELATED_COUNT = 20;

    /**
     * The plain story lists under Browse: a fixed order and, for one, a fixed work status.
     *
     * @var array<string, array{title: string, description: string, sort: string, status: ?WorkStatus}>
     */
    private const BROWSE_LISTS = [
        'new' => ['title' => 'New stories', 'description' => 'Stories in the order they were first published, newest first.', 'sort' => 'published', 'status' => null],
        'updated' => ['title' => 'Recently updated stories', 'description' => 'Stories in the order their latest chapter was added, newest first.', 'sort' => 'updated', 'status' => null],
        'completed' => ['title' => 'Completed stories', 'description' => 'Stories their authors have marked as finished, most recently updated first.', 'sort' => 'updated', 'status' => WorkStatus::Completed],
    ];

    public function __construct(
        private readonly ThemeRenderer $themes,
        private readonly StoryService $stories,
        private readonly ChapterService $chapters,
        private readonly TaxonomyService $taxonomy,
        private readonly UserService $users,
        private readonly PublicArchive $archive,
        private readonly StoryPresenter $presenter,
        private readonly ContentRenderer $renderer,
        private readonly AuthService $auth,
        private readonly Configuration $config,
        private readonly SearchQueryParser $searchParser,
        private readonly SearchPresenter $searchPresenter,
        private readonly BookmarkPresenter $bookmarkPresenter,
        private readonly ReadingProgressService $progress,
        private readonly FlashMessages $flash,
        private readonly AuthorProfileService $authorProfiles,
        private readonly ReadingPositionScript $positionScript,
        private readonly StoryFollowService $follows,
        private readonly FollowPresenter $followPresenter,
        private readonly ReaderPreferences $readerPreferences,
        private readonly NewsService $news,
        private readonly NewsPresenter $newsPresenter,
        private readonly ?DownloadPresenter $downloadPresenter = null,
        private readonly ?CommentPresenter $comments = null,
        private readonly ?FeedLinks $feedLinks = null,
        private readonly ?SearchHead $searchHead = null,
        private readonly ?SeriesService $series = null,
        private readonly ?CollectionService $collections = null,
        private readonly ?WholeStoryPresenter $wholeStory = null,
        private readonly ?KudosPresenter $kudos = null,
    ) {
    }

    /**
     * @param array<string, string> $params
     */
    public function search(array $params, Request $request): Response
    {
        return $this->guarded(function () use ($request): Response {
            ['query' => $query, 'notice' => $notice] = $this->searchParser->parse($request->query);

            // A refused search, or no search at all, runs nothing: a freshly opened Search page lists no stories, because
            // nothing has been asked for yet.
            $matches = $notice === '' && $query->isNarrowed() ? $this->archive->countSearch($query) : 0;
            $capped = $matches > PublicArchive::SEARCH_LIMIT;
            $total = min($matches, PublicArchive::SEARCH_LIMIT);
            $pages = max(1, (int) ceil($total / PublicArchive::PAGE_SIZE));
            $requested = $request->queryValue('page');
            $page = $requested === null ? 1 : (preg_match('/^[1-9][0-9]{0,8}\z/', $requested) === 1 ? (int) $requested : 0);

            if ($page < 1 || $page > $pages) {
                return $this->themes->notFound();
            }

            $stories = $total === 0 ? [] : $this->archive->search($query, PublicArchive::PAGE_SIZE, ($page - 1) * PublicArchive::PAGE_SIZE);
            $profiles = $this->users->publicProfiles(array_map(static fn (Story $story): int => $story->ownerId, $stories));

            return $this->themes->render('search', [
                'title' => 'Search',
                // Left empty before a search, so a theme prints no count above the list of everything.
                'total' => $query->isNarrowed() ? ($capped ? 'More than ' : '') . number_format($total) : '',
                'stories' => $this->cards($stories, $profiles),
                'forms' => [$this->searchPresenter->form($query)],
                'filters' => $this->searchPresenter->active($query),
                'notices' => $notice === '' ? [] : [['type' => 'warning', 'text' => $notice]],
                'searched' => $query->isNarrowed(),
                'pagination' => [
                    'page' => $page,
                    'pages' => $pages,
                    'url' => $this->searchPresenter->pageUrl($query),
                ],
            ], 200, ['title' => 'Search', 'noindex' => $query->isNarrowed()]);
        });
    }

    /**
     * @param array<string, string> $params
     */
    public function home(array $params, Request $request): Response
    {
        return $this->guarded(function (): Response {
            // A list set to 0 is not queried at all.
            $publishedCount = FrontPageSettings::publishedCount($this->config);
            $updatedCount = FrontPageSettings::updatedCount($this->config);
            $published = $publishedCount === 0 ? [] : $this->archive->recent('published', $publishedCount);
            $updated = $updatedCount === 0 ? [] : $this->archive->recent('updated', $updatedCount);
            $profiles = $this->users->publicProfiles(array_map(static fn (Story $story): int => $story->ownerId, [...$published, ...$updated]));

            // Zero hides the block, and switching news off hides it whatever the count.
            $newsCount = NewsSettings::enabled($this->config) ? NewsSettings::homeCount($this->config) : 0;

            return $this->themes->render('home', [
                'stories' => $this->cards($published, $profiles),
                'updated_stories' => $this->cards($updated, $profiles),
                'news' => $newsCount === 0 ? [] : $this->newsPresenter->block($this->news->listPublic($newsCount)),
            ]);
        });
    }

    /**
     * @param array<string, string> $params
     */
    public function story(array $params, Request $request): Response
    {
        return $this->guarded(function () use ($params, $request): Response {
            $slug = $params['slug'] ?? '';
            $story = $this->stories->findPublicBySlug($slug);

            if ($story === null) {
                return $this->unavailable($slug, null);
            }

            $chapters = $this->chapters->listPublic($story->id);
            $profile = $this->users->publicProfiles([$story->ownerId])[$story->ownerId] ?? ['display_name' => '', 'slug' => ''];
            $authorUrl = $profile['slug'] === '' ? '' : PublicUrl::author($profile['slug']);
            $user = $this->auth->user();

            // A signed-in reader who asked for stories as one page is taken there. It is a temporary redirect, so the
            // browser never remembers it, and "?view=chapters" is the way back that does not change the saved choice.
            if ($user !== null && $request->queryValue('view') !== 'chapters' && $this->opensAsWhole($user, $chapters)) {
                return Response::redirect(PublicUrl::wholeStory($story->slug), 302)->withHeader('Cache-Control', 'private, no-store');
            }

            // The same rule the admin uses, so the link appears for exactly the people the admin would let in.
            $mayEdit = $user !== null && $this->stories->canManage($user, $story);

            $data = $this->presenter->story(
                $story,
                $profile['display_name'],
                $this->visibleTerms($this->taxonomy->termsForStory($story->id)),
                $chapters,
                PublicUrl::story($story->slug),
                static fn (Chapter $chapter): string => PublicUrl::chapter($story->slug, $chapter->number),
                false,
                static fn (Term $term): string => PublicUrl::term($term->type, $term->slug),
                $authorUrl,
                $mayEdit ? static fn (Chapter $chapter): string => AdminUrl::to('chapters/' . $chapter->id) : null,
            );

            $following = $user !== null && $this->follows->isFollowing($user, $story->id);

            // Worked out before the visit is recorded below, so opening the story does not erase the notice unseen.
            $update = $user !== null && $following && $this->readerPreferences->wantsUpdates($user->id) ? $this->updateNotice($user, $story) : null;
            $readsHere = count($chapters) === 1 && $story->workStatus === WorkStatus::Completed;

            // A finished story told in one chapter reads straight away, with its details above the text.
            if ($readsHere) {
                $data['chapter'] = $this->chapterData($story, $profile['display_name'], $authorUrl, $chapters, 0)['chapter'];

                if ($user !== null) {
                    $this->progress->record($user, $story->id, $chapters[0]->id);
                    $data['resume'] = $this->resume($user, $story->id, $chapters[0]->id);
                }
            }

            $data += $this->readerData($user, $story, null, $request->cookies, $following);
            $data['downloads'] = $this->downloadPresenter?->menu($story) ?? [];
            $data['story_comments'] = $this->comments?->storySummary($story->id) ?? [];
            $data += $this->groupings($story);
            $data['whole_link'] = $this->wholeLink($story, $chapters);
            $answered = $this->addKudos($data, $story, $user, $request, 'story');

            // A story told in one chapter reads on this page, so its comments sit here too.
            if ($readsHere) {
                $data['comments'] = $this->comments?->forChapterId($user, $chapters[0]->id, $this->commentPage($request), PublicUrl::story($story->slug)) ?? [];
            }

            if ($update !== null) {
                $data['notices'][] = $update;
            }

            // A place to continue from means nothing on a page that already holds the whole text.
            if ($user !== null && !$readsHere) {
                $left = $this->progress->forStory($user, $story->id);
                $data['continue'] = $left === null ? null : [
                    'title' => $this->chapterLabel($left['number'], $left['title']),
                    'url' => PublicUrl::chapter($story->slug, $left['number']),
                ];
            }

            do_action('story_viewed', $story, null, $user, $request);

            $this->feedLinks?->showing('story', $story->title, ['story', $story->slug]);
            $this->searchHead?->canonical(PublicUrl::story($story->slug));

            $response = $this->themes->render('story', $data, 200, ['title' => $story->title]);

            return $answered ? $response->withHeader('Cache-Control', 'private, no-store') : $response;
        });
    }

    /**
     * Every chapter a visitor may read, in order, on one page. It is built from the same public story and chapter lists
     * as the other pages, so a story or chapter that is not public is as missing here as anywhere else. Reading
     * progress is left alone on purpose: the page has no single place to record, and "Continue reading" keeps pointing
     * at the chapter the reader last opened.
     *
     * @param array<string, string> $params
     */
    public function wholeStory(array $params, Request $request): Response
    {
        return $this->guarded(function () use ($params, $request): Response {
            $slug = $params['slug'] ?? '';

            if ($this->wholeStory === null || !WholeStorySettings::enabled($this->config)) {
                return $this->themes->notFound();
            }

            $story = $this->stories->findPublicBySlug($slug);
            $chapters = $story === null ? [] : $this->chapters->listPublic($story->id);

            if ($story === null || $chapters === []) {
                return $this->unavailable($slug, null);
            }

            // One chapter is already a page of its own, so there is nothing to join.
            if (count($chapters) === 1) {
                return Response::redirect(PublicUrl::story($story->slug), 302);
            }

            $profile = $this->users->publicProfiles([$story->ownerId])[$story->ownerId] ?? ['display_name' => '', 'slug' => ''];
            $authorUrl = $profile['slug'] === '' ? '' : PublicUrl::author($profile['slug']);
            $user = $this->auth->user();
            $whole = $this->wholeStory->present($story, $chapters, WholeStorySettings::wordLimit($this->config));

            $data = $this->presenter->story(
                $story,
                $profile['display_name'],
                $this->visibleTerms($this->taxonomy->termsForStory($story->id)),
                $chapters,
                PublicUrl::story($story->slug),
                static fn (Chapter $chapter): string => PublicUrl::chapter($story->slug, $chapter->number),
                false,
                static fn (Term $term): string => PublicUrl::term($term->type, $term->slug),
                $authorUrl,
            );

            // The closing note belongs after the last chapter of a finished story, and only when that chapter is on this page.
            $data['story']['end_notes'] = !$whole['truncated'] && $story->workStatus === WorkStatus::Completed ? $story->endNotes : '';
            $data['whole'] = $whole + ['back_url' => PublicUrl::storyByChapters($story->slug)];
            $data += $this->readerData($user, $story, null, $request->cookies, $user !== null && $this->follows->isFollowing($user, $story->id));
            $data += $this->groupings($story);
            $data['downloads'] = $this->downloadPresenter?->menu($story) ?? [];

            // One view of the story, however many chapters it prints, so a plugin that counts views counts one.
            do_action('story_viewed', $story, null, $user, $request);

            $this->feedLinks?->showing('story', $story->title, ['story', $story->slug]);
            // Search engines are pointed at the story page, so the same text is not indexed twice.
            $this->searchHead?->canonical(PublicUrl::story($story->slug));

            return $this->themes->render('story', $data, 200, ['title' => $story->title . ' (whole story)', 'variant' => 'full']);
        });
    }

    /**
     * The link to the whole-story page, or an empty list when the story has one chapter or the page is switched off.
     *
     * @param list<Chapter> $chapters
     * @return array{url: string, label: string}|array{}
     */
    private function wholeLink(Story $story, array $chapters): array
    {
        if ($this->wholeStory === null || count($chapters) < 2 || !WholeStorySettings::enabled($this->config)) {
            return [];
        }

        return ['url' => PublicUrl::wholeStory($story->slug), 'label' => 'Read the whole story on one page'];
    }

    /**
     * Whether a signed-in reader's saved wish to read stories as one page applies to this story: it has several
     * chapters, the page is on, and the whole story fits on one page, since a longer story is better read by chapter.
     *
     * @param list<Chapter> $chapters
     */
    private function opensAsWhole(User $user, array $chapters): bool
    {
        if ($this->wholeStory === null || count($chapters) < 2 || !WholeStorySettings::enabled($this->config)) {
            return false;
        }

        if (($this->readerPreferences->forUser($user->id)['view'] ?? 'chapters') !== 'whole') {
            return false;
        }

        return array_sum(array_map(static fn (Chapter $chapter): int => $chapter->wordCount, $chapters)) <= WholeStorySettings::wordLimit($this->config);
    }

    /**
     * @param array<string, string> $params
     */
    public function chapter(array $params, Request $request): Response
    {
        return $this->guarded(function () use ($params, $request): Response {
            $slug = $params['slug'] ?? '';
            $number = $params['number'] ?? '';

            if (preg_match('/^[1-9][0-9]{0,8}\z/', $number) !== 1) {
                return $this->themes->notFound();
            }

            $story = $this->stories->findPublicBySlug($slug);
            $chapter = $story === null ? null : $this->chapters->findPublic($story->id, (int) $number);

            if ($story === null || $chapter === null) {
                return $this->unavailable($slug, (int) $number);
            }

            $chapters = $this->chapters->listPublic($story->id);
            $profile = $this->users->publicProfiles([$story->ownerId])[$story->ownerId] ?? ['display_name' => '', 'slug' => ''];
            $index = 0;

            foreach ($chapters as $position => $candidate) {
                if ($candidate->id === $chapter->id) {
                    $index = $position;
                }
            }

            $data = $this->chapterData($story, $profile['display_name'], $profile['slug'] === '' ? '' : PublicUrl::author($profile['slug']), $chapters, $index);

            $user = $this->auth->user();

            if ($user !== null) {
                $this->progress->record($user, $story->id, $chapter->id);
                $data['resume'] = $this->resume($user, $story->id, $chapter->id);
            }

            $data += $this->readerData($user, $story, $chapter, $request->cookies, $user !== null && $this->follows->isFollowing($user, $story->id));
            $data['whole_link'] = $this->wholeLink($story, $chapters);
            $data += $this->groupings($story);
            $data['comments'] =$this->comments?->forChapterId($user, $chapter->id, $this->commentPage($request), PublicUrl::chapter($story->slug, $chapter->number)) ?? [];
            $answered = $this->addKudos($data, $story, $user, $request, (string) $chapter->number);

            do_action('story_viewed', $story, $chapter, $user, $request);

            // A chapter points at its story's feed, and at its own address as the one to index (comment pages share it).
            $this->feedLinks?->showing('story', $story->title, ['story', $story->slug]);
            $this->searchHead?->canonical(PublicUrl::chapter($story->slug, $chapter->number));

            $response = $this->themes->render('chapter', $data, 200, ['title' => $this->presenter->chapterTitle($chapter) . ' — ' . $story->title]);

            return $answered ? $response->withHeader('Cache-Control', 'private, no-store') : $response;
        });
    }

    /**
     * @param array<string, string> $params
     */
    public function author(array $params, Request $request): Response
    {
        return $this->guarded(function () use ($params, $request): Response {
            $user = $this->users->findBySlug($params['slug'] ?? '');

            // An account that has published nothing is not announced: a reader's page would otherwise prove they exist.
            if ($user === null || $this->archive->countForAuthor($user->id) === 0) {
                return $this->themes->notFound();
            }

            $name = $user->publicProfile()['display_name'];
            $slug = $user->publicProfile()['slug'];
            $about = $this->authorProfiles->publicView($user->id);
            $this->feedLinks?->showing('author', $name, ['author', $slug]);

            return $this->listing(
                $request,
                'author',
                null,
                'Stories by ' . $name,
                '',
                PublicUrl::author($slug),
                $this->archive->countForAuthor($user->id),
                fn (string $sort, int $limit, int $offset): array => $this->archive->forAuthor($user->id, $sort, $limit, $offset),
                null,
                // Both are empty when the author has set nothing, so a theme prints the section only when there is something.
                ['author_about' => new SafeHtml($about['about_html']), 'author_avatar' => $about['avatar_url'], 'author_name' => $name],
            );
        });
    }

    /**
     * A series: its stories in order, only the ones a visitor may open. A series with none of those answers like a missing
     * page, so a title cannot be found by guessing an address.
     *
     * @param array<string, string> $params
     */
    public function series(array $params, Request $request): Response
    {
        return $this->guarded(function () use ($params): Response {
            $series = $this->series !== null && GroupingSettings::seriesEnabled($this->config) ? $this->series->findPublicBySlug($params['slug'] ?? '') : null;

            if ($series === null || $this->series === null) {
                return $this->themes->notFound();
            }

            $stories = $this->series->publicStories($series);
            $totals = $this->series->totals($stories);
            $profiles = $this->users->publicProfiles([$series->ownerId, ...array_map(static fn (Story $story): int => $story->ownerId, $stories)]);
            $author = $profiles[$series->ownerId] ?? ['display_name' => '', 'slug' => ''];
            $address = PublicUrl::series($series->slug);

            $this->feedLinks?->showing('series', $series->title, ['series', $series->slug]);
            $this->searchHead?->canonical($address);

            return $this->themes->render('series', [
                'title' => $series->title,
                'description' => $series->summary,
                'series' => [
                    'author' => $author['display_name'],
                    'author_url' => $author['slug'] === '' ? '' : PublicUrl::author($author['slug']),
                    'status' => $series->workStatus->label(),
                    'stories' => number_format($totals['stories']),
                    'words' => number_format($totals['words']),
                    'chapters' => number_format($totals['chapters']),
                ],
                'total' => number_format($totals['stories']),
                'stories' => $this->cards($stories, $profiles),
                'pagination' => ['page' => 1, 'pages' => 1, 'url' => $address . '?page={page}'],
            ], 200, ['title' => $series->title]);
        });
    }

    /**
     * One collection. A private one is shown only to its curator and to staff who may edit any story; everyone else gets
     * the not-found page. The stories are the approved ones a visitor may open, whoever is looking.
     *
     * @param array<string, string> $params
     */
    public function collection(array $params, Request $request): Response
    {
        return $this->guarded(function () use ($params, $request): Response {
            $collection = $this->collections !== null && GroupingSettings::collectionsEnabled($this->config) ? $this->collections->findVisible($params['slug'] ?? '', $this->auth->user()) : null;

            if ($collection === null || $this->collections === null) {
                return $this->themes->notFound();
            }

            $curator = $this->users->publicProfiles([$collection->ownerId])[$collection->ownerId] ?? ['display_name' => '', 'slug' => ''];
            $address = PublicUrl::collection($collection->slug);

            if ($collection->isPublic) {
                $this->feedLinks?->showing('collection', $collection->title, ['collection', $collection->slug]);
                $this->searchHead?->canonical($address);
            }

            $response = $this->listing(
                $request,
                'collection',
                null,
                $collection->title,
                $collection->description,
                $address,
                $this->collections->publicCount($collection->id),
                fn (string $sort, int $limit, int $offset): array => $this->collections->publicStories($collection, $limit, $offset),
                'added',
                ['collection' => [
                    'curator' => $curator['display_name'],
                    'curator_url' => $curator['slug'] === '' ? '' : PublicUrl::author($curator['slug']),
                    'private' => !$collection->isPublic,
                ]],
            );

            return $collection->isPublic ? $response : $response->withHeader('X-Robots-Tag', 'noindex, nofollow');
        });
    }

    /**
     * Every public collection that has a story a visitor can open.
     *
     * @param array<string, string> $params
     */
    public function collections(array $params, Request $request): Response
    {
        return $this->guarded(function () use ($request): Response {
            if ($this->collections === null || !GroupingSettings::collectionsEnabled($this->config)) {
                return $this->themes->notFound();
            }

            $total = $this->collections->countListPublic();
            $pages = max(1, (int) ceil($total / PublicArchive::PAGE_SIZE));
            $requested = $request->queryValue('page');
            $page = $requested === null ? 1 : (preg_match('/^[1-9][0-9]{0,8}\z/', $requested) === 1 ? (int) $requested : 0);

            if ($page < 1 || $page > $pages || $page > self::MAX_PAGE) {
                return $this->themes->notFound();
            }

            $rows = $this->collections->listPublic(PublicArchive::PAGE_SIZE, ($page - 1) * PublicArchive::PAGE_SIZE);
            $profiles = $this->users->publicProfiles(array_map(static fn ($collection): int => $collection->ownerId, $rows));
            $cards = [];

            foreach ($rows as $collection) {
                $curator = $profiles[$collection->ownerId] ?? ['display_name' => '', 'slug' => ''];
                $description = trim($collection->description);
                $count = $this->collections->publicCount($collection->id);

                $cards[] = [
                    'title' => $collection->title,
                    'url' => PublicUrl::collection($collection->slug),
                    'description' => mb_strlen($description, 'UTF-8') > 240 ? rtrim(mb_substr($description, 0, 240, 'UTF-8')) . '…' : $description,
                    'curator' => $curator['display_name'],
                    'curator_url' => $curator['slug'] === '' ? '' : PublicUrl::author($curator['slug']),
                    'count' => $this->plural($count, 'story', 'stories'),
                ];
            }

            return $this->themes->render('collections', [
                'title' => 'Collections',
                'description' => 'Groups of stories gathered by the people who run them.',
                'total' => number_format($total),
                'collections' => $cards,
                'pagination' => ['page' => $page, 'pages' => $pages, 'url' => PublicUrl::collections() . '?page={page}'],
            ], 200, ['title' => 'Collections']);
        });
    }

    /**
     * The series line and the collection list a story page shows. Both count only what a visitor can open.
     *
     * @return array{series: array<string, mixed>, collections: list<array{title: string, url: string}>}
     */
    private function groupings(Story $story): array
    {
        $series = [];
        $collections = [];

        if ($this->series !== null && GroupingSettings::seriesEnabled($this->config)) {
            $part = $this->series->partOf($story);

            // A series with only this one public story has nothing to say, so no "Part 1 of 1" here or on a card.
            if ($part !== null && $part['total'] > 1) {
                $series = [
                    'title' => $part['series']->title,
                    'url' => PublicUrl::series($part['series']->slug),
                    'position' => $part['position'],
                    'total' => $part['total'],
                    'label' => 'Part ' . $part['position'] . ' of ' . $part['total'],
                    'previous' => $part['previous'] === null ? [] : ['title' => $part['previous']->title, 'url' => PublicUrl::story($part['previous']->slug)],
                    'next' => $part['next'] === null ? [] : ['title' => $part['next']->title, 'url' => PublicUrl::story($part['next']->slug)],
                ];
            }
        }

        if ($this->collections !== null && GroupingSettings::collectionsEnabled($this->config)) {
            foreach ($this->collections->forStory($story->id) as $collection) {
                $collections[] = ['title' => $collection->title, 'url' => PublicUrl::collection($collection->slug)];
            }
        }

        return ['series' => $series, 'collections' => $collections];
    }

    /**
     * The Browse hub (/browse), the indexes of terms (/browse/tags) and the plain story lists (/browse/new).
     *
     * @param array<string, string> $params
     */
    public function browse(array $params, Request $request): Response
    {
        return $this->guarded(function () use ($params, $request): Response {
            $page = $params['page'] ?? '';

            if ($page === '') {
                return $this->browseHub();
            }

            if (isset(self::BROWSE_LISTS[$page])) {
                $list = self::BROWSE_LISTS[$page];

                return $this->listing(
                    $request,
                    'archive',
                    null,
                    $list['title'],
                    $list['description'],
                    PublicUrl::browse($page),
                    $this->archive->countAll($list['status']),
                    fn (string $sort, int $limit, int $offset): array => $this->archive->all($list['sort'], $limit, $offset, $list['status']),
                    $list['sort'],
                );
            }

            $type = PublicUrl::browseKind($page);

            // A kind the archive mode has switched off answers exactly like a term page of that kind would.
            if ($type === null || !$this->taxonomy->isEnabled($type)) {
                return $this->themes->notFound();
            }

            return $this->browseIndex($type, $page, $request);
        });
    }

    private function browseHub(): Response
    {
        $counts = $this->taxonomy->browseCounts();
        $kinds = [];

        foreach (PublicUrl::browseKinds() as $segment => $type) {
            if ($this->taxonomy->isEnabled($type) && ($counts[$type->value] ?? 0) > 0) {
                $labels = $this->taxonomy->labels();
                $kinds[] = ['label' => $labels->plural($type), 'url' => PublicUrl::browse($segment), 'count' => number_format($counts[$type->value]), 'count_label' => number_format($counts[$type->value]) . ' ' . ($counts[$type->value] === 1 ? $labels->lower($type) : $labels->lowerPlural($type))];
            }
        }

        $lists = [];

        foreach (self::BROWSE_LISTS as $segment => $list) {
            $lists[] = ['label' => $list['title'], 'url' => PublicUrl::browse($segment), 'description' => $list['description']];
        }

        return $this->themes->render('browse', ['title' => 'Browse', 'lists' => $lists, 'kinds' => $kinds], 200, ['title' => 'Browse']);
    }

    /**
     * One page of the terms of a kind, A to Z or most used first, optionally limited to one first letter.
     */
    private function browseIndex(TermType $type, string $segment, Request $request): Response
    {
        $letters = $this->taxonomy->browseLetters($type);
        $letter = $request->queryValue('letter') ?? '';
        $chars = [];

        if ($letter !== '') {
            // Only a letter the index really has is accepted, so an invented one is simply not there.
            $match = array_values(array_filter($letters, static fn (array $group): bool => $group['letter'] === $letter));

            if ($match === []) {
                return $this->themes->notFound();
            }

            $chars = $match[0]['chars'];
        }

        $mostUsed = $request->queryValue('sort') === 'used';
        $total = $this->taxonomy->browseTotal($type, $chars);
        $pages = max(1, (int) ceil($total / self::INDEX_PAGE_SIZE));
        $requested = $request->queryValue('page');
        $page = $requested === null ? 1 : (preg_match('/^[1-9][0-9]{0,8}\z/', $requested) === 1 ? (int) $requested : 0);

        if ($page < 1 || $page > $pages || $page > self::MAX_PAGE) {
            return $this->themes->notFound();
        }

        $terms = [];

        foreach ($this->taxonomy->browseTerms($type, $mostUsed, $chars, self::INDEX_PAGE_SIZE, ($page - 1) * self::INDEX_PAGE_SIZE) as $term) {
            $terms[] = [
                'name' => $term->name,
                'url' => PublicUrl::term($type, $term->slug),
                'count' => number_format($term->storyCount),
                'count_label' => $this->plural($term->storyCount, 'story', 'stories'),
            ];
        }

        $sort = $mostUsed ? 'used' : '';
        $letterLinks = [['label' => 'All', 'url' => PublicUrl::browse($segment, ['sort' => $sort]), 'current' => $letter === '']];

        foreach ($letters as $group) {
            $letterLinks[] = ['label' => $group['letter'], 'url' => PublicUrl::browse($segment, ['letter' => $group['letter'], 'sort' => $sort]), 'current' => $group['letter'] === $letter];
        }

        $query = http_build_query(array_filter(['letter' => $letter, 'sort' => $sort], static fn (string $value): bool => $value !== ''), '', '&', PHP_QUERY_RFC3986);

        return $this->themes->render('browse', [
            'title' => $this->taxonomy->labels()->plural($type),
            'description' => 'Every ' . $this->taxonomy->labels()->lower($type) . ' used by at least one story. Each links to the stories that use it.',
            'total' => number_format($total),
            'terms' => $terms,
            'letters' => count($letters) > 1 ? $letterLinks : [],
            'sorts' => $total === 0 ? [] : [
                ['label' => 'A to Z', 'url' => PublicUrl::browse($segment, ['letter' => $letter]), 'current' => !$mostUsed],
                ['label' => 'Most used', 'url' => PublicUrl::browse($segment, ['letter' => $letter, 'sort' => 'used']), 'current' => $mostUsed],
            ],
            'pagination' => [
                'page' => $page,
                'pages' => $pages,
                'url' => PublicUrl::browse($segment) . '?' . ($query === '' ? '' : $query . '&') . 'page={page}',
            ],
        ], 200, ['title' => $this->taxonomy->labels()->plural($type)]);
    }

    private function plural(int $count, string $one, string $many): string
    {
        return number_format($count) . ' ' . ($count === 1 ? $one : $many);
    }

    /**
     * @param array<string, string> $params
     */
    public function term(TermType $type, array $params, Request $request): Response
    {
        return $this->guarded(function () use ($type, $params, $request): Response {
            $term = $this->taxonomy->findBySlug($type, $params['slug'] ?? '');

            // A term whose stories are all hidden answers like a missing one, otherwise a tag proposed on a draft
            // could be found by guessing its address.
            if ($term === null || !$this->taxonomy->isEnabled($type)) {
                return $this->themes->notFound();
            }

            $total = $this->archive->countForTerm($term->id);

            if ($total === 0) {
                return $this->themes->notFound();
            }

            // Only fandoms, genres and tags have feeds; the other kinds say nothing.
            if (in_array($type, FeedService::termKinds(), true)) {
                $this->feedLinks?->showing($type->value, $term->name, [$type->value, $term->slug]);
            }

            return $this->listing(
                $request,
                'archive',
                // Template names use hyphens, so a kind such as relationship_category is archive-relationship-category.
                str_replace('_', '-', $type->value),
                $this->taxonomy->labels()->singular($type) . ': ' . $term->name,
                '',
                PublicUrl::term($type, $term->slug),
                $total,
                fn (string $sort, int $limit, int $offset): array => $this->archive->forTerm($term->id, $sort, $limit, $offset),
                null,
                $type === TermType::Fandom ? ['related' => $this->relatedLinks($term)] : [],
            );
        });
    }

    /**
     * A fandom's most used characters and relationships, as groups of links, so they can be reached from the
     * fandom without an index of their own. A kind the archive mode has switched off is left out.
     *
     * @return list<array{label: string, terms: list<array{name: string, url: string, count_label: string}>}>
     */
    private function relatedLinks(Term $fandom): array
    {
        $groups = [];

        foreach ([TermType::Character, TermType::Relationship] as $type) {
            if (!$this->taxonomy->isEnabled($type)) {
                continue;
            }

            $links = array_map(
                fn (Term $term): array => ['name' => $term->name, 'url' => PublicUrl::term($type, $term->slug), 'count_label' => $this->plural($term->storyCount, 'story', 'stories')],
                $this->taxonomy->relatedTerms($fandom->id, $type, self::RELATED_COUNT),
            );

            if ($links !== []) {
                $groups[] = ['label' => $this->taxonomy->labels()->plural($type), 'terms' => $links];
            }
        }

        return $groups;
    }

    /**
     * Runs a page and applies the rule for reading without an account. When the archive is closed to visitors who
     * are not signed in, they are sent to sign in and no page is built; every page that is built for a signed-in
     * reader is marked private so a shared cache cannot hand it to someone else.
     *
     * @param Closure(): Response $page
     */
    private function guarded(Closure $page): Response
    {
        if ($this->config->setting('reading.require_signin') !== true) {
            $response = $page();

            // A page built for a signed-in reader carries their bookmarks and place, so no shared cache may keep it.
            return $this->auth->check() ? $response->withHeader('Cache-Control', 'private, no-store') : $response;
        }

        if (!$this->auth->check()) {
            return Response::redirect($this->signInUrl(), 302)->withHeader('Cache-Control', 'private, no-store');
        }

        return $page()->withHeader('Cache-Control', 'private, no-store');
    }

    /**
     * Where a visitor who must sign in is sent. This is the one place that names the sign-in page.
     */
    private function signInUrl(): string
    {
        return PublicUrl::account('sign-in');
    }

    /**
     * The page for a story or chapter that is not public. Its owner, or a member of staff who may edit it, is sent to
     * the private preview; everyone else, signed in or not, gets the ordinary not-found page.
     */
    private function unavailable(string $slug, ?int $number): Response
    {
        $user = $this->auth->user();
        $story = $user === null ? null : $this->stories->findBySlug($slug);

        if ($user === null || $story === null || !$this->stories->canManage($user, $story)) {
            return $this->themes->notFound();
        }

        $preview = AdminUrl::to('stories/' . $story->id . '/preview');

        if ($number !== null) {
            try {
                foreach ($this->chapters->listForWriter($user, $story->id) as $chapter) {
                    if ($chapter->number === $number) {
                        $preview = AdminUrl::to('chapters/' . $chapter->id . '/preview');
                    }
                }
            } catch (StoryPermissionException) {
                return $this->themes->notFound();
            }
        }

        return Response::redirect($preview, 302)->withHeader('Cache-Control', 'private, no-store');
    }

    /**
     * What a story or chapter page shows only to a signed-in reader: the bookmark buttons and any message about the
     * last action. A guest gets empty lists, so a theme can draw them unconditionally.
     *
     * @param array<string, mixed> $cookies the request's cookies
     * @return array{bookmarks: list<array<string, mixed>>, follow: list<array<string, mixed>>, notices: list<array{type: string, text: string}>, continue: array{title: string, url: string}|null}
     */
    private function readerData(?User $user, Story $story, ?Chapter $chapter, array $cookies, bool $following): array
    {
        $notices = [];

        // Messages are pulled only for a signed-in reader, so a guest's pending sign-out notice is never taken here.
        foreach ($user === null ? [] : $this->flash->pull($cookies) as $message) {
            $notices[] = ['type' => $message['type'], 'text' => $message['message']];
        }

        return [
            'bookmarks' => $this->bookmarkPresenter->buttons($user, $story->id, $chapter?->number, $chapter?->id, $following ? [] : $this->followPresenter->bookmarkOption()),
            'follow' => $this->followPresenter->storyButton($user, $story->id, $following),
            'notices' => $notices,
            'continue' => null,
        ];
    }

    /**
     * Adds the kudos panel and, right after a click, the answer to it. A page carrying an answer is private to the one
     * visitor who clicked and must not be stored for others, which the caller does when this returns true.
     *
     * @param array<string, mixed> $data
     */
    private function addKudos(array &$data, Story $story, ?User $user, Request $request, string $from): bool
    {
        if ($this->kudos === null) {
            return false;
        }

        $data['kudos'] = $this->kudos->panel($story, $user, $from);
        $word = $request->queryValue('kudos');
        $notice = $this->kudos->notice($word);

        if ($notice === null) {
            return false;
        }

        $data['notices'][] = $notice;

        return true;
    }

    /**
     * The line on a followed story's page saying what changed since the reader last looked, or null when nothing did.
     *
     * @return array{type: string, text: string, url: string, link: string}|null
     */
    private function updateNotice(User $user, Story $story): ?array
    {
        $change = $this->follows->changes($user, [$story->id])[$story->id] ?? null;

        if ($change === null || ($change['new'] === 0 && !$change['revised'])) {
            return null;
        }

        $first = $change['first_new'];

        return [
            'type' => 'info',
            'text' => FollowController::describe($change['new'], $change['revised']) . ' since you last read.',
            'url' => $first === null ? '' : PublicUrl::chapter($story->slug, $first),
            'link' => $first === null ? '' : 'Read the first new chapter',
        ];
    }

    /**
     * Switches the reading-position script on for this chapter and returns what the theme prints for the resume button:
     * one bundled array, empty when no place is saved. Whether the place is far enough down to be worth a button is
     * decided in the browser, which is the only side that knows the window size.
     *
     * @return array{label: string, percent: string}|array{}
     */
    private function resume(User $user, int $storyId, int $chapterId): array
    {
        $position = $this->progress->positionIn($user, $storyId, $chapterId);
        $this->positionScript->track($storyId, $chapterId, $position);

        return $position > 0 ? ['label' => 'Continue where you left off', 'percent' => (string) intdiv($position, 10)] : [];
    }

    /** The page of comments asked for; anything but a whole number above zero is the first page. */
    private function commentPage(Request $request): int
    {
        $value = $request->queryValue('comments_page');

        return $value !== null && preg_match('/^[1-9][0-9]{0,6}\z/', $value) === 1 ? (int) $value : 1;
    }

    private function chapterLabel(int $number, string $title): string
    {
        return $title !== '' ? $title : 'Chapter ' . $number;
    }

    /**
     * The data for a chapter page, or for the text of a one-chapter story.
     *
     * @param list<Chapter> $chapters the chapters a reader can open, in order
     * @return array<string, mixed>
     */
    private function chapterData(Story $story, string $author, string $authorUrl, array $chapters, int $index): array
    {
        $chapter = $chapters[$index];

        return $this->presenter->chapter(
            $story,
            $author,
            $chapter,
            new SafeHtml($this->renderer->render($chapter->content, $chapter->format)),
            $chapters[$index - 1] ?? null,
            $chapters[$index + 1] ?? null,
            PublicUrl::story($story->slug),
            static fn (Chapter $other): string => PublicUrl::chapter($story->slug, $other->number),
            $index + 1,
            count($chapters),
            $authorUrl,
        );
    }

    /**
     * A page of stories with its sort choices and page links.
     *
     * @param Closure(string, int, int): list<Story> $fetch the stories for a sort, a limit and an offset
     * @param string|null $fixedSort a page with its own order offers no sort choices and ignores the address's
     * @param array<string, mixed> $extra more view data, such as a fandom's links to its characters
     */
    private function listing(Request $request, string $view, ?string $variant, string $title, string $description, string $baseUrl, int $total, Closure $fetch, ?string $fixedSort = null, array $extra = []): Response
    {
        $sort = $fixedSort ?? PublicArchive::sortOrDefault($request->queryValue('sort'));
        $pages = max(1, (int) ceil($total / PublicArchive::PAGE_SIZE));
        $requested = $request->queryValue('page');
        $page = $requested === null ? 1 : (preg_match('/^[1-9][0-9]{0,8}\z/', $requested) === 1 ? (int) $requested : 0);

        // A page number that is not a whole number above zero, or past the end, is simply not there.
        if ($page < 1 || $page > $pages || $page > self::MAX_PAGE) {
            return $this->themes->notFound();
        }

        $stories = $fetch($sort, PublicArchive::PAGE_SIZE, ($page - 1) * PublicArchive::PAGE_SIZE);
        $profiles = $this->users->publicProfiles(array_map(static fn (Story $story): int => $story->ownerId, $stories));

        $sorts = [];

        foreach ($fixedSort === null ? PublicArchive::SORTS : [] as $name => $label) {
            $sorts[] = [
                'label' => $label,
                'url' => $name === PublicArchive::DEFAULT_SORT ? $baseUrl : $baseUrl . '?sort=' . $name,
                'current' => $name === $sort,
            ];
        }

        return $this->themes->render($view, [
            'title' => $title,
            'description' => $description,
            'total' => number_format($total),
            'stories' => $this->cards($stories, $profiles),
            'sorts' => $sorts,
            'pagination' => [
                'page' => $page,
                'pages' => $pages,
                'url' => $baseUrl . '?' . ($fixedSort !== null || $sort === PublicArchive::DEFAULT_SORT ? '' : 'sort=' . $sort . '&') . 'page={page}',
            ],
        ] + $extra, 200, ['title' => $title, 'variant' => $variant]);
    }

    /**
     * @param list<Story> $stories
     * @param array<int, array{display_name: string, slug: string}> $profiles
     * @return list<array<string, mixed>> cards as StoryPresenter::card() makes them
     */
    private function cards(array $stories, array $profiles): array
    {
        // The same few queries for the whole page, however many cards it draws.
        $facts = (new StoryCardFacts($this->chapters, $this->taxonomy, $this->series, $this->collections, $this->config))->for(array_map(static fn (Story $story): int => $story->id, $stories));

        return array_map(function (Story $story) use ($profiles, $facts): array {
            $profile = $profiles[$story->ownerId] ?? ['display_name' => '', 'slug' => ''];

            return $this->presenter->card(
                $story,
                $profile['display_name'],
                $profile['slug'] === '' ? '' : PublicUrl::author($profile['slug']),
                PublicUrl::story($story->slug),
                $facts[$story->id]['chapters'] ?? 0,
                $facts[$story->id]['terms'] ?? [],
                $facts[$story->id]['groupings'] ?? [],
            );
        }, $stories);
    }

    /**
     * Drops the kinds of term the archive mode has switched off, so a fandom does not show on an original-fiction site.
     *
     * @param array<string, list<Term>> $terms
     * @return array<string, list<Term>>
     */
    private function visibleTerms(array $terms): array
    {
        $enabled = array_map(static fn (TermType $type): string => $type->value, $this->taxonomy->enabledTypes());

        return array_filter($terms, static fn (string $kind): bool => in_array($kind, $enabled, true), ARRAY_FILTER_USE_KEY);
    }
}
