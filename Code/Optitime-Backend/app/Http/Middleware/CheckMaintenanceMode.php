<?php

namespace App\Http\Middleware;

use App\Exceptions\BusinessRuleException;
use App\Services\System\MaintenanceMode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Turns requests away while the system is closed for maintenance
 * (plan: `CheckMaintenanceMode`), with `GEN_MAINTENANCE` (503), the message
 * and the expected end in `details`, and `Retry-After` when the end is known.
 *
 * Signing in stays open (the sign-in itself refuses accounts that cannot work
 * through maintenance), as do the public status and health probes; accounts
 * that manage settings keep working throughout.
 */
class CheckMaintenanceMode
{
    /** Routes that answer during maintenance whoever asks. */
    private const OPEN_ROUTES = [
        'auth.login',
        'auth.two_factor.challenge',
        'auth.logout',
        'system.status',
        'health.live',
        'health.ready',
    ];

    public function __construct(private readonly MaintenanceMode $maintenance) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->maintenance->isActive()) {
            return $next($request);
        }

        if (in_array($request->route()?->getName(), self::OPEN_ROUTES, true)) {
            return $next($request);
        }

        if ($this->maintenance->canBypass($request->user('sanctum'))) {
            return $next($request);
        }

        $retryAfter = $this->maintenance->retryAfterSeconds();
        $state = $this->maintenance->state();

        throw BusinessRuleException::of(
            'GEN_MAINTENANCE',
            503,
            details: [
                'ends_at' => $state['ends_at'],
                'message_ar' => $state['message_ar'],
                'message_en' => $state['message_en'],
            ],
            headers: $retryAfter ? ['Retry-After' => (string) $retryAfter] : [],
        );
    }
}
