<?php

namespace App\Http\Middleware;

use App\Exceptions\BusinessRuleException;
use App\Services\Integrations\ApiKeyService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a system outside this one call in as itself.
 *
 * The key arrives in `X-Api-Key`, or as a bearer token — the readers at the
 * doors mostly speak one or the other and not both. Whatever is wrong with a
 * key, the answer is the same: saying which part failed would help somebody
 * probing for a working one.
 *
 * The route names the scope it needs, so a key made for attendance cannot read
 * timetables.
 */
class AuthenticateApiKey
{
    public function handle(Request $request, Closure $next, string $scope): Response
    {
        $given = $request->header('X-Api-Key');
        if (! $given) {
            $bearer = (string) $request->bearerToken();
            $given = str_starts_with($bearer, ApiKeyService::PREFIX) ? $bearer : null;
        }

        $key = ApiKeyService::resolve($given);
        if ($key === null
            || ! $key->allowsScope($scope)
            || ! $key->allowsAddress($request->ip())) {
            throw BusinessRuleException::of('AUTH_UNAUTHENTICATED', 401);
        }

        // Worth a write on every call: "when did this last speak to us" is the
        // first question asked when a device goes quiet.
        $key->forceFill(['last_used_at' => now()])->saveQuietly();
        $request->attributes->set('api_key', $key);

        return $next($request);
    }
}
