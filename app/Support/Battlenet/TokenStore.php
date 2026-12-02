<?php

namespace App\Support\Battlenet;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * The app token of the site's Battle.net client, kept until five minutes before it expires. One worker asks for a new
 * one while the others wait for it.
 */
final class TokenStore
{
    public static function key(): string
    {
        return 'battlenet:token';
    }

    public static function lockKey(): string
    {
        return 'battlenet:token-lock';
    }

    /**
     * @return string|null null when Blizzard would not hand one out
     *
     * @throws ConnectionException when Blizzard could not be reached
     */
    public function token(): ?string
    {
        $kept = Cache::get(self::key());
        if (is_string($kept)) {
            return $kept;
        }

        return Cache::lock(self::lockKey(), (int) config('scarlet.battlenet.timeout') + 5)->block(
            (int) config('scarlet.battlenet.timeout'),
            fn (): ?string => $this->kept() ?? $this->request(),
        );
    }

    public function forget(): void
    {
        Cache::forget(self::key());
    }

    private function kept(): ?string
    {
        $kept = Cache::get(self::key());

        return is_string($kept) ? $kept : null;
    }

    private function request(): ?string
    {
        $response = Http::withUserAgent((string) config('scarlet.battlenet.user_agent'))
            ->withBasicAuth((string) config('services.battlenet.client_id'), (string) config('services.battlenet.client_secret'))
            ->asForm()
            ->timeout((int) config('scarlet.battlenet.timeout'))
            ->post((string) config('scarlet.battlenet.oauth_url'), ['grant_type' => 'client_credentials']);
        $token = $response->json('access_token');
        $seconds = $response->json('expires_in');
        if (! $response->successful() || ! is_string($token) || $token === '' || ! is_int($seconds)) {
            return null;
        }
        Cache::put(self::key(), $token, max(60, $seconds - (int) config('scarlet.battlenet.token_margin_seconds')));

        return $token;
    }
}
