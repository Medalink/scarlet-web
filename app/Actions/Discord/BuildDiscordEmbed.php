<?php

namespace App\Actions\Discord;

use App\Support\Discord\DiscordEvent;
use App\Support\Feat;
use Illuminate\Support\Carbon;

class BuildDiscordEmbed
{
    /** Scarlet's accent colour, #ff2d55. */
    public const int COLOUR = 0xFF2D55;

    /**
     * The webhook body for one fact: one embed with the character's name as stored, its public page as the link and the
     * facts that page shows. `allowed_mentions` is empty, so nothing in it pings anyone.
     *
     * @param  array<string, int|string|null>  $facts
     * @return array<string, mixed>
     */
    public function handle(string $name, DiscordEvent $event, array $facts): array
    {
        [$title, $fields] = match ($event) {
            DiscordEvent::Level => [$name.' reached level '.$facts['level'], [['Level', (string) $facts['level']]]],
            DiscordEvent::Feat => $this->feat($name, (string) $facts['feat'], (int) $facts['tier']),
            DiscordEvent::Dungeon => $this->dungeon($name, $facts),
            DiscordEvent::HardcoreDeath => [$name.' died in Hardcore', array_filter([
                isset($facts['level']) ? ['Level', (string) $facts['level']] : null,
                isset($facts['zone']) ? ['Zone', (string) $facts['zone']] : null,
            ])],
        };

        return [
            'allowed_mentions' => ['parse' => []],
            'embeds' => [[
                'title' => $title,
                'url' => url('/c/'.rawurlencode($name)),
                'color' => self::COLOUR,
                'fields' => array_map(fn (array $field): array => ['name' => $field[0], 'value' => $field[1], 'inline' => true], array_values($fields)),
                'timestamp' => Carbon::createFromTimestampUTC((int) $facts['at'])->toIso8601String(),
            ]],
        ];
    }

    /** @return array{string, list<array{string, string}>} */
    private function feat(string $name, string $key, int $tier): array
    {
        $label = Feat::tryFrom($key)?->label() ?? $key;
        $tierName = Feat::TIERS[$tier - 1] ?? 'Tier '.$tier;

        return [$name.' reached '.$tierName.' in '.$label, [['Feat', $label], ['Tier', $tierName]]];
    }

    /**
     * @param  array<string, int|string|null>  $facts
     * @return array{string, list<array{string, string}>}
     */
    private function dungeon(string $name, array $facts): array
    {
        $dungeon = (string) ($facts['dungeon'] ?? '') === '' ? 'a dungeon' : (string) $facts['dungeon'];

        return [$name.' set a personal best in '.$dungeon, [
            ['Time', $this->clock((int) $facts['seconds'])],
            ['Beat', $this->clock((int) $facts['previous'])],
            ['Bosses', (string) $facts['bosses']],
            ['Deaths', (string) $facts['deaths']],
        ]];
    }

    private function clock(int $seconds): string
    {
        $hours = intdiv($seconds, 3600);

        return $hours > 0
            ? sprintf('%d:%02d:%02d', $hours, intdiv($seconds % 3600, 60), $seconds % 60)
            : sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
    }
}
