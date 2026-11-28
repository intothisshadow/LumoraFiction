<?php

/**
 * Made-up names, titles and prose for the Dummy Content plugin.
 *
 * @package LumoraFiction
 * @subpackage Plugins
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later
 * @link https://coding.unloved-heart.net/scripts/lumorafiction
 * @source https://github.com/intothisshadow/LumoraFiction
 * @since 0.1.0
 */

declare(strict_types=1);

namespace LumoraFiction\Plugins\DummyContent;

use Random\Randomizer;

/**
 * Plain English words only, so the text never contains markup, apostrophes or anything the sanitiser or the word
 * counter could treat differently. The random source is injected so a seed reproduces a run exactly.
 */
final class Corpus
{
    private const FIRST_NAMES = ['Rowan', 'Marlowe', 'Sable', 'Imogen', 'Teodor', 'Linnea', 'Casimir', 'Odalys', 'Bram', 'Wren', 'Iris', 'Callum', 'Petra', 'Juniper', 'Ansel', 'Mirela', 'Dorian', 'Selene', 'Thaddeus', 'Fenna', 'Lucan', 'Yara', 'Emeric', 'Nell', 'Ottoline'];

    private const LAST_NAMES = ['Ashdown', 'Vale', 'Hartley', 'Quill', 'Marsh', 'Thorne', 'Fairweather', 'Lindqvist', 'Okafor', 'Bellamy', 'Corvin', 'Eldridge', 'Hollis', 'Mercer', 'Nightingale', 'Pryce', 'Rook', 'Sterling', 'Tamsin', 'Wilder'];

    private const ADJECTIVES = ['Silent', 'Broken', 'Golden', 'Hollow', 'Crimson', 'Forgotten', 'Gentle', 'Restless', 'Winter', 'Burning', 'Distant', 'Fading', 'Hidden', 'Lonely', 'Quiet', 'Scarlet', 'Wandering', 'Bitter', 'Bright', 'Ancient'];

    private const NOUNS = ['Crown', 'Garden', 'Lantern', 'River', 'Harbor', 'Promise', 'Letter', 'Mirror', 'Orchard', 'Shadow', 'Tower', 'Window', 'Compass', 'Ember', 'Kingdom', 'Library', 'Oath', 'Sparrow', 'Storm', 'Thread'];

    private const WORDS = [
        'the', 'a', 'and', 'then', 'she', 'he', 'they', 'walked', 'through', 'silence', 'across', 'old', 'bridge', 'while', 'rain', 'fell', 'softly', 'on', 'stone',
        'remembered', 'every', 'word', 'said', 'before', 'leaving', 'town', 'morning', 'light', 'slipped', 'under', 'door', 'quiet', 'house', 'waited', 'for',
        'someone', 'to', 'speak', 'nothing', 'moved', 'except', 'dust', 'in', 'air', 'of', 'her', 'his', 'their', 'hand', 'trembled', 'as', 'opened', 'letter',
        'it', 'was', 'not', 'what', 'they', 'expected', 'but', 'still', 'read', 'twice', 'smiled', 'without', 'knowing', 'why', 'far', 'away', 'bells', 'rang',
        'night', 'came', 'early', 'that', 'winter', 'brought', 'with', 'cold', 'wind', 'long', 'shadows', 'stories', 'old', 'friends', 'told', 'by', 'fire',
        'asked', 'if', 'would', 'stay', 'laughed', 'turned', 'toward', 'window', 'watched', 'snow', 'gather', 'edge', 'garden', 'there', 'is', 'always',
        'something', 'left', 'unsaid', 'between', 'two', 'people', 'who', 'once', 'knew', 'each', 'other', 'well', 'so', 'began', 'again', 'slowly', 'carefully',
        'like', 'learning', 'a', 'language', 'half', 'forgotten', 'heart', 'beat', 'steady', 'despite', 'everything', 'road', 'ahead', 'narrow', 'bright',
        'promise', 'kept', 'at', 'last', 'when', 'dawn', 'finally', 'arrived', 'nobody', 'could', 'say', 'how', 'long', 'had', 'been', 'standing', 'there',
    ];

    private const NEWS_TITLES = [
        'Welcome to the archive', 'Site maintenance this weekend', 'A new theme is available', 'Posting rules have been updated', 'Archive milestone reached',
        'Tag clean-up in progress', 'Moderation team update', 'New features for readers', 'Writing event announced', 'Reminder about content ratings',
        'Downtime report', 'Thank you for helping', 'Changes to how comments work', 'Spring clean of old drafts', 'Fandom lists have been tidied',
    ];

    /** Static pages in the order they are made, so a small number gives the pages a site is most likely to have. */
    public const PAGES = [
        ['About', 'about'], ['FAQ', 'faq'], ['Terms of Service', 'terms-of-service'], ['Privacy Policy', 'privacy-policy'],
        ['Contact', 'contact'], ['Community Guidelines', 'community-guidelines'], ['Content Policy', 'content-policy'], ['Accessibility', 'accessibility'],
        ['Help', 'help'], ['Rules', 'rules'], ['Credits', 'credits'], ['Copyright', 'copyright'],
        ['Writing Tips', 'writing-tips'], ['Meet the Team', 'meet-the-team'], ['Links', 'links'], ['Tag Guide', 'tag-guide'],
    ];

