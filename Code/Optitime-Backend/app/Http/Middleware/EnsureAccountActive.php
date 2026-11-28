<?php

namespace App\Http\Middleware;

use App\Exceptions\BusinessRuleException;
use App\Services\AuditLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Switching an account off takes effect at once, even while it holds a token.
 *
 * This used to be checked only by the permission middleware, so the routes
 * without a permission (`/auth/me`, sign-out, the device list) kept answering
 * a deactivated account as if nothing had happened.
 */
class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && ! $user->statusEnum()->allowsAccess()) {
            // Somebody still holding a token for a closed account is worth a
            // line in the trail, which only ever recorded successful work.
            AuditLogger::record(
                action: 'access.blocked',
                user: $user,
                request: $request,
                payload: ['method' => $request->method(), 'path' => '/'.$request->path()],
            );

            throw BusinessRuleException::of('AUTH_ACCOUNT_INACTIVE', 403);
        }

        return $next($request);
    }
}
