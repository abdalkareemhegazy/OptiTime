<?php

namespace App\Http\Middleware;

use App\Services\System\SettingsService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers in the language the interface is showing.
 *
 * The API used to run in English only, so every validation and error message
 * reached the Arabic interface in English. The language comes from
 * `Accept-Language` (the interface always sends it), then the signed-in
 * account's saved preference, then the installation default.
 */
class SetLocale
{
    public const SUPPORTED = ['ar', 'en'];

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $this->fromHeader($request) ?? $this->fromAccount($request) ?? SettingsService::value('app.default_locale');
        app()->setLocale(in_array($locale, self::SUPPORTED, true) ? $locale : 'ar');

        $response = $next($request);
        $response->headers->set('Content-Language', app()->getLocale());

        return $response;
    }

    private function fromHeader(Request $request): ?string
    {
        $header = (string) $request->header('Accept-Language', '');
        if ($header === '') {
            return null;
        }

        foreach (explode(',', $header) as $part) {
            $tag = strtolower(trim(explode(';', $part)[0]));
            $primary = explode('-', $tag)[0];
            if (in_array($primary, self::SUPPORTED, true)) {
                return $primary;
            }
        }

        return null;
    }

    private function fromAccount(Request $request): ?string
    {
        if (! $request->bearerToken()) {
            return null;
        }

        $locale = $request->user('sanctum')?->locale;

        return is_string($locale) && in_array($locale, self::SUPPORTED, true) ? $locale : null;
    }
}
