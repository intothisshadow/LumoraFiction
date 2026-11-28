<?php

/**
 * Builds the data a theme receives for news: the home block, the archive and a single post.
 *
 * @package LumoraFiction
 * @subpackage Services
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later
 * @link https://coding.unloved-heart.net/scripts/lumorafiction
 * @source https://github.com/intothisshadow/LumoraFiction
 * @since 0.1.0
 */

declare(strict_types=1);

namespace LumoraFiction\Services;

use LumoraFiction\Core\Http\PublicUrl;
use LumoraFiction\Core\Theme\SafeHtml;
use LumoraFiction\Models\NewsImage;
use LumoraFiction\Models\NewsPost;

/**
 * The one place that decides which fields of a news post a theme may see, so a preview and the public pages hand a
 * theme the same shape. Only the author's display name is included: no account id, no login name, no email.
 */
final class NewsPresenter
{
    /** Longest excerpt shown on a card, in characters. */
    private const EXCERPT_MAX = 240;

    public function __construct(
        private readonly ContentRenderer $renderer,
        private readonly UserService $users,
        private readonly ?NewsImageService $images = null,
    ) {
    }

    /**
     * A card for a list. The excerpt is plain text, so a theme prints it with lf_e() like any other value.
     *
     * @param array<string, int|string>|array{} $image the picture's data from imageData(), or an empty array
     * @param string $comments ready-to-print text such as "3 comments", or empty to leave it out
     * @return array{title: string, url: string, date: string, datetime: string, author: string, excerpt: string, pinned: string, image: array<string, int|string>|array{}, comments: string}
     */
    public function card(NewsPost $post, string $author, string $url, array $image = [], string $comments = ''): array
    {
        return [
            'title' => $post->title,
            'url' => $url,
            'date' => $this->date($post),
            'datetime' => \LumoraFiction\Core\Time\LocalTime::format(($post->publishedAt ?? $post->createdAt), 'Y-m-d'),
            'author' => $author,
            'excerpt' => $this->excerpt($post),
            'pinned' => $post->pinned ? 'Pinned' : '',
            'image' => $image,
            'comments' => $comments,
        ];
    }

    /**
     * @param list<NewsPost> $posts
     * @param callable(NewsPost): string $urlFor
     * @param array<int, string> $comments post id => comment count text, from CommentPresenter::newsCounts()
     * @return list<array{title: string, url: string, date: string, datetime: string, author: string, excerpt: string, pinned: string}>
     */
    public function cards(array $posts, callable $urlFor, array $comments = []): array
    {
        $names = $this->users->displayNames(array_map(static fn (NewsPost $post): int => $post->authorId, $posts));
        $pictures = $this->images?->findMany(array_values(array_filter(array_map(static fn (NewsPost $post): ?int => $post->imageId, $posts), static fn (?int $id): bool => $id !== null))) ?? [];

        return array_map(fn (NewsPost $post): array => $this->card($post, $names[$post->authorId] ?? '', $urlFor($post), $this->imageData($post, $pictures[$post->imageId ?? 0] ?? null), $comments[$post->id] ?? ''), $posts);
    }

    /**
     * The home page block: the cards and the address of the full list, or an empty array when there is nothing to show.
     *
     * @param list<NewsPost> $posts
     * @return array{posts: list<array<string, string>>, url: string}|array{}
     */
    public function block(array $posts): array
    {
        if ($posts === []) {
            return [];
        }

        return ['posts' => $this->cards($posts, static fn (NewsPost $post): string => PublicUrl::newsPost($post->slug)), 'url' => PublicUrl::news()];
    }

    /**
     * @return array{title: string, url: string, date: string, datetime: string, author: string, pinned: string, body: SafeHtml, list_url: string, image: array<string, int|string>|array{}}
     */
    public function single(NewsPost $post, string $url): array
    {
        $names = $this->users->displayNames([$post->authorId]);

        return [
            'title' => $post->title,
            'url' => $url,
            'date' => $this->date($post),
            'datetime' => \LumoraFiction\Core\Time\LocalTime::format(($post->publishedAt ?? $post->createdAt), 'Y-m-d'),
            'author' => $names[$post->authorId] ?? '',
            'pinned' => $post->pinned ? 'Pinned' : '',
            'body' => new SafeHtml($this->renderer->render($post->content, $post->format)),
            'list_url' => PublicUrl::news(),
            'image' => $this->imageData($post, $post->imageId === null ? null : $this->images?->find($post->imageId)),
        ];
    }

    /**
     * The picture of a post as a theme prints it, or an empty array when the post has none or its file record is gone,
     * so a template only has to ask whether there is an address.
     *
     * @return array<string, int|string>|array{}
     */
    public function imageData(NewsPost $post, ?NewsImage $image): array
    {
        return $image === null || $this->images === null ? [] : $this->images->present($image, $post->imageAlt, $post->imageDecorative);
    }

    private function date(NewsPost $post): string
    {
        return \LumoraFiction\Core\Time\LocalTime::format(($post->publishedAt ?? $post->createdAt), 'j F Y');
    }

    private function excerpt(NewsPost $post): string
    {
        $text = html_entity_decode(strip_tags(str_replace(['</p>', '<br>', '<br/>', '<br />', '</li>'], ' ', $this->renderer->render($post->content, $post->format))), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return mb_strlen($text, 'UTF-8') > self::EXCERPT_MAX ? rtrim(mb_substr($text, 0, self::EXCERPT_MAX, 'UTF-8')) . '…' : $text;
    }
}
