<?php

namespace App\Actions\Battlenet;

use App\Models\BnetCharacter;
use App\Models\BnetGuild;
use App\Models\BnetGuildMember;
use App\Support\Battlenet\Client;
use App\Support\Battlenet\DueRules;
use App\Support\Battlenet\GuildInfo;
use App\Support\Battlenet\Outcome;
use App\Support\Battlenet\Refusals;
use App\Support\Battlenet\Result;
use App\Support\Battlenet\RosterMember;
use App\Support\Battlenet\Space;
use App\Support\Battlenet\Subject;
use App\Support\HiddenPlayers;
use Illuminate\Support\Facades\DB;

class RefreshGuild
{
    private const int CHUNK = 500;

    public function __construct(private readonly Client $client, private readonly DueRules $rules, private readonly HiddenPlayers $hidden) {}

    /**
     * Reads one guild's roster, asking only for what changed since the last read, then the guild's own body when the
     * roster changed, and replaces the stored roster whole. The row says when it is read next.
     *
     * @return Outcome|null null when the guild is gone or the client is off
     */
    public function handle(int $id): ?Outcome
    {
        $guild = BnetGuild::query()->find($id);
        if ($guild === null || ! $this->client->enabled()) {
            return null;
        }
        $result = $this->client->get(Space::Profile, $this->path($guild).'/roster', $guild->last_modified);

        return match ($result->outcome) {
            Outcome::Ok => $this->read($guild, $result),
            Outcome::NotModified => $this->stored($guild),
            Outcome::Missing => $this->absent($guild),
            Outcome::Transient => $this->later($guild, $result),
            Outcome::Refused => $this->refused($guild),
        };
    }

    private function read(BnetGuild $guild, Result $roster): Outcome
    {
        $members = RosterMember::listFrom($roster->json ?? [], $guild->battlenet_id);
        if ($members === null) {
            Refusals::warn('guild roster');

            return $this->refused($guild);
        }
        $body = $this->client->get(Space::Profile, $this->path($guild));
        if ($body->outcome !== Outcome::Ok) {
            return match ($body->outcome) {
                Outcome::Missing => $this->absent($guild),
                Outcome::Transient => $this->later($guild, $body),
                default => $this->refused($guild),
            };
        }
        $info = GuildInfo::from($body->json ?? [], $guild->battlenet_id);
        if ($info === null) {
            Refusals::warn('guild');

            return $this->refused($guild);
        }
        $this->replace($guild, $info, $members, $roster->lastModified);

        return $this->stored($guild);
    }

    /** @param  list<RosterMember>  $members */
    private function replace(BnetGuild $guild, GuildInfo $info, array $members, ?string $lastModified): void
    {
        $now = now();
        $rows = array_map(fn (RosterMember $member): array => [
            'guild_id' => $guild->id,
            'name_key' => $member->nameKey,
            'name' => $member->name,
            'battlenet_id' => $member->battlenetId,
            'level' => $member->level,
            'class_id' => $member->classId,
            'race_id' => $member->raceId,
            'rank' => $member->rank,
        ], array_values(array_filter($members, fn (RosterMember $member): bool => ! $this->hidden->hides($member->name))));

        DB::transaction(function () use ($guild, $info, $rows, $now, $lastModified): void {
            $guild->fill([
                'slug' => $info->slug,
                'name' => $info->name,
                'faction' => $info->faction,
                'ruleset_id' => $info->rulesetId,
                'member_count' => $info->memberCount,
                'created_ts' => $info->createdAt,
                'last_modified' => $lastModified,
                'roster_at' => $now,
            ])->save();
            BnetGuildMember::query()->where('guild_id', $guild->id)->delete();
            foreach (array_chunk($rows, self::CHUNK) as $chunk) {
                BnetGuildMember::query()->upsert($chunk, ['guild_id', 'name_key'], ['name', 'battlenet_id', 'level', 'class_id', 'race_id', 'rank']);
                BnetGuildMember::query()
                    ->whereIn('name_key', array_column($chunk, 'name_key'))
                    ->where('guild_id', '<>', $guild->id)
                    ->whereIn('guild_id', BnetGuild::query()->where('region', $guild->region)->select('id'))
                    ->delete();
            }
        });
    }

    private function stored(BnetGuild $guild): Outcome
    {
        $guild->forceFill(['misses' => 0, 'checked_at' => now(), 'next_at' => $this->rules->afterGuildRead($this->hasUploader($guild))])->save();

        return Outcome::Ok;
    }

    private function absent(BnetGuild $guild): Outcome
    {
        $misses = $guild->misses + 1;
        if ($this->rules->dropsAfterMissing(Subject::Logged, $misses) && ! $this->hasUploader($guild)) {
            $guild->delete();

            return Outcome::Missing;
        }
        $guild->forceFill(['misses' => $misses, 'checked_at' => now(), 'next_at' => $this->rules->afterMissing($misses, null)])->save();

        return Outcome::Missing;
    }

    private function later(BnetGuild $guild, Result $result): Outcome
    {
        $guild->forceFill(['next_at' => $this->rules->afterTransient($result->retryAfter)])->save();

        return Outcome::Transient;
    }

    private function refused(BnetGuild $guild): Outcome
    {
        $guild->forceFill(['checked_at' => now(), 'next_at' => $this->rules->afterRefused()])->save();

        return Outcome::Refused;
    }

    private function hasUploader(BnetGuild $guild): bool
    {
        return BnetCharacter::query()
            ->where('region', $guild->region)
            ->where('tier', Subject::Uploader->value)
            ->whereIn('name_key', BnetGuildMember::query()->where('guild_id', $guild->id)->select('name_key'))
            ->exists();
    }

    private function path(BnetGuild $guild): string
    {
        return 'data/wow/guild/'.rawurlencode($guild->slug);
    }
}
