<?php

/**
 * What happened when a reader asked to leave kudos on a story or take them back.
 *
 * @package LumoraFiction
 * @subpackage Models
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later
 * @link https://coding.unloved-heart.net/scripts/lumorafiction
 * @source https://github.com/intothisshadow/LumoraFiction
 * @since 1.6.0
 */

declare(strict_types=1);

namespace LumoraFiction\Models;

enum KudosOutcome: string
{
    case Given = 'given';
    case Already = 'already';
    case Withdrawn = 'withdrawn';
    case NotGiven = 'not_given';
    case Off = 'off';
    case NotAvailable = 'not_available';
    case OwnStory = 'own_story';
    case Limited = 'limited';
    case Expired = 'expired';

    /**
     * The words shown to the reader. A story that cannot take kudos is described the same way whether it is hidden or
     * missing, so the answer never reveals that a draft exists.
     */
    public function message(): string
    {
        return match ($this) {
            self::Given => 'Thank you, your kudos was left.',
            self::Already => 'You have already left kudos on this story.',
            self::Withdrawn => 'Your kudos was taken back.',
            self::NotGiven => 'You have not left kudos on this story.',
            self::Off => 'Kudos are switched off for this story.',
            self::NotAvailable => 'That story is not available.',
            self::OwnStory => 'You cannot leave kudos on your own story.',
            self::Limited => 'A lot of kudos has been left from your connection just now. Please try again in a little while.',
            self::Expired => 'The page was open for too long. Please try again.',
        };
    }

    public function succeeded(): bool
    {
        return $this === self::Given || $this === self::Already || $this === self::Withdrawn;
    }
}
