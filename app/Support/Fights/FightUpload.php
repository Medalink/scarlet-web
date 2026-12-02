<?php

namespace App\Support\Fights;

/**
 * One uploader's account of one fight: a counted `fight_uploads` row of a session, with the player GUIDs its
 * `fight_players` rows name. `fightNo` is the fight's number inside that session and joins the upload's rows; it is
 * never compared between uploads. `$stored` is the id of the session row, which grows with the order sessions were first stored.
 */
final readonly class FightUpload
{
    public const string ENCOUNTER = 'e';

    /**
     * @param  array<string, int>  $guids  player GUID => the player's number in this upload
     */
    public function __construct(
        public int $characterId,
        public int $sessionStart,
        public int $fightNo,
        public int $startMs,
        public int $durationMs,
        public string $kind,
        public ?string $encounterIds,
        public ?string $instanceKey,
        public int $events,
        public ?int $difficultyId,
        public ?int $groupSize,
        public ?bool $success,
        public ?string $name,
        public ?string $seconds,
        public array $guids,
        public int $stored,
    ) {}

    public static function keyOf(int $characterId, int $sessionStart, int $fightNo): string
    {
        return "{$characterId}:{$sessionStart}:{$fightNo}";
    }

    public function key(): string
    {
        return self::keyOf($this->characterId, $this->sessionStart, $this->fightNo);
    }

    public function endMs(): int
    {
        return $this->startMs + $this->durationMs;
    }

    public function sameSession(self $other): bool
    {
        return $this->characterId === $other->characterId && $this->sessionStart === $other->sessionStart;
    }
}
