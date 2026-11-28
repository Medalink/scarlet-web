<?php

namespace App\Actions\Upload;

use App\Actions\Public\ResolveFormerNames;
use App\Models\Character;
use App\Models\CharacterName;
use App\Models\Install;
use App\Support\Exceptions\ApiException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The name-holding rule (docs/DESIGN.md, Security): the first install to upload a name holds it, and
 * another install may upload the same name only when both belong to one account.
 *
 * A manifest may also carry the character's game GUID (docs/DESIGN.md, Renames). A GUID that a character this
 * install may upload already holds renames that character to the name sent, unless the name sent is one the character
 * left (an install that has not seen the rename yet), which the install reaches under its current name instead; any other
 * GUID is ignored or stored as a first GUID, and never changes who holds a name. A manifest without a GUID for a name a
 * character left reaches that character when an install that already sent it sends the name and no character holds it.
 */
class ClaimCharacter
{
    public function __construct(private readonly ResolveFormerNames $former) {}

    /**
     * @param  bool  $create  false answers null for a name nobody uploaded yet, true makes the character
     * @param  string|null  $guid  the character's game GUID, read from a manifest
     */
    public function handle(Install $install, string $name, bool $create, ?string $guid = null): ?Character
    {
        $renamed = $guid === null ? null : $this->rename($install, $name, $guid, $create);
        if ($renamed !== null) {
            return $renamed;
        }

        $character = Character::query()->where('name_key', Character::keyFor($name))->first();

        if ($character === null) {
            if (! $create) {
                return $this->renamedFrom($install, $name);
            }

            return ($guid === null ? $this->renamedFrom($install, $name, sentOnly: true) : null) ?? $this->create($install, $name, $guid);
        }

        if ($this->sent($install, $character)) {
            return $this->remember($character, $guid);
        }
        if (! $this->sameAccount($install, $character)) {
            throw ApiException::nameHeld($character->name);
        }
        if ($create) {
            $this->attach($install, $character);
        }

        return $this->remember($character, $guid);
    }

    /**
     * For a lookup that makes nothing (sync, and the parts of a batch, whose text names the character as the app packed it):
     * the character this install may upload that held a name nobody holds now, so an install that has not seen the rename
     * yet still reaches it. A manifest without a GUID passes `$sentOnly`: the same account is not enough there, because a
     * new character of that account may take the name, so only an install that already sent the renamed character reaches it.
     */
    private function renamedFrom(Install $install, string $name, bool $sentOnly = false): ?Character
    {
        $former = $this->former->handle([$name])[Character::keyFor($name)] ?? null;
        $character = $former === null ? null : Character::query()->find($former->id);
        if ($character === null) {
            return null;
        }

        return ($sentOnly ? $this->sent($install, $character) : $this->mayUpload($install, $character)) ? $character : null;
    }

    private function mayUpload(Install $install, Character $character): bool
    {
        return $this->sent($install, $character) || $this->sameAccount($install, $character);
    }

    private function sent(Install $install, Character $character): bool
    {
        return DB::table('install_character')->where('install_id', $install->id)->where('character_id', $character->id)->exists();
    }

    private function sameAccount(Install $install, Character $character): bool
    {
        if ($install->account_id === null) {
            return false;
        }

        return $character->account_id === $install->account_id
            || $character->firstInstall?->account_id === $install->account_id;
    }

    /**
     * The character that holds the GUID, renamed to `$name`, when the install may upload it and no other character holds
     * the name, or as it is when `$name` is one it left, whoever holds that name now; null when the GUID is unknown, the
     * character already has the name, or the name is left to the by-name rule.
     */
    private function rename(Install $install, string $name, string $guid, bool $create): ?Character
    {
        $held = Character::query()->where('guid', $guid)->first();
        $key = Character::keyFor($name);
        if ($held === null || $held->name_key === $key || ! $this->mayUpload($install, $held)) {
            return null;
        }
        if (CharacterName::query()->where('character_id', $held->id)->where('name_key', $key)->exists()) {
            if ($create) {
                $this->attach($install, $held);
            }

            return $held;
        }
        if (Character::query()->where('name_key', $key)->exists()) {
            Log::warning('A GUID names a character that another character already has the new name of.', ['character_id' => $held->id]);

            return null;
        }

        try {
            $renamed = DB::transaction(fn (): ?Character => $this->rewrite($held->id, $name));
        } catch (UniqueConstraintViolationException) {
            Log::warning('A GUID names a character whose new name another request took.', ['character_id' => $held->id]);

            return null;
        }
        if ($renamed !== null && $create) {
            $this->attach($install, $renamed);
        }

        return $renamed;
    }

    private function rewrite(int $characterId, string $name): ?Character
    {
        $character = Character::query()->whereKey($characterId)->lockForUpdate()->first();
        $key = Character::keyFor($name);
        if ($character === null || $character->name_key === $key) {
            return $character;
        }

        CharacterName::query()->where('character_id', $character->id)->where('name_key', $key)->delete();
        CharacterName::query()->upsert(
            [['character_id' => $character->id, 'name_key' => $character->name_key, 'name' => $character->name, 'renamed_at' => now()]],
            ['character_id', 'name_key'],
            ['name', 'renamed_at'],
        );
        $character->forceFill(['name' => $name, 'name_key' => $key])->save();

        return $character;
    }

    /** Stores the GUID of a character that has none, unless another character holds it. */
    private function remember(Character $character, ?string $guid): Character
    {
        if ($guid === null || $character->guid !== null || Character::query()->where('guid', $guid)->exists()) {
            return $character;
        }

        try {
            if (Character::query()->whereKey($character->id)->whereNull('guid')->update(['guid' => $guid]) > 0) {
                $character->guid = $guid;
            }
        } catch (UniqueConstraintViolationException) {
            return $character;
        }

        return $character;
    }

    private function create(Install $install, string $name, ?string $guid): Character
    {
        $this->assertRoom($install);

        try {
            return DB::transaction(function () use ($install, $name, $guid): Character {
                $character = Character::query()->create([
                    'name' => $name,
                    'name_key' => Character::keyFor($name),
                    'guid' => $guid !== null && ! Character::query()->where('guid', $guid)->exists() ? $guid : null,
                    'first_install_id' => $install->id,
                    'account_id' => $install->account_id,
                    // Public from the first upload; gold and trades stay behind show_economy.
                    'is_public' => true,
                ]);
                $this->attach($install, $character);

                return $character;
            });
        } catch (UniqueConstraintViolationException) {
            $made = $this->handle($install, $name, create: false);
            if ($made !== null) {
                return $made;
            }

            return $guid === null ? throw ApiException::nameHeld($name) : $this->create($install, $name, null);
        }
    }

    private function attach(Install $install, Character $character): void
    {
        DB::table('install_character')->insertOrIgnore(['install_id' => $install->id, 'character_id' => $character->id, 'created_at' => now()]);
    }

    private function assertRoom(Install $install): void
    {
        $limit = (int) config('scarlet.upload.max_characters_per_install');
        if (DB::table('install_character')->where('install_id', $install->id)->count() >= $limit) {
            throw ApiException::tooManyCharacters($limit);
        }
    }
}
