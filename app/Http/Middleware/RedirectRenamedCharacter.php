<?php

namespace App\Http\Middleware;

use App\Actions\Public\ResolveFormerNames;
use App\Models\Character;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * An address with the name a character held before a rename answers 301 to the same address with its current name,
 * when no character holds the old name and the viewer may see the renamed one. Every other answer, including the 404 of
 * a private character, stays as the route made it, so a redirect never tells a visitor that a private character exists.
 */
class RedirectRenamedCharacter
{
    public function __construct(private readonly ResolveFormerNames $former) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $route = $request->route();
        $name = $route instanceof Route ? $route->parameter('name') : null;
        if ($response->getStatusCode() !== Response::HTTP_NOT_FOUND || ! is_string($name)) {
            return $response;
        }

        $current = $this->former->handle([$name])[Character::keyFor($name)] ?? null;
        if ($current === null || ! $current->visibleTo($this->viewer($request))) {
            return $response;
        }

        $segments = explode('/', trim($request->getPathInfo(), '/'));
        $at = array_search('{name}', explode('/', $route->uri()), true);
        if (! is_int($at) || ! isset($segments[$at])) {
            return $response;
        }
        $segments[$at] = rawurlencode($current->name);
        $query = $request->getQueryString();

        return redirect('/'.implode('/', $segments).($query === null ? '' : '?'.$query), Response::HTTP_MOVED_PERMANENTLY)
            ->header('Cache-Control', ($current->is_public ? 'public' : 'private').', max-age=86400');
    }

    private function viewer(Request $request): ?int
    {
        $user = $request->query('as') === 'visitor' ? null : $request->user();

        return $user === null ? null : (int) $user->getAuthIdentifier();
    }
}
