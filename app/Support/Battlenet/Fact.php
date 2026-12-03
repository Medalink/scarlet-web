<?php

namespace App\Support\Battlenet;

/**
 * One fact the armory answer states about a character; the value is its key in the answer. `order()` is the precedence
 * table of docs/DESIGN.md (Battle.net game data, Precedence): the first source that holds the fact wins.
 */
enum Fact: string
{
    case Id = 'id';
    case Level = 'level';
    case Class_ = 'class';
    case Race = 'race';
    case Faction = 'faction';
    case Gender = 'gender';
    case Ruleset = 'ruleset';
    case Points = 'points';
    case LastLogin = 'last_login';
    case Guild = 'guild';
    case Art = 'art';
    case Gear = 'gear';
    case Talents = 'talents';
    case Vitals = 'vitals';
    case Professions = 'profs';
    case Recipes = 'recipes';
    case Stats = 'stats';
    case Achievements = 'ach';
    case Quests = 'quests_done';
    case Reputations = 'rep';
    case Titles = 'titles';
    case Title = 'title';
    case Kills = 'kills';
    case Mounts = 'mounts';
    case Pets = 'pets';
    case Toys = 'toys';

    /** @return list<FactSource> */
    public function order(): array
    {
        return match ($this) {
            self::Class_, self::Race, self::Faction, self::Gender, self::Ruleset => [FactSource::Battlenet, FactSource::Claim],
            default => [FactSource::Battlenet],
        };
    }
}
