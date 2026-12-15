<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\Response;

/**
 * The plan's general budget: 120 requests a minute for each account, or for
 * each address nobody has signed in from. Every answer says what is left
 * (`X-RateLimit-Remaining`), a refusal when to try again (`Retry-After`).
 *
 * A minute's requests are counted by the length of a small file, a byte each.
 * The framework's limiter counts through the cache, whose files it locked, read
 * and wrote over several times for every request: that took longer than
 * answering most of them.
 */
class RequestBudget
{
    public const A_MINUTE = 120;

    public function handle(Request $request, Closure $next): Response
    {
        $now = now()->getTimestamp();
        $spent = $this->spend((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()), intdiv($now, 60));
        $headers = ['X-RateLimit-Limit' => self::A_MINUTE, 'X-RateLimit-Remaining' => max(0, self::A_MINUTE - $spent)];
        if ($spent > self::A_MINUTE) {
            throw new ThrottleRequestsException('Too Many Attempts.', headers: $headers + ['Retry-After' => 60 - $now % 60]);
        }

        $response = $next($request);
        $response->headers->add($headers);

        return $response;
    }

    /** Counts this one, and says how many the minute has had. */
    private function spend(string $who, int $minute): int
    {
        $folder = storage_path("framework/budget/{$minute}");
        $file = $folder.'/'.hash('xxh128', $who);
        if (@file_put_contents($file, '.', FILE_APPEND) === false) {
            $this->startMinute($folder, $minute);
            @file_put_contents($file, '.', FILE_APPEND);
        }
        clearstatcache(true, $file);

        return (int) @filesize($file);
    }

    /** A folder for the minute; whoever makes it throws the ones before it away. */
    private function startMinute(string $folder, int $minute): void
    {
        if (! @mkdir($folder, recursive: true)) {
            return;
        }
        foreach (glob(dirname($folder).'/*', GLOB_ONLYDIR) ?: [] as $old) {
            if ((int) basename($old) < $minute - 1) {
                // Whoever made the minute before may be at the same one still: it is gone either way.
                rescue(fn () => File::deleteDirectory($old), report: false);
            }
        }
    }
}
