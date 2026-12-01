<?php

namespace App\Support;

/** The tabs of `/bounties`: what each lacks, in the words a row says it, and the page of a record that has one. The value is the `view` parameter. */
enum Bounty: string
{
    case Creatures = 'creatures';
    case Objects = 'objects';
    case Quests = 'quests';
    case Dungeons = 'dungeons';

    /** Loot windows an object needs before it stops being listed. */
    public const int OBJECT_WINDOWS = 10;

    /** Kill places an instance needs before it stops being listed. */
    public const int INSTANCE_PLACES = 50;

    public function label(): string
    {
        return match ($this) {
            self::Creatures => 'Creatures',
            self::Objects => 'Objects',
            self::Quests => 'Quests',
            self::Dungeons => 'Dungeons',
        };
    }

    /** What the tab lists, in one sentence. */
    public function rule(): string
    {
        return match ($this) {
            self::Creatures => 'Creatures seen and never killed, and creatures killed and never looted.',
            self::Objects => 'Objects with fewer than '.self::OBJECT_WINDOWS.' loot windows.',
            self::Quests => 'Quests accepted and never turned in.',
            self::Dungeons => 'Dungeons and raids with fewer than '.self::INSTANCE_PLACES.' kill places.',
        };
    }

    public function empty(): string
    {
        return match ($this) {
            self::Creatures => 'Every named creature seen has been killed and looted.',
            self::Objects => 'Every named object has '.self::OBJECT_WINDOWS.' loot windows.',
            self::Quests => 'Every quest accepted has been turned in.',
            self::Dungeons => 'Every dungeon has '.self::INSTANCE_PLACES.' kill places.',
        };
    }

    /** What the record lacks. `$have` is the loot windows or kill places it has. */
    public function need(bool $killed, int $have): string
    {
        return match ($this) {
            self::Creatures => $killed ? 'No loot window recorded' : 'No kills recorded',
            self::Objects => $have === 0 ? 'No loot windows recorded' : $have.' loot '.($have === 1 ? 'window' : 'windows').' of '.self::OBJECT_WINDOWS.' needed',
            self::Quests => 'Never turned in',
            self::Dungeons => $have === 0 ? 'No kill places recorded' : $have.' kill '.($have === 1 ? 'place' : 'places').' of '.self::INSTANCE_PLACES.' needed',
        };
    }

    public function href(int $id): string
    {
        return match ($this) {
            self::Creatures => '/creatures/'.$id,
            self::Objects => '/objects/'.$id,
            self::Quests => '/quests/'.$id,
            self::Dungeons => '/dungeons/'.$id.'/places',
        };
    }
}
