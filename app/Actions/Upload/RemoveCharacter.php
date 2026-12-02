<?php

namespace App\Actions\Upload;

use App\Actions\Ingest\DeleteFactRows;
use App\Actions\Ingest\InvalidateReconciles;
use App\Jobs\ReconcileCharacterClaims;
use App\Jobs\RefreshRollups;
use App\Models\Character;
use App\Models\Install;
use App\Models\Part;
use App\Support\DecompressionLimit;
use App\Support\RefreshWindow;
use Illuminate\Support\Facades\DB;

class RemoveCharacter
{
    public function __construct(
        private readonly DeleteFactRows $deleteRows,
        private readonly InvalidateReconciles $reconciles,
    ) {}

    /**
     * Remove one character the install's owner uploaded: its parts, decoded rows and the character itself, which
     * frees its name. A name the install does not own, or one already removed, changes nothing.
     *
     * @return array{character: string, removed: bool, parts_removed: int, rows_removed: int}
     */
    public function handle(Install $install, string $characterName): array
    {
        $character = Character::query()->ownedBy($install)->where('name_key', Character::keyFor($characterName))->first();
        if ($character === null) {
            return ['character' => $characterName, 'removed' => false, 'parts_removed' => 0, 'rows_removed' => 0];
        }

        $window = RefreshWindow::ofCharacters([$character->id]);

        [$deleted, $parts, $rows, $linked] = DB::transaction(function () use ($character): array {
            DecompressionLimit::lift();
            Character::query()->whereKey($character->id)->lockedInOrder()->pluck('id');
            $linked = array_values(array_diff($this->reconciles->handle([$character->id]), [$character->id]));
            $parts = Part::query()->where('character_id', $character->id)->count();
            $rows = $this->deleteRows->handle([$character->id]);
            $deleted = Character::query()->whereKey($character->id)->delete();

            return [$deleted, $parts, $rows, $linked];
        });

        if ($window !== null) {
            RefreshRollups::dispatch($window['from'], $window['until']);
        }
        foreach ($linked as $characterId) {
            ReconcileCharacterClaims::dispatch($characterId);
        }

        return ['character' => $character->name, 'removed' => $deleted > 0, 'parts_removed' => $parts, 'rows_removed' => $rows];
    }
}
