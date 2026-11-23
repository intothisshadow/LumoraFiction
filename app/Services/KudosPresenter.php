<?php

/**
 * Builds the kudos button, count and notice a theme draws on a story or chapter page.
 *
 * @package LumoraFiction
 * @subpackage Services
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later
 * @link https://coding.unloved-heart.net/scripts/lumorafiction
 * @source https://github.com/intothisshadow/LumoraFiction
 * @since 1.6.0
 */

declare(strict_types=1);

namespace LumoraFiction\Services;

use LumoraFiction\Core\Http\PublicUrl;
use LumoraFiction\Core\Security\Csrf;
use LumoraFiction\Models\KudosOutcome;
use LumoraFiction\Models\Story;
use LumoraFiction\Models\User;

/**
 * Like the other buttons, the form reaches a theme as one bundled array. A guest's page is the same for every guest,
 * so it can sit in a shared cache: it never says whether this visitor has given, never starts a session, and carries a
 * token the server checks without one. A signed-in reader's page is private and shows their own state.
 */
final class KudosPresenter
{
    /** The token action shared by every signed-in kudos form. */
    public const ACTION = 'story_kudos';

    public function __construct(private readonly KudosService $kudos)
    {
    }

    /**
     * An empty array when kudos is off for the site or the story, so the theme prints nothing at all, count included.
     *
     * @param string $from where the form returns to: "story" or a chapter number
     * @return array{count: int, count_label: string, given: bool, own: bool, forms: list<array<string, mixed>>}|array{}
     */
    public function panel(Story $story, ?User $user, string $from = 'story'): array
    {
        if (!$this->kudos->isAvailable($story->id)) {
            return [];
        }

        $count = $this->kudos->count($story->id);
        $own = $user !== null && $user->id === $story->ownerId;
        $given = $user !== null && $this->kudos->hasGiven($user, '', $story->id);
        $token = $user === null ? $this->kudos->guestToken($story->id) : Csrf::token(self::ACTION);

        // A list of at most one form, so a theme loops over it as it does over the follow button.
        $forms = [];

        if ($given) {
            $forms[] = ['kind' => 'withdraw'] + $this->form(PublicUrl::kudosWithdraw($story->slug), $token, $from, 'Take back kudos');
        } elseif (!$own) {
            $forms[] = ['kind' => 'give'] + $this->form(PublicUrl::kudos($story->slug), $token, $from, 'Leave kudos');
        }

        return [
            'count' => $count,
            'count_label' => number_format($count) . ' kudos',
            'given' => $given,
            'own' => $own,
            'forms' => $forms,
        ];
    }

    /**
     * The line shown after a click, from the word in the returned address, or null for anything unknown.
     *
     * @return array{type: string, text: string}|null
     */
    public function notice(?string $word): ?array
    {
        $outcome = $word === null ? null : KudosOutcome::tryFrom($word);

        return $outcome === null ? null : ['type' => $outcome->succeeded() ? 'success' : 'error', 'text' => $outcome->message()];
    }

    /**
     * @return array{action: string, csrf_token: string, hidden: array<string, string>, submit: string}
     */
    private function form(string $action, string $token, string $from, string $submit): array
    {
        return ['action' => $action, 'csrf_token' => $token, 'hidden' => ['from' => $from], 'submit' => $submit];
    }
}
