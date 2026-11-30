<?php

namespace App\Actions\Ingest;

use App\Support\FactTable;
use App\Support\FishingCode;
use App\Support\SalesInputs;
use App\Support\SharingGroup;
use Illuminate\Support\Facades\DB;

class DeleteFactRows
{
    /** The character column that copies the latest lifetime read of each group, which its removal clears. */
    private const array BASELINE_COLUMNS = [
        SharingGroup::QUESTS => 'quests_completed',
        SharingGroup::COLLECTIONS => 'titles_known',
        SharingGroup::WORLD => 'zones_explored',
    ];

    /**
     * Delete decoded rows of some characters: those of one sharing group, or of every table; of one
     * session, or of every session. The rollups learn of it from TimescaleDB's invalidation log. The sales rows of a
     * character (`SalesInputs::TABLES`, and the rows a rebuild has staged, `SalesInputs::STAGING`) go with every table and with each of the four groups the rule reads, never with
     * one session: they are built from the character's whole history.
     *
     * @param  list<int>  $characterIds
     * @param  string|null  $group  null for every table
     * @param  int|null  $sessionStart  null for every session
     */
    public function handle(array $characterIds, ?string $group = null, ?int $sessionStart = null): int
    {
        $deleted = 0;
        $tables = $group === null ? FactTable::cases() : FactTable::inGroup($group);

        foreach ($tables as $table) {
            $query = DB::table($table->value)->whereIn('character_id', $characterIds);
            $kinds = $group === null ? null : $table->kindsOf($group);
            if ($kinds !== null) {
                $query->whereIn('kind', $kinds);
            }
            if ($sessionStart !== null) {
                $query->where('session_start', $sessionStart);
            }
            if ($group === SharingGroup::ECONOMY && $table === FactTable::MoneyChanges) {
                // The opening balance comes from the `S` line, which is core's.
                $query->where('src', FactTable::MONEY_LINE);
            }
            $deleted += $query->delete();
        }

        if ($sessionStart === null && ($group === null || $group === SharingGroup::IMPORTS)) {
            $deleted += DB::table('imported_records')->whereIn('character_id', $characterIds)->delete();
        }
        if ($sessionStart === null && ($group === null || in_array($group, SalesInputs::GROUPS, true))) {
            foreach (SalesInputs::TABLES as $table) {
                $deleted += DB::table($table)->whereIn('character_id', $characterIds)->delete();
            }
            foreach (SalesInputs::STAGING as $table) {
                DB::table($table)->whereIn('character_id', $characterIds)->delete();
            }
        }
        if ($sessionStart === null && ($group === null || $group === SharingGroup::FISHING || $group === SharingGroup::ADDONS)) {
            $query = DB::table('fishing_lines')->whereIn('character_id', $characterIds);
            if ($group === SharingGroup::ADDONS) {
                $query->where('code', FishingCode::Catch->value);
            }
            if ($group === SharingGroup::FISHING) {
                $query->where('code', '<>', FishingCode::Catch->value);
            }
            $deleted += $query->delete();
        }
        if ($sessionStart === null && ($group === null || $group === SharingGroup::COUNTS)) {
            $deleted += DB::table('addon_claims')->whereIn('character_id', $characterIds)->delete();
            DB::table('addon_days')->whereIn('character_id', $characterIds)->delete();
        }
        if ($sessionStart === null && ($group === null || $group === SharingGroup::ERRORS)) {
            $deleted += DB::table('addon_errors')->whereIn('character_id', $characterIds)->delete();
        }
        if ($group === SharingGroup::SOCIAL && $sessionStart === null) {
            $deleted += DB::table('pseudonyms')->whereIn('character_id', $characterIds)->delete();
        }
        if ($sessionStart === null && ($group === null || $group === SharingGroup::BUILD)) {
            DB::table('characters')->whereIn('id', $characterIds)->update(['spec_tab_id' => null, 'talent_points' => null, 'build_hash' => null]);
        }
        if ($sessionStart === null) {
            foreach (self::BASELINE_COLUMNS as $baselineGroup => $column) {
                if ($group === null || $group === $baselineGroup) {
                    DB::table('characters')->whereIn('id', $characterIds)->update([$column => null]);
                }
            }
        }
        if ($group === null && $sessionStart === null) {
            $deleted += DB::table('character_levels')->whereIn('character_id', $characterIds)->delete();
        }

        return $deleted;
    }
}
