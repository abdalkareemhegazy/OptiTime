<?php

namespace App\Http\Middleware;

use App\Exceptions\BusinessRuleException;
use App\Services\AuditLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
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
                payload: $this->attempt($request, $permission),
            );
            throw BusinessRuleException::of('AUTH_ACCOUNT_INACTIVE', 403);
        }
        // Granted by any role the account holds right now, whichever reach.
        if (! $user->canPermission($permission)) {
            AuditLogger::record(
                action: 'access.denied',
                user: $user,
                request: $request,
                payload: $this->attempt($request, $permission),
            );
            // The missing permission is named so the forbidden page can say
            // what would have been needed.
            throw BusinessRuleException::of('GEN_FORBIDDEN', 403, details: ['permission' => $permission]);
        }

        return $next($request);
    }

    /**
     * What was being reached for, so the entry says more than "forbidden".
     *
     * @return array<string, string>
     */
    private function attempt(Request $request, string $permission): array
    {
        return [
            'permission' => $permission,
            'method' => $request->method(),
            'path' => '/'.$request->path(),
        ];
    }
}
