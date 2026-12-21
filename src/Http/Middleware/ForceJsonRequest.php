<?php

namespace Biin2013\LaravelApi\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Marks requests handled by the `api` middleware group as JSON requests.
 *
 * Laravel's Authenticate middleware decides whether to build a redirect at
 * the moment it throws the authentication exception:
 *
 *     $request->expectsJson() ? null : $this->redirectTo($request)
 *
 * If the request is not marked as expecting JSON, `redirectTo()` runs and a
 * host app configured with `redirectGuestsTo('login')` but without that route
 * will throw `RouteNotFoundException` *before* the AuthenticationException is
 * ever created — turning a 401 into a 500. Forcing JSON negotiation here at
 * the top of the api group prevents the redirect path from being resolved.
 *
 * The response encoder is driven by `api.format`, not by the Accept header,
 * so forcing JSON negotiation does not change how envelopes are encoded.
 */
class ForceJsonRequest
{
    public function handle(Request $request, Closure $next): mixed
    {
        if (! $request->expectsJson()) {
            $request->headers->set('Accept', 'application/json');
        }

        return $next($request);
    }
}
