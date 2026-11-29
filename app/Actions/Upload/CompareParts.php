<?php

namespace App\Actions\Upload;

use App\Models\Character;
use App\Models\Install;
use App\Support\ClaimScope;
use App\Support\Exceptions\ApiException;
use App\Support\GroupRefusals;
use App\Support\PartDigest;
use App\Support\SharingGroups;

class CompareParts
{
    public function __construct(
        private readonly ClaimCharacter $claim,
        private readonly GroupRefusals $refusals,
        private readonly SharingGroups $groups,
    ) {}

    /**
     * Step 1 of the upload protocol: does the server hold exactly the parts the app holds for this
     * character in the groups that are on? Compared by count and by the XOR of the part ids, over the
     * parts this install listed (another install of the character may hold others). Where the character has linked
     * former names, only the claims the name sent owns count (ClaimScope).
     *
     * @param  list<string>  $groups
     * @return array{match: bool, count: int, digest: string}
     */
    public function handle(Install $install, string $character, array $groups, int $count, string $digest): array
    {
        foreach ($groups as $group) {
            if (! $this->groups->has($group)) {
                throw ApiException::unknownGroup($group);
            }
        }
        $refused = $this->refusals->among($install, $groups);
        if ($refused !== []) {
            throw ApiException::groupRefused($refused);
        }

        $held = $this->claim->handle($install, $character, create: false);
        if ($held === null) {
            return ['match' => $count === 0 && $digest === PartDigest::EMPTY, 'count' => 0, 'digest' => PartDigest::EMPTY];
        }

        $server = PartDigest::of($install, $held->id, $groups, ClaimScope::of($held->id, Character::keyFor($character)));

        return ['match' => $server['count'] === $count && $server['digest'] === $digest] + $server;
    }
}
