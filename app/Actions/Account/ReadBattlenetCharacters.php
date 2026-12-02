<?php

namespace App\Actions\Account;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * The WoW Forever characters of the Battle.net account a token belongs to (docs/DESIGN.md, Claims with Battle.net): one read of
 * `/profile/user/wow` in `profile-forever-{region}`, the token used for that request alone. Only the list is read; the character
 * profiles and `protected_character` never are.
 */
class ReadBattlenetCharacters
{
    private const int TIMEOUT_SECONDS = 10;

    private const int NAME_LENGTH = 64;

    private const string CHINA_REGION = 'cn';

    private const string CHINA_HOST = 'https://gateway.battlenet.com.cn';

    /**
     * Null when Battle.net did not answer 200 with a `wow_accounts` list (no Forever license, an error, a timeout, a page that is not the answer), and an empty list for a 200 with no
     * character. A character without `id`, `name` or `surname` is skipped.
     *
     * @return list<array{battlenet_id: int, name: string, wow_account_id: int, profile: array<string, mixed>}>|null
     */
    public function handle(string $token): ?array
    {
        $region = strtolower((string) config('services.battlenet.region'));
        $host = $region === self::CHINA_REGION ? self::CHINA_HOST : "https://{$region}.api.blizzard.com";

        try {
            $response = Http::withToken($token)->withHeaders(['Battlenet-Namespace' => "profile-forever-{$region}"])
                ->acceptJson()->timeout(self::TIMEOUT_SECONDS)->get("{$host}/profile/user/wow", ['locale' => 'en_US']);
        } catch (ConnectionException) {
            return null;
        }
        if ($response->status() !== 200) {
            return null;
        }

        $accounts = $response->json('wow_accounts');
        if (! is_array($accounts)) {
            return null;
        }

        $out = [];
        foreach ($accounts as $account) {
            $characters = is_array($account) ? ($account['characters'] ?? null) : null;
            foreach (is_array($characters) ? $characters : [] as $entry) {
                $claim = is_array($entry) ? $this->entry($entry, is_array($account) ? $account['id'] ?? null : null) : null;
                if ($claim !== null) {
                    $out[] = $claim;
                }
            }
        }

        return $out;
    }

    /**
     * @param  array<mixed>  $entry
     * @return array{battlenet_id: int, name: string, wow_account_id: int, profile: array<string, mixed>}|null
     */
    private function entry(array $entry, mixed $account): ?array
    {
        $id = $entry['id'] ?? null;
        $name = $entry['name'] ?? null;
        $surname = $entry['surname'] ?? null;
        if (! is_int($id) || $id < 0 || ! is_string($name) || $name === '' || ! is_string($surname) || $surname === '') {
            return null;
        }
        $full = "{$name}-{$surname}";
        if (mb_strlen($full) > self::NAME_LENGTH) {
            return null;
        }

        /** @var array<string, mixed> $entry */
        return ['battlenet_id' => $id, 'name' => $full, 'wow_account_id' => is_int($account) ? $account : 0, 'profile' => $entry];
    }
}
