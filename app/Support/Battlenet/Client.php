<?php

namespace App\Support\Battlenet;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Reads Blizzard's WoW Forever API with the site's app token. A request waits for its turn (`Pacer`), and an answer
 * becomes an `Outcome`: a refusal, a missing page, a slow-down and an outage are results, never exceptions.
 */
final class Client
{
    public function __construct(private readonly TokenStore $tokens, private readonly Pacer $pacer) {}

    /** False without a client id: no command reads the API. */
    public function enabled(): bool
    {
        return (string) config('services.battlenet.client_id') !== '';
    }

    public function region(): string
    {
        return (string) config('scarlet.battlenet.region');
    }

    public function get(Space $space, string $path, ?string $ifModifiedSince = null): Result
    {
        if (! $this->enabled()) {
            return Result::of(Outcome::Refused);
        }
        $wait = $this->pacer->admit();
        if ($wait !== null) {
            return Result::of(Outcome::Transient, $wait);
        }

        try {
            $response = $this->send($space, $path, $ifModifiedSince);
            if ($response?->status() === 401) {
                $this->tokens->forget();
                $response = $this->send($space, $path, $ifModifiedSince);
            }
        } catch (ConnectionException|LockTimeoutException) {
            return Result::of(Outcome::Transient, (int) config('scarlet.battlenet.default_retry_after'));
        }

        return $this->result($response);
    }

    private function send(Space $space, string $path, ?string $ifModifiedSince): ?Response
    {
        $token = $this->tokens->token();
        if ($token === null) {
            return null;
        }
        $region = $this->region();
        $request = Http::withUserAgent((string) config('scarlet.battlenet.user_agent'))
            ->withToken($token)
            ->withHeaders(['Battlenet-Namespace' => $space->header($region)])
            ->acceptJson()
            ->timeout((int) config('scarlet.battlenet.timeout'));
        if ($ifModifiedSince !== null) {
            $request = $request->withHeaders(['If-Modified-Since' => $ifModifiedSince]);
        }
        $base = str_replace('{region}', $region, (string) config('scarlet.battlenet.api_url'));

        return $request->get(rtrim($base, '/').'/'.ltrim($path, '/'), ['locale' => config('scarlet.battlenet.locale')]);
    }

    private function result(?Response $response): Result
    {
        if ($response === null) {
            $this->pacer->pause((int) config('scarlet.battlenet.auth_pause_seconds'));

            return Result::of(Outcome::Refused);
        }
        $status = $response->status();
        if ($status === 429) {
            $retry = (int) ($response->header('Retry-After') ?: config('scarlet.battlenet.default_retry_after'));
            $this->pacer->pause($retry);

            return Result::of(Outcome::Transient, $retry);
        }
        if ($status >= 500) {
            return Result::of(Outcome::Transient, (int) config('scarlet.battlenet.default_retry_after'));
        }
        if ($status === 401) {
            $this->pacer->pause((int) config('scarlet.battlenet.auth_pause_seconds'));
        }

        return match (true) {
            $status === 200 => $this->body($response),
            $status === 304 => Result::of(Outcome::NotModified),
            $status === 404 => Result::of(Outcome::Missing),
            default => Result::of(Outcome::Refused),
        };
    }

    private function body(Response $response): Result
    {
        $json = $response->json();
        if (! is_array($json) || array_is_list($json) && $json !== []) {
            return Result::of(Outcome::Refused);
        }

        return new Result(Outcome::Ok, $json, $response->header('Last-Modified') ?: null);
    }
}
