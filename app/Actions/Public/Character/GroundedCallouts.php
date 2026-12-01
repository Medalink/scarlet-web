<?php

namespace App\Actions\Public\Character;

use App\Actions\Public\ResolveNames;
use App\Models\Character;
use App\Support\ClassPage\Callout;
use App\Support\ClassPage\ClassPage;
use App\Support\ClassPage\GroundedFact;
use App\Support\ClassPage\Unit;
use App\Support\ClassRows\ClassRows;
use App\Support\Profession;
use App\View\Sc\Crest;

/**
 * Callouts for the props of the character page's class scene that the class builder leaves unused, each from the character's own data
 * ({@see GroundedFact}). A fact whose data is missing, or whose prop already has a callout, is left out. The crest is the public view's:
 * only a plausible character has one.
 */
class GroundedCallouts
{
    public function __construct(private readonly ResolveNames $names) {}

    /**
     * @param  list<array<string, mixed>>  $feats  the feats of BuildCharacterFeats
     * @param  list<array{skill: string, rank: int, cap: int}>  $skills
     * @return list<Callout>
     */
    public function handle(Character $character, ClassPage $page, array $feats, array $skills): array
    {
        $placed = array_map(fn (Callout $callout): string => $callout->key, $page->callouts);
        $callouts = [];
        foreach (GroundedFact::cases() as $fact) {
            if ($fact->class() !== $page->class || in_array($fact->key(), $placed, true)) {
                continue;
            }
            $callout = match ($fact) {
                GroundedFact::MostCast => $this->mostCast($character, $fact),
                GroundedFact::TopCrest => $this->topCrest($character, $fact, $feats),
                GroundedFact::Signature => $this->signature($fact, $skills),
            };
            if ($callout !== null) {
                $callouts[] = $callout;
            }
        }

        return $callouts;
    }

    private function mostCast(Character $character, GroundedFact $fact): ?Callout
    {
        $top = ClassRows::of($character, $this->names)->spells()->all()[0] ?? null;

        return $top === null || $top->casts === 0 ? null : new Callout($fact->key(), $top->name, $fact->text(), Unit::Count->say($top->casts).' casts');
    }

    /** @param  list<array<string, mixed>>  $feats */
    private function topCrest(Character $character, GroundedFact $fact, array $feats): ?Callout
    {
        if ($character->plausibility !== Character::PLAUSIBLE) {
            return null;
        }
        $top = null;
        foreach ($feats as $feat) {
            $top = $feat['tier'] > ($top['tier'] ?? 0) ? $feat : $top;
        }

        return $top === null ? null : new Callout($fact->key(), (string) $top['name'], $fact->text(), Crest::TIER_NAMES[$top['tier']]);
    }

    /** @param  list<array{skill: string, rank: int, cap: int}>  $skills */
    private function signature(GroundedFact $fact, array $skills): ?Callout
    {
        $top = null;
        foreach ($skills as $skill) {
            $profession = Profession::tryFrom($skill['skill']);
            if ($profession === null || ! in_array($profession, Profession::withPages(), true)) {
                continue;
            }
            $top = $skill['rank'] > ($top['rank'] ?? 0) ? $skill : $top;
        }

        return $top === null ? null : new Callout($fact->key(), $top['skill'], $fact->text(), 'Rank '.$top['rank'].' of '.$top['cap']);
    }
}
