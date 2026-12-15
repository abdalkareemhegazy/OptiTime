<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Has anything changed since?" Every answer read from the API carries a mark
 * of what it says (`ETag`). A screen that already has an answer sends its mark
 * back (`If-None-Match`) and is told `304`, with nothing to carry, unless the
 * answer would now be another one. A long one is carried packed.
 */
class AnswerIfChanged
{
    /** Shorter than this, packing an answer takes longer than it saves. */
    private const WORTH_PACKING = 32 * 1024;

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($response instanceof JsonResponse && $request->isMethodCacheable() && $response->getStatusCode() === 200) {
            $body = (string) $response->getContent();
            $response->setEtag(hash('xxh128', $body));
            if (! $response->isNotModified($request) && strlen($body) > self::WORTH_PACKING && in_array('gzip', $request->getEncodings(), true)) {
                $response->setContent(gzencode($body, 1));
                $response->headers->set('Content-Encoding', 'gzip');
            }
        }

        return $response;
    }
}
