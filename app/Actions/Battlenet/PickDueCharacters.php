<?php

namespace App\Actions\Battlenet;

use App\Models\BnetCharacter;
use App\Models\BnetGuildMember;
use App\Models\CharacterClaim;
use App\Support\Battlenet\Cadence;
use App\Support\Battlenet\DueRules;
use App\Support\Battlenet\PickedRead;
use App\Support\Battlenet\Priority;
use App\Support\Battlenet\Section;
use App\Support\Battlenet\Subject;
use App\Support\HiddenPlayers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class PickDueCharacters
{
    public function __construct(private readonly DueRules $rules) {}

    /**
     * The characters whose read is due, up to `$limit` of them and as many as `$budget` requests fit, each read costed
     * by `DueRules::readCost`. They come in four classes (`Priority`), each read in `next_at` order from its own index
     * range until the limit or the budget is filled: a name claimed and not hidden, an Uploader, a member of a guild
     * that has an Uploader member, any other. A name whose player hid it is never picked. A row that no longer fits
     * the budget ends the pick, so a costly read at the head is not passed over for cheaper ones. A picked row is held
     * for an hour, so the next pick does not take it again while its job waits; its job sets the real time.
     *
     * @return array<int, PickedRead> the tier and cost of each picked id
     */
    public function handle(int $limit, int $budget): array
    {
        return DB::transaction(function () use ($limit, $budget): array {
            $picked = [];
            $spent = 0;
            foreach (Priority::cases() as $priority) {
                $room = min($limit - count($picked), intdiv($budget - $spent, $this->rules->readCost()));
                if ($room < 1) {
                    break;
                }
                $taken = [];
                $full = false;
                foreach ($this->due($priority)->limit($room)->lock('for update skip locked')->get() as $row) {
                    $cost = $this->rules->readCost($this->rules->readsAllSections($row->sections_login_at, (int) $row->getAttribute('current_sections')));
                    if ($spent + $cost > $budget) {
                        $full = true;

                        break;
                    }
                    $spent += $cost;
                    $taken[$row->id] = new PickedRead($row->tier, $cost);
                }
                if ($taken !== []) {
                    BnetCharacter::query()->whereIn('id', array_keys($taken))->update(['next_at' => $this->rules->heldUntil()]);
                }
                $picked += $taken;
                if ($full) {
                    break;
                }
            }

            return $picked;
        });
    }

    /** @return Builder<BnetCharacter> */
    private function due(Priority $priority): Builder
    {
        $current = fn (Builder $sections): Builder => $sections->where(fn (Builder $either): Builder => $either
            ->whereIn('section', array_map(fn (Section $section): int => $section->value, Section::withCadence(Cadence::Login)))
            ->orWhere('fetched_at', '>=', $this->rules->weeklyCutoff()));
        $query = BnetCharacter::query()
            ->select(['id', 'tier', 'sections_login_at'])
            ->withCount(['sections as current_sections' => $current])
            ->where('next_at', '<=', now())
            ->whereNotIn('name_key', HiddenPlayers::keysQuery())
            ->orderBy('next_at');

        return match ($priority) {
            Priority::Claimed => $query->whereIn('name_key', CharacterClaim::query()->where('hidden', false)->select('name_key')),
            Priority::Uploader => $query->where('tier', Subject::Uploader->value),
            Priority::Guildmate => $query->whereIn('name_key', $this->guildmates()),
            Priority::Other => $query,
        };
    }

    /**
     * The names in a guild that has an Uploader member, in the guild's region.
     *
     * @return Builder<BnetGuildMember>
     */
    private function guildmates(): Builder
    {
        $guilds = BnetGuildMember::query()
            ->select('bnet_guild_members.guild_id')
            ->join('bnet_guilds', 'bnet_guilds.id', '=', 'bnet_guild_members.guild_id')
            ->join('bnet_characters as uploaders', fn ($join) => $join
                ->on('uploaders.name_key', '=', 'bnet_guild_members.name_key')
                ->on('uploaders.region', '=', 'bnet_guilds.region'))
            ->where('uploaders.tier', Subject::Uploader->value);

        return BnetGuildMember::query()->select('name_key')->whereIn('guild_id', $guilds);
    }
}
