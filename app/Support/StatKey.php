<?php

namespace App\Support;

use App\View\Format;

/**
 * A stat by the key an `SC` line carries (`character_stats.key`): its block and label on the character screen, and how its
 * value is written. The cases run in the order the game lists them within a block.
 */
enum StatKey: string
{
    case Strength = 'str';
    case Agility = 'agi';
    case Stamina = 'sta';
    case Intellect = 'int';
    case Spirit = 'spi';
    case Armor = 'armor';
    case Health = 'hp';
    case Power = 'mp';
    case ItemLevel = 'ilvl';
    case MeleeAttackPower = 'ap';
    case MeleeCrit = 'crit';
    case MeleeHit = 'hit';
    case MeleeHaste = 'haste';
    case Expertise = 'exp';
    case Swing = 'swing';
    case RangedAttackPower = 'rap';
    case RangedCrit = 'rcrit';
    case RangedHaste = 'rhaste';
    case SpellPower = 'sp';
    case HealingPower = 'heal';
    case SpellCrit = 'scrit';
    case SpellHit = 'shit';
    case SpellHaste = 'shaste';
    case ManaRegeneration = 'regen';
    case Dodge = 'dodge';
    case Parry = 'parry';
    case Block = 'block';
    case Holy = 'rholy';
    case Fire = 'rfire';
    case Nature = 'rnature';
    case Frost = 'rfrost';
    case Shadow = 'rshadow';
    case Arcane = 'rarcane';

    public function group(): StatGroup
    {
        return match ($this) {
            self::Strength, self::Agility, self::Stamina, self::Intellect, self::Spirit, self::Armor, self::Health, self::Power, self::ItemLevel => StatGroup::Base,
            self::MeleeAttackPower, self::MeleeCrit, self::MeleeHit, self::MeleeHaste, self::Expertise, self::Swing => StatGroup::Melee,
            self::RangedAttackPower, self::RangedCrit, self::RangedHaste => StatGroup::Ranged,
            self::SpellPower, self::HealingPower, self::SpellCrit, self::SpellHit, self::SpellHaste, self::ManaRegeneration => StatGroup::Spell,
            self::Dodge, self::Parry, self::Block => StatGroup::Defenses,
            self::Holy, self::Fire, self::Nature, self::Frost, self::Shadow, self::Arcane => StatGroup::Resistances,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Strength => 'Strength',
            self::Agility => 'Agility',
            self::Stamina => 'Stamina',
            self::Intellect => 'Intellect',
            self::Spirit => 'Spirit',
            self::Armor => 'Armor',
            self::Health => 'Health',
            self::Power => 'Power',
            self::ItemLevel => 'Item level',
            self::MeleeAttackPower, self::RangedAttackPower => 'Attack power',
            self::MeleeCrit, self::RangedCrit, self::SpellCrit => 'Crit chance',
            self::MeleeHit, self::SpellHit => 'Hit chance',
            self::MeleeHaste, self::RangedHaste, self::SpellHaste => 'Haste',
            self::Expertise => 'Expertise',
            self::Swing => 'Swing time',
            self::SpellPower => 'Spell power',
            self::HealingPower => 'Healing power',
            self::ManaRegeneration => 'Mana regeneration',
            self::Dodge => 'Dodge chance',
            self::Parry => 'Parry chance',
            self::Block => 'Block chance',
            self::Holy => 'Holy',
            self::Fire => 'Fire',
            self::Nature => 'Nature',
            self::Frost => 'Frost',
            self::Shadow => 'Shadow',
            self::Arcane => 'Arcane',
        };
    }

    public function format(float $value): string
    {
        return match ($this) {
            self::MeleeCrit, self::RangedCrit, self::SpellCrit, self::MeleeHit, self::SpellHit, self::MeleeHaste, self::RangedHaste, self::SpellHaste, self::Dodge, self::Parry, self::Block => Format::number($value, 2).'%',
            self::Swing, self::ManaRegeneration => Format::number($value, 2),
            default => Format::number($value),
        };
    }
}
