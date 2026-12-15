<?php

namespace App\Http\Middleware;

use App\Support\Database\TableWatch;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps a finished answer for the person who asked, and gives it again until
 * something it was read from changes: `->middleware('remember')` on a route
 * whose answer takes work and follows from the data alone. One that also
 * depends on the time of day says for how many minutes it holds
 * (`remember:1`). The last middleware of its route, so whoever may not ask is
 * still refused.
 */
class RememberAnswer
{
    public function __construct(private readonly TableWatch $watch) {}

    public function handle(Request $request, Closure $next, int $minutes = 30): Response
    {
        if (! $request->isMethodCacheable()) {
            return $next($request);
        }

        $name = 'answer.'.hash('xxh128', implode('|', [
            $request->user()?->getAuthIdentifier(),
            app()->getLocale(),
            now()->toDateString(),
            $request->fullUrl(),
        ]));
        $made = null;
        $body = $this->watch->kept($name, $minutes, function () use ($next, $request, &$made): ?string {
            $made = $next($request);

            return $made instanceof JsonResponse && $made->getStatusCode() === 200 ? $made->getContent() : null;
        });

        return $made ?? JsonResponse::fromJsonString($body);
    }
}
