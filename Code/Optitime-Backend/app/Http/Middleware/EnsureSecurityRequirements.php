<?php

namespace App\Http\Middleware;

use App\Exceptions\BusinessRuleException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Holds an account at the door until it has done what its security requires.
 *
 * An account told to change its password (a new account, or one an
 * administrator reset) reaches nothing but the password change until it has;
 * an account whose role requires two-factor sign-in reaches nothing but the
 * two-factor setup until it has turned it on. Signing out, reading who you
 * are and the steps that lift the hold always stay open.
 */
class EnsureSecurityRequirements
{
    /** Routes that stay reachable while a hold is in place. */
    private const ALWAYS_OPEN = [
        'auth.me',
        'auth.logout',
        'auth.logout_all',
        'auth.change_password',
        'auth.sessions',
        'auth.sessions.destroy',
        'auth.two_factor.setup',
        'auth.two_factor.confirm',
        'auth.impersonate.stop',
        'me.preferences',
        'me.preferences.update',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || $request->routeIs(...self::ALWAYS_OPEN)) {
            return $next($request);
        }

        // An administrator signed in as somebody else sees what that person
        // sees, and is not stopped by that person's pending password change.
        $token = $user->currentAccessToken();
        $impersonating = is_object($token) && isset($token->impersonator_id) && $token->impersonator_id;

        if ($user->must_change_password && ! $impersonating) {
            throw BusinessRuleException::of('AUTH_PASSWORD_CHANGE_REQUIRED', 403);
        }

        if (! $impersonating && ! $user->hasTwoFactorEnabled() && $user->requiresTwoFactor()) {
            throw BusinessRuleException::of('AUTH_2FA_SETUP_REQUIRED', 403);
        }

        return $next($request);
    }
}
