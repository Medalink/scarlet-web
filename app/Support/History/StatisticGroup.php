<?php

namespace App\Support\History;

/** The group a Blizzard statistic is listed under on a character page, from the words of its name (Blizzard's stored rows carry no category). */
enum StatisticGroup: string
{
    case Deaths = 'Deaths';
    case Quests = 'Quests';
    case Pvp = 'Honor and PvP';
    case Travel = 'Travel';
    case Crafting = 'Gathering and crafting';
    case Wealth = 'Gold and items';
    case Social = 'Social';
    case Combat = 'Combat';
    case Other = 'Other';

    public static function of(string $name): self
    {
        $name = strtolower($name);
        foreach (self::WORDS as $group => $words) {
            foreach ($words as $word) {
                if (preg_match('/\b'.preg_quote($word, '/').'/', $name) === 1) {
                    return self::from($group);
                }
            }
        }

        return self::Other;
    }

    /** The groups in the order the page lists them. */
    private const array WORDS = [
        'Deaths' => ['death', 'died', 'killed by', 'drown', 'fall'],
        'Quests' => ['quest'],
        'Honor and PvP' => ['honor', 'battleground', 'arena', 'duel', 'pvp'],
        'Travel' => ['flight', 'hearth', 'explor', 'travel', 'distance', 'mount'],
        'Gathering and crafting' => ['fish', 'cook', 'craft', 'gather', 'herb', 'mining', 'skinn', 'recipe', 'skill'],
        'Gold and items' => ['gold', 'copper', 'coin', 'item', 'vendor', 'loot', 'auction', 'mail', 'money', 'gift'],
        'Social' => ['party', 'group', 'guild', 'friend', 'emote', 'whisper', 'chat', 'hug', 'dance'],
        'Combat' => ['kill', 'damage', 'slain', 'creature', 'critical', 'hit', 'healing', 'spell'],
    ];
}
