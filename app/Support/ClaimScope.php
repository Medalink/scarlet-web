<?php

namespace App\Support;

use App\Models\CharacterName;
use Illuminate\Database\Eloquent\Builder;

/**
 * The part claims of one install that a request under one name of a character settles (docs/DESIGN.md, Upload
 * protocol, step 2 and Renames). A character has no linked former names (`character_names.linked`) in almost every
 * case, and then every claim of the install belongs to the request. After `characters:link` the app's folder of a
 * linked former name still uploads on its own, so its claims are tagged and kept apart:
 *
 * - a request under a linked former name owns the claims tagged with that name;
 * - a request under any other name of the character (the current name, a name a GUID rename moved a folder to) owns the
 *   claims whose tag is not a linked name, untagged ones included.
 */
final readonly class ClaimScope
{
    /** @param  list<string>  $linked  the linked former names of the character, as name keys */
    private function __construct(private string $nameKey, private array $linked) {}

    public static function of(int $characterId, string $nameKey): self
    {
        /** @var list<string> $linked */
        $linked = CharacterName::query()->where('character_id', $characterId)->where('linked', true)->pluck('name_key')->all();

        return new self($nameKey, $linked);
    }

    /** The claims tagged exactly with this name. */
    public static function tagged(string $nameKey): self
    {
        return new self($nameKey, [$nameKey]);
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $claims  a query on `part_claims`
     */
    public function constrain(Builder $claims): void
    {
        if ($this->linked === []) {
            return;
        }
        if (in_array($this->nameKey, $this->linked, strict: true)) {
            $claims->where('name_key', $this->nameKey);

            return;
        }

        $claims->where(fn (Builder $outside) => $outside->whereNull('name_key')->orWhereNotIn('name_key', $this->linked));
    }

    public function isScoped(): bool
    {
        return $this->linked !== [];
    }
}
