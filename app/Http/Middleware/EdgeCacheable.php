<?php

namespace App\Http\Middleware;

use App\Support\PackedAnswer;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * The public pages for a visitor who is not signed in: no session is kept, no cookie is set and the answer may be
 * cached at the edge for `scarlet.edge.page_seconds`. The same answer is also kept in the cache under a key that
 * keeps only the query parameters the pages read, so a junk parameter (`?x=1`) that bypasses the edge finds the
 * origin answer ready and runs no query. Past the edge seconds the kept answer is served for up to
 * `scarlet.rollups.read_stale_seconds` in all, and one request builds it again once its own answer is out, so a
 * burst of visitors on a stale answer costs one build instead of one per visitor; the hub answer and the rollup
 * reads keep themselves the same way. A request that carries a session or remember cookie, or an Authorization
 * header, goes the ordinary way and is never cached. Cloudflare bypasses its cache for the same cookies
 * (deploy/cloudflare.mjs). It must run before StartSession, which bootstrap/app.php arranges.
 */
class EdgeCacheable
{
    private const string REMEMBER_COOKIE_PREFIX = 'remember_web_';

    private const string CACHE_KEY = 'page-packed:';

    /** The query parameters any public page reads; every other parameter is dropped from the cache key. */
    private const array QUERY = ['a', 'after', 'as', 'b', 'before', 'channel', 'character', 'class', 'class_a', 'class_b', 'creature', 'cursor', 'dir', 'family', 'faction', 'feat', 'kind', 'layer', 'level', 'limit', 'marks', 'max', 'min', 'only', 'page', 'q', 'quality', 'rule', 'ruleset', 'scope', 'server', 'sessions', 'since', 'sort', 'source', 'tier', 'v', 'view', 'wing', 'zone'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! self::anonymous($request)) {
            return $next($request);
        }

        $key = self::CACHE_KEY.hash('xxh128', $request->getHost().' '.$request->getPathInfo().'?'.http_build_query(self::kept($request)));
        /** @var Response|null $rendered */
        $rendered = null;
        $kept = Cache::flexible(
            $key,
            [(int) config('scarlet.edge.page_seconds'), (int) config('scarlet.rollups.read_stale_seconds')],
            function () use ($request, $next, &$rendered): ?array {
                $rendered = self::render($request, $next);

                return self::cacheable($request, $rendered) ? self::packedAnswer($rendered) : null;
            },
        );

        $served = self::restored($kept, $request);

        return $served ?? $rendered ?? self::render($request, $next);
    }

    /**
     * The answer for this request: the session off, since a shared answer keeps no session of its own, and the
     * cookies a shared answer must not set removed.
     */
    private static function render(Request $request, Closure $next): Response
    {
        config(['session.driver' => 'array']);
        $response = $next($request);

        $path = (string) config('session.path');
        $domain = config('session.domain');
        $domain = is_string($domain) ? $domain : null;
        foreach ([(string) config('session.cookie'), 'XSRF-TOKEN'] as $name) {
            $response->headers->removeCookie($name, $path, $domain);
        }
        if (self::cacheable($request, $response)) {
            $seconds = (int) config('scarlet.edge.page_seconds');
            $stale = (int) config('scarlet.rollups.read_stale_seconds');
            $response->headers->set('Cache-Control', 'public, max-age=0, s-maxage='.$seconds.', stale-while-revalidate='.$stale);
        }

        return $response;
    }

    /** A plain GET whose answer is a 200 that set no cookie: the only answers the cache keeps. */
    private static function cacheable(Request $request, Response $response): bool
    {
        return $request->isMethod(Request::METHOD_GET) && $response->getStatusCode() === Response::HTTP_OK && $response->headers->getCookies() === [];
    }

    /**
     * The packed body (PackedAnswer, so an answer over its cap is not kept) and headers of an answer, which
     * serialise; the response object holds the view and its closures and does not.
     *
     * @return array{content: string, headers: array<string, list<string>>}|null
     */
    private static function packedAnswer(Response $response): ?array
    {
        $content = $response->getContent();
        $packed = is_string($content) ? PackedAnswer::pack($content) : null;
        if ($packed === null) {
            return null;
        }

        $headers = $response->headers->allPreserveCaseWithoutCookies();
        unset($headers['Date']);

        return ['content' => $packed, 'headers' => $headers];
    }

    /**
     * The answer `handle()` kept, or null when the cache holds none or one it cannot read. A client that accepts
     * gzip is sent the kept gzip bytes as they are; any other client is sent the body unpacked.
     */
    private static function restored(mixed $kept, Request $request): ?Response
    {
        $packed = is_array($kept) ? PackedAnswer::gzipped($kept['content'] ?? null) : null;
        if ($packed === null || ! is_array($kept['headers'] ?? null)) {
            return null;
        }
        $vary = [];
        $headers = [];
        foreach ($kept['headers'] as $name => $value) {
            $lower = strtolower((string) $name);
            if ($lower === 'vary') {
                $vary = [...$vary, ...array_map('trim', explode(',', implode(',', (array) $value)))];

                continue;
            }
            if ($lower !== 'content-length' && $lower !== 'content-encoding') {
                $headers[$name] = $value;
            }
        }
        $vary = array_values(array_filter($vary, fn (string $token): bool => $token !== '' && strcasecmp($token, 'Accept-Encoding') !== 0));
        $headers['Vary'] = implode(', ', [...$vary, 'Accept-Encoding']);
        if (self::acceptsGzip($request)) {
            return new HttpResponse($packed, Response::HTTP_OK, $headers + ['Content-Encoding' => 'gzip', 'Content-Length' => (string) strlen($packed)]);
        }
        $content = PackedAnswer::unpack($packed);

        return $content === null ? null : new HttpResponse($content, Response::HTTP_OK, $headers);
    }

    private static function acceptsGzip(Request $request): bool
    {
        return preg_match('/(?:^|[\s,])gzip(?!\s*;\s*q=0(?:\.0+)?\s*(?:,|$))/i', (string) $request->headers->get('Accept-Encoding')) === 1;
    }

    /**
     * The query parameters of the request that any public page reads, sorted so the key is stable.
     *
     * @return array<string, mixed>
     */
    private static function kept(Request $request): array
    {
        $query = array_intersect_key($request->query(), array_flip(self::QUERY));
        ksort($query);

        return $query;
    }

    /** A read from a visitor with no session, no remember cookie and no credentials. */
    public static function anonymous(Request $request): bool
    {
        if (! $request->isMethodSafe() || $request->headers->has('Authorization') || $request->cookies->has((string) config('session.cookie'))) {
            return false;
        }
        foreach (array_keys($request->cookies->all()) as $name) {
            if (str_starts_with((string) $name, self::REMEMBER_COOKIE_PREFIX)) {
                return false;
            }
        }

        return true;
    }
}
