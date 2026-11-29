<?php

namespace App\Actions\Upload;

use App\Jobs\IngestSession;
use App\Models\Character;
use App\Models\Install;
use App\Models\Part;
use App\Models\PartClaim;
use App\Support\ClaimScope;
use App\Support\Database\PartIds;
use App\Support\Exceptions\ApiException;
use App\Support\GroupRefusals;
use App\Support\Manifest;
use App\Support\PartClaims;
use App\Support\SessionWindow;
use App\Support\SharingGroups;
use App\Support\WantedParts;
use Illuminate\Support\Facades\DB;

class ReceiveManifest
{
    private const int IDS_PER_QUERY = 5000;

    public function __construct(
        private readonly ClaimCharacter $claim,
        private readonly GroupRefusals $refusals,
        private readonly SharingGroups $groups,
    ) {}

    /**
     * Step 2 of the upload protocol: answer with the part ids the server needs. A manifest whose GUID belongs to a
     * character this install may upload, under a name no other character holds, renames that character first
     * (ClaimCharacter); its parts stay where they are. The install claims the listed
     * parts the server already holds, and drops its claim on the parts in the groups that are on that the manifest no
     * longer lists; a part nobody claims any more is deleted. Parts another install of the character claims stay. Where
     * the character has linked former names, the install's claims are scoped to the name sent (ClaimScope): the
     * manifest of one name leaves the parts listed under another name of the character alone, and lists the parts it
     * now carries under its own name.
     * Parts of a group the app has switched off stay unless the app removed the group (DELETE /upload/groups/{key}).
     *
     * The answer lists the first `scarlet.upload.max_wanted_ids` of the ids the server lacks; `remaining` counts the
     * rest, which the next manifest of the install lists once these are stored.
     *
     * @return array{need: list<string>, remaining: int, present: int, removed: int}
     */
    public function handle(Install $install, Manifest $manifest): array
    {
        foreach ($manifest->groups as $group) {
            if (! $this->groups->has($group)) {
                throw ApiException::unknownGroup($group);
            }
        }
        foreach ($manifest->parts as $part) {
            if (! in_array($part['group'], $manifest->groups, strict: true)) {
                throw ApiException::invalidRequest('A part is in a group that is not on.', ['group' => [$part['group']]]);
            }
        }
        SessionWindow::assertContains($manifest->parts);
        $refused = $this->refusals->among($install, $manifest->groups);
        if ($refused !== []) {
            throw ApiException::groupRefused($refused);
        }

        $character = $this->claim->handle($install, $manifest->character, create: true, guid: $manifest->guid);
        if ($character === null) {
            throw ApiException::unknownCharacter($manifest->character);
        }

        $stored = array_flip(PartIds::held($character->id, $manifest->groups));
        $nameKey = Character::keyFor($manifest->character);
        $scope = ClaimScope::of($character->id, $nameKey);
        $claimed = array_flip(PartIds::held($character->id, $manifest->groups, $install, $scope));
        $tagged = $scope->isScoped() ? array_flip(PartIds::held($character->id, $manifest->groups, $install, ClaimScope::tagged($nameKey))) : $claimed;
        $need = array_values(array_filter(array_keys($manifest->parts), fn (string $id): bool => ! isset($stored[$id])));
        $asked = array_slice($need, 0, WantedParts::limit());
        WantedParts::remember($install->id, $character->id, $asked, $nameKey);

        $listed = array_values(array_filter(array_keys($manifest->parts), fn (string $id): bool => isset($stored[$id]) && ! isset($tagged[$id])));
        $dropped = array_values(array_filter(array_keys($claimed), fn (string $id): bool => ! isset($manifest->parts[$id])));
        [$removed, $sessions] = $this->settle($install, $character->id, $scope, $nameKey, $listed, $dropped);

        foreach ($sessions as $session) {
            IngestSession::dispatch($character->id, $session);
        }

        return ['need' => $asked, 'remaining' => count($need) - count($asked), 'present' => count($manifest->parts) - count($need), 'removed' => $removed];
    }

    /**
     * @param  string  $nameKey  the name the manifest carries, which tags the claims it makes
     * @param  list<string>  $listed  stored parts the install claims under that name from now on
     * @param  list<string>  $dropped  parts in the scope the install no longer lists
     * @return array{int, list<int>} the parts deleted and the sessions that lost a part
     */
    private function settle(Install $install, int $characterId, ClaimScope $scope, string $nameKey, array $listed, array $dropped): array
    {
        if ($listed === [] && $dropped === []) {
            return [0, []];
        }

        return DB::transaction(function () use ($install, $characterId, $scope, $nameKey, $listed, $dropped): array {
            PartClaims::add($install, $listed, $nameKey);

            $removed = 0;
            $sessions = [];
            foreach (array_chunk($dropped, self::IDS_PER_QUERY) as $chunk) {
                $found = PartIds::whereIn(Part::query()->where('character_id', $characterId), $chunk);
                $claims = PartClaim::query()->where('install_id', $install->id)->whereIn('part_id', (clone $found)->select('parts.id'));
                $scope->constrain($claims);
                $claims->delete();
                $unclaimed = $found->whereDoesntHave('claims');
                $sessions = [...$sessions, ...(clone $unclaimed)->distinct()->pluck('session_start')->map(fn ($s): int => (int) $s)->all()];
                $removed += $unclaimed->delete();
            }

            return [$removed, array_values(array_unique($sessions))];
        });
    }
}
