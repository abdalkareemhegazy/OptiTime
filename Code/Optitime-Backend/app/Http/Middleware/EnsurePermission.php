<?php

namespace App\Http\Middleware;

use App\Exceptions\BusinessRuleException;
use App\Services\AuditLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `permission:code` lets through whoever holds that permission;
 * `permission:first,second` whoever holds any one of them (the same screen
 * reached by two jobs, such as finding a free room to book it for oneself or
 * to reserve it for the institution).
 */
class EnsurePermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();
        if (! $user) {
            throw BusinessRuleException::of('AUTH_UNAUTHENTICATED', 401);
        }
        // Deactivating an account takes effect at once, even while it holds a token.
        if (! $user->statusEnum()->allowsAccess()) {
            // Somebody still holding a token for a closed account is worth a
            // line in the trail, which only ever recorded successful work.
            AuditLogger::record(
                action: 'access.blocked',
                user: $user,
                request: $request,
                payload: $this->attempt($request, $permissions),
            );
            throw BusinessRuleException::of('AUTH_ACCOUNT_INACTIVE', 403);
        }
        // Granted by any role the account holds right now, whichever reach.
        foreach ($permissions as $permission) {
            if ($user->canPermission($permission)) {
                return $next($request);
            }
        }
        AuditLogger::record(
            action: 'access.denied',
            user: $user,
            request: $request,
            payload: $this->attempt($request, $permissions),
        );
        // The missing permission is named so the forbidden page can say
        // what would have been needed (the first, when any of several would do).
        throw BusinessRuleException::of('GEN_FORBIDDEN', 403, details: array_filter([
            'permission' => $permissions[0] ?? '',
            'any_of' => count($permissions) > 1 ? $permissions : null,
        ]));
    }

    /**
     * What was being reached for, so the entry says more than "forbidden".
     *
     * @param  list<string>  $permissions
     * @return array<string, string>
     */
    private function attempt(Request $request, array $permissions): array
    {
        return [
            'permission' => implode(' | ', $permissions),
            'method' => $request->method(),
            'path' => '/'.$request->path(),
        ];
    }
}
