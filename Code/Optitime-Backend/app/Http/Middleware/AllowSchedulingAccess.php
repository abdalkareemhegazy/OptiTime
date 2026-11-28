<?php

namespace App\Http\Middleware;

use App\Exceptions\BusinessRuleException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Starting and following a timetable generation needs `schedule.generate`.
 *
 * This used to wave every request through when the application ran in the
 * `local` environment — which is how this installation runs — so any signed-in
 * account, a student's included, could queue a generation for the whole
 * institution. The permission now applies everywhere.
 */
class AllowSchedulingAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && $user->canPermission('schedule.generate')) {
            return $next($request);
        }

        throw BusinessRuleException::of('GEN_FORBIDDEN', 403, details: ['permission' => 'schedule.generate']);
    }
}