    public function __construct(private readonly Randomizer $random)
    {
    }

    public function chance(int $percent): bool
    {
        return $this->random->getInt(1, 100) <= $percent;
    }

    public function between(int $low, int $high): int
    {
        return $this->random->getInt($low, max($low, $high));
    }

    /**
     * @template T
     * @param non-empty-list<T> $items
     * @return T
     */
    public function pick(array $items): mixed
    {
        return $items[$this->random->getInt(0, count($items) - 1)];
    }

    /**
     * Favours the start of the list, the way a few fandoms and tags hold most of the stories on a real archive.
     *
     * @template T
     * @param non-empty-list<T> $items
     * @return T
     */
    public function pickPopular(array $items): mixed
    {
        // Strictly below 1, or the square could land one past the end of the list.
        $fraction = $this->random->getInt(0, 999999) / 1000000;

        return $items[(int) floor(count($items) * $fraction * $fraction)];
    }

    public function personName(): string
    {
        return $this->pick(self::FIRST_NAMES) . ' ' . $this->pick(self::LAST_NAMES);
    }

    public function firstName(): string
    {
        return $this->pick(self::FIRST_NAMES);
    }

    public function fandomName(): string
    {
        return $this->chance(50)
            ? 'The ' . $this->pick(self::ADJECTIVES) . ' ' . $this->pick(self::NOUNS) . ' Chronicles'
            : $this->pick(self::NOUNS) . ' of ' . $this->pick(self::LAST_NAMES);
    }

    public function tagName(): string
    {
        return strtolower($this->pick(self::ADJECTIVES) . ' ' . $this->pick(self::NOUNS));
    }

    public function storyTitle(): string
    {
        return match ($this->between(0, 3)) {
            0 => 'The ' . $this->pick(self::ADJECTIVES) . ' ' . $this->pick(self::NOUNS),
            1 => $this->pick(self::NOUNS) . ' of ' . $this->pick(self::ADJECTIVES) . ' ' . $this->pick(self::NOUNS) . 's',
            2 => 'A ' . $this->pick(self::ADJECTIVES) . ' ' . $this->pick(self::NOUNS),
            default => $this->firstName() . ' and the ' . $this->pick(self::NOUNS),
        };
    }

    public function seriesTitle(): string
    {
        return 'The ' . $this->pick(self::ADJECTIVES) . ' ' . $this->pick(self::NOUNS) . ' ' . $this->pick(['Cycle', 'Saga', 'Stories', 'Sequence']);
    }

    public function collectionTitle(): string
    {
        return $this->pick(self::ADJECTIVES) . ' ' . $this->pick(self::NOUNS) . ' ' . $this->pick(['Collection', 'Anthology', 'Exchange', 'Challenge']);
    }

    public function chapterTitle(): string
    {
        return ucfirst($this->pick(self::WORDS)) . ' ' . $this->pick(self::WORDS) . ' ' . $this->pick(self::WORDS);
    }

    public function sentence(): string
    {
        $words = [];
        $count = $this->between(6, 16);

        for ($i = 0; $i < $count; $i++) {
            $words[] = $this->pick(self::WORDS);
        }

        if ($count > 9 && $this->chance(40)) {
            $words[intdiv($count, 2)] .= ',';
        }

        return ucfirst(implode(' ', $words)) . '.';
    }

    /**
     * @return string one paragraph of plain text
     */
    public function paragraph(): string
    {
        $sentences = [];
        $count = $this->between(3, 7);

        for ($i = 0; $i < $count; $i++) {
            $sentences[] = $this->sentence();
        }

        return implode(' ', $sentences);
    }

    public function summary(): string
    {
        return $this->sentence() . ' ' . $this->sentence();
    }

    /**
     * A comment is plain text: mostly a sentence or three, now and then a long one or one with line breaks, and never
     * markup or a link, since the site prints it escaped and does not link it.
     */
    public function commentText(): string
    {
        $roll = $this->between(1, 100);

        if ($roll <= 5) {
            $text = $this->sentence();

            // Well under the 3,000 characters a comment may hold.
            while (mb_strlen($text, 'UTF-8') < 1200) {
                $text .= ' ' . $this->sentence();
            }

            return $text;
        }

        if ($roll <= 17) {
            return $this->sentence() . ($this->chance(50) ? "\n\n" : "\n") . $this->sentence();
        }

        $sentences = [];

        for ($i = $this->between(1, 3); $i > 0; $i--) {
            $sentences[] = $this->sentence();
        }

        return implode(' ', $sentences);
    }

    /**
     * @return string a few paragraphs of HTML for a news post or page
     */
    public function htmlParagraphs(int $low, int $high): string
    {
        $html = [];

        for ($i = $this->between($low, $high); $i > 0; $i--) {
            $html[] = '<p>' . $this->paragraph() . '</p>';
        }

        return implode("\n", $html);
    }

    public function newsTitle(): string
    {
        return $this->pick(self::NEWS_TITLES);
    }
}
