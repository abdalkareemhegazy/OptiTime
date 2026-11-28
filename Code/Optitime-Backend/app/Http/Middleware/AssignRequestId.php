<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gives every request an id, and hands it back on the response.
 *
 * The audit trail has a request_id column that nothing ever filled, so the
 * page showed a dash for it. One save often writes several entries — a course
 * with its sections and its teachers — and without this they could not be told
 * apart from unrelated work happening at the same second.
 */
class AssignRequestId
{
    /** Where the id waits for AuditLogger to pick it up. */
    public const ATTRIBUTE = 'audit.request_id';

    public const HEADER = 'X-Request-Id';

    public function handle(Request $request, Closure $next): Response
    {
        $incoming = (string) $request->header(self::HEADER, '');
        // A caller may pass its own id so its logs and ours line up, as long as
        // it is short and plain; anything else gets one from here.
        $id = preg_match('/^[A-Za-z0-9._-]{8,120}$/', $incoming) === 1
            ? $incoming
            : (string) Str::uuid();

        $request->attributes->set(self::ATTRIBUTE, $id);

        $response = $next($request);
        $response->headers->set(self::HEADER, $id);

        return $response;
    }
}
