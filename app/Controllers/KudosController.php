<?php

/**
 * Leaving kudos on a story and taking it back.
 *
 * @package LumoraFiction
 * @subpackage Controllers
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later
 * @link https://coding.unloved-heart.net/scripts/lumorafiction
 * @source https://github.com/intothisshadow/LumoraFiction
 * @since 1.6.0
 */

declare(strict_types=1);

namespace LumoraFiction\Controllers;

use LumoraFiction\Core\Http\PublicUrl;
use LumoraFiction\Core\Http\Request;
use LumoraFiction\Core\Http\Response;
use LumoraFiction\Core\Security\Csrf;
use LumoraFiction\Core\Theme\ThemeRenderer;
use LumoraFiction\Models\KudosOutcome;
use LumoraFiction\Services\AuthService;
use LumoraFiction\Services\ChapterService;
use LumoraFiction\Services\KudosPresenter;
use LumoraFiction\Services\KudosService;
use LumoraFiction\Services\StoryService;

/**
 * Open to guests, so nothing here may depend on a session. The story must be one a visitor can read, and every rule
 * (the switches, the story's state, an author's own story, repeats, the rate limit) is decided by KudosService, so a
 * hand-made request meets the same rules as the button. The answer is a redirect carrying one word, which the story
 * page turns into a notice and serves uncached so the count is fresh; the return address is rebuilt from the database.
 */
final class KudosController
{
    public function __construct(
        private readonly ThemeRenderer $themes,
        private readonly AuthService $auth,
        private readonly StoryService $stories,
        private readonly ChapterService $chapters,
        private readonly KudosService $kudos,
    ) {
    }

    /**
     * @param array<string, string> $params
     */
    public function give(array $params, Request $request): Response
    {
        return $this->handle($params, $request, false);
    }

    /**
     * @param array<string, string> $params
     */
    public function withdraw(array $params, Request $request): Response
    {
        return $this->handle($params, $request, true);
    }

    /**
     * @param array<string, string> $params
     */
    private function handle(array $params, Request $request, bool $withdraw): Response
    {
        $story = $this->stories->findPublicBySlug($params['slug'] ?? '');

        if ($story === null) {
            return $this->themes->notFound()->withHeader('Cache-Control', 'private, no-store');
        }

        $user = $this->auth->user($request->cookies);
        $token = $request->input('csrf_token');
        $valid = $user === null ? $this->kudos->guestTokenIsValid($story->id, $token) : Csrf::verify(KudosPresenter::ACTION, $token, $request->cookies);

        if (!$valid) {
            $outcome = KudosOutcome::Expired;
        } elseif ($withdraw) {
            $outcome = $user === null ? KudosOutcome::NotGiven : $this->kudos->withdraw($story, $user);
        } else {
            $agent = $request->server['HTTP_USER_AGENT'] ?? '';
            $outcome = $this->kudos->give($story, $user, $request->ip(), is_string($agent) ? $agent : '');
        }

        return Response::redirect($this->returnAddress($story->id, $story->slug, $request->input('from')) . '?kudos=' . $outcome->value . '#kudos', 303)
            ->withHeader('Cache-Control', 'private, no-store');
    }

    /** "story", or the number of a chapter that is published; anything else goes to the story. */
    private function returnAddress(int $storyId, string $slug, ?string $from): string
    {
        if ($from !== null && preg_match('/^[1-9][0-9]{0,8}\z/', $from) === 1 && $this->chapters->findPublic($storyId, (int) $from) !== null) {
            return PublicUrl::chapter($slug, (int) $from);
        }

        return PublicUrl::story($slug);
    }
}
