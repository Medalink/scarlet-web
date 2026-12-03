<?php

namespace App\Support\Battlenet;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\StreamInterface;
use SplFileObject;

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

    /**
     * Streams a 200 answer to `$sinkPath` without holding it in memory, for a body too large to decode whole (an
     * auction house). An answer over `auction_max_bytes` is refused. The sink is left in place whatever the outcome,
     * for the caller to remove; an `Ok` result carries the Last-Modified of the answer and no JSON. Each request waits
     * at most `stream_timeout` seconds and never past `$deadline` (a Unix time): with no time left the result is
     * `Transient`, so a caller with a deadline can promise to end by it.
     */
    public function stream(Space $space, string $path, string $sinkPath, ?string $ifModifiedSince = null, ?float $deadline = null): Result
    {
        if (! $this->enabled()) {
            return Result::of(Outcome::Refused);
        }
        $wait = $this->pacer->admit();
        if ($wait !== null) {
            return Result::of(Outcome::Transient, $wait);
        }

        try {
            $timeout = $this->timeout($deadline);
            if ($timeout === null) {
                return Result::of(Outcome::Transient, (int) config('scarlet.battlenet.default_retry_after'));
            }
            $response = $this->send($space, $path, $ifModifiedSince, ['sink' => $sinkPath, 'timeout' => $timeout]);
            if ($response?->status() === 401) {
                $this->tokens->forget();
                $timeout = $this->timeout($deadline);
                if ($timeout === null) {
                    return Result::of(Outcome::Transient, (int) config('scarlet.battlenet.default_retry_after'));
                }
                $response = $this->send($space, $path, $ifModifiedSince, ['sink' => $sinkPath, 'timeout' => $timeout]);
            }
        } catch (ConnectionException|LockTimeoutException) {
            return Result::of(Outcome::Transient, (int) config('scarlet.battlenet.default_retry_after'));
        }
        if ($response?->status() !== 200) {
            return $this->result($response);
        }
        $size = filesize($sinkPath);
        if ($size === false || $size === 0 || $size > (int) config('scarlet.battlenet.auction_max_bytes')) {
            return Result::of(Outcome::Refused);
        }

        return new Result(Outcome::Ok, lastModified: $response->header('Last-Modified') ?: null);
    }

    /** The seconds one streamed request may take: `stream_timeout`, cut to the time left before `$deadline`; null when under a second is left. */
    private function timeout(?float $deadline): ?int
    {
        $timeout = (int) config('scarlet.battlenet.stream_timeout');
        if ($deadline === null) {
            return $timeout;
        }
        $left = (int) floor($deadline - microtime(true));

        return $left < 1 ? null : min($timeout, $left);
    }

    /**
     * Streams one image to `$sinkPath`: a png or a jpeg whose bytes say what its Content-Type says and which stays
     * within `render_max_bytes`. The sink is left in place whatever the outcome, for the caller to remove.
     */
    public function download(string $url, string $sinkPath): Result
    {
        if (! $this->enabled() || ! str_starts_with($url, rtrim((string) config('scarlet.battlenet.render_origin'), '/').'/')) {
            return Result::of(Outcome::Refused);
        }
        $wait = $this->pacer->admit();
        if ($wait !== null) {
            return Result::of(Outcome::Transient, $wait);
        }

        try {
            $response = Http::withUserAgent((string) config('scarlet.battlenet.user_agent'))
                ->timeout((int) config('scarlet.battlenet.timeout'))
                ->withOptions(['stream' => true])
                ->get($url);
            $slowdown = $this->slowdown($response);
            if ($slowdown !== null || $response->status() !== 200) {
                return $slowdown ?? Result::of($response->status() === 404 ? Outcome::Missing : Outcome::Refused);
            }
            $type = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));
            $max = (int) config('scarlet.battlenet.render_max_bytes');
            if (Render::extension($type) === null || (int) $response->header('Content-Length') > $max) {
                return Result::of(Outcome::Refused);
            }
            $size = $this->write($response->toPsrResponse()->getBody(), $sinkPath, $max);
        } catch (ConnectionException|\RuntimeException) {
            return Result::of(Outcome::Transient, (int) config('scarlet.battlenet.default_retry_after'));
        }

        return $size > 0 && $this->looksLike($type, $sinkPath) ? new Result(Outcome::Ok, contentType: $type) : Result::of(Outcome::Refused);
    }

    private function write(StreamInterface $body, string $sinkPath, int $max): int
    {
        $sink = new SplFileObject($sinkPath, 'wb');
        $size = 0;
        while (! $body->eof() && $size <= $max) {
            $chunk = $body->read(65536);
            $size += strlen($chunk);
            $sink->fwrite($chunk);
        }

        return $size > $max ? 0 : $size;
    }

    private function looksLike(string $type, string $path): bool
    {
        $head = (string) file_get_contents($path, length: 8);

        return $type === 'image/png' ? str_starts_with($head, "\x89PNG\r\n\x1a\n") : str_starts_with($head, "\xFF\xD8\xFF");
    }

    /** @param  array<string, mixed>  $options  Guzzle options for this request */
    private function send(Space $space, string $path, ?string $ifModifiedSince, array $options = []): ?Response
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
            ->timeout((int) config('scarlet.battlenet.timeout'))
            ->withOptions($options);
        if ($ifModifiedSince !== null) {
            $request = $request->withHeaders(['If-Modified-Since' => $ifModifiedSince]);
        }
        $base = str_replace('{region}', $region, (string) config('scarlet.battlenet.api_url'));
        $this->pacer->record();

        return $request->get(rtrim($base, '/').'/'.ltrim($path, '/'), ['locale' => config('scarlet.battlenet.locale')]);
    }

    private function result(?Response $response): Result
    {
        if ($response === null) {
            $this->pacer->pause((int) config('scarlet.battlenet.auth_pause_seconds'));

            return Result::of(Outcome::Refused);
        }
        $status = $response->status();
        $slowdown = $this->slowdown($response);
        if ($slowdown !== null) {
            return $slowdown;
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

    private function slowdown(Response $response): ?Result
    {
        $status = $response->status();
        if ($status === 429) {
            $retry = (int) ($response->header('Retry-After') ?: config('scarlet.battlenet.default_retry_after'));
            $this->pacer->pause($retry);

            return Result::of(Outcome::Transient, $retry);
        }

        return $status >= 500 ? Result::of(Outcome::Transient, (int) config('scarlet.battlenet.default_retry_after')) : null;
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
