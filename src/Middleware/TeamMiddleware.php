<?php

namespace Codesuab\Permission\Middleware;

use Closure;
use Codesuab\Permission\Support\TeamContext;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TeamMiddleware
{
    public function handle(Request $request, Closure $next, ?string $parameter = null): Response
    {
        if (! config('permission.teams.enabled', true)) {
            return $next($request);
        }

        $routeParameter = $parameter ?: config('permission.teams.route_parameter', 'team');
        $id = $request->route($routeParameter);
        $id = is_object($id) ? ($id->getKey() ?? null) : $id;

        if ($id === null || $id === '') {
            return $next($request);
        }

        $user = $request->user();
        if (! $user) {
            abort(401);
        }

        if (config('permission.teams.require_membership', true)
            && method_exists($user, 'teams')
            && ! $user->teams()->whereKey($id)->exists()) {
            abort(403, 'You are not a member of this team.');
        }

        $context = app(TeamContext::class);
        $previous = $context->id();
        $context->set($id);

        try {
            return $next($request);
        } finally {
            $context->set($previous);
        }
    }
}
