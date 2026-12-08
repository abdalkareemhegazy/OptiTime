<?php

namespace App\Services;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

final class FcmClient
{
    public const SENT = 'sent';

    /** The token is expired or unregistered; it should be removed. */
    public const INVALID = 'invalid';

    public const FAILED = 'failed';

    /** Firebase is not configured on this server. */
    public const DISABLED = 'disabled';

    private const TOKEN_CACHE_KEY = 'optitime.fcm.access_token';

    public function __construct(
        private Client $http = new Client
    ) {}

    public function isConfigured(): bool
    {
        $projectId = (string) config('services.firebase.project_id');
        $path = (string) config('services.firebase.service_account_path');

        return $projectId !== '' && $path !== '' && is_file($path);
    }

    /**
     * Sends a data-only web push. There is deliberately no `notification`
     * block: with one, Firebase auto-displays the message in the background
     * AND the service worker shows it again, so every push appeared twice.
     *
     * @param  array<string, mixed>  $data
     */
    public function send(string $token, array $data): string
    {
        if (! $this->isConfigured()) {
            return self::DISABLED;
        }

        $accessToken = $this->accessToken();
        if ($accessToken === null) {
            return self::FAILED;
        }

        $projectId = (string) config('services.firebase.project_id');
        $payload = [
            'message' => [
                'token' => $token,
                'data' => $this->normalizeData($data),
                'webpush' => [
                    'headers' => ['TTL' => '86400', 'Urgency' => 'high'],
                ],
            ],
        ];

        // Web push links must be absolute HTTPS URLs; relative app paths made
        // Firebase reject the whole message. Only send one when it is valid.
        $link = $this->absoluteLink((string) ($data['link'] ?? $data['route'] ?? ''));
        if ($link !== null) {
            $payload['message']['webpush']['fcm_options'] = ['link' => $link];
        }

        try {
            $this->http->post("https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send", [
                'headers' => [
                    'Authorization' => 'Bearer '.$accessToken,
                    'Content-Type' => 'application/json',
                ],
                'json' => $payload,
                'timeout' => 8,
            ]);

            return self::SENT;
        } catch (RequestException $e) {
            $status = $e->getResponse()?->getStatusCode();
            $body = (string) $e->getResponse()?->getBody();
            if ($status === 404 || str_contains($body, 'UNREGISTERED')) {
                return self::INVALID;
            }
            if ($status === 401) {
                Cache::forget(self::TOKEN_CACHE_KEY);
            }
            Log::warning('FCM send failed', ['status' => $status, 'message' => $e->getMessage()]);

            return self::FAILED;
        } catch (GuzzleException $e) {
            Log::warning('FCM send failed', ['message' => $e->getMessage()]);

            return self::FAILED;
        }
    }

    /**
     * Kept for existing callers; prefer send().
     */
    public function sendToToken(string $token, string $title, string $body, array $data = []): bool
    {
        return $this->send($token, ['title' => $title, 'body' => $body] + $data) === self::SENT;
    }

    /**
     * OAuth access tokens are valid for an hour. Caching one avoids a Google
     * sign-in round trip for every single push.
     */
    private function accessToken(): ?string
    {
        $cached = Cache::get(self::TOKEN_CACHE_KEY);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $token = $this->accessTokenFromServiceAccount((string) config('services.firebase.service_account_path'));
        if ($token !== null) {
            Cache::put(self::TOKEN_CACHE_KEY, $token, now()->addMinutes(50));
        }

        return $token;
    }

    private function absoluteLink(string $link): ?string
    {
        if (str_starts_with($link, 'https://')) {
            return $link;
        }
        $base = rtrim((string) config('app.frontend_url', ''), '/');
        if ($base !== '' && str_starts_with($base, 'https://') && str_starts_with($link, '/')) {
            return $base.$link;
        }

        return null;
    }

    private function accessTokenFromServiceAccount(string $path): ?string
    {
        $raw = @file_get_contents($path);
        if ($raw === false) {
            return null;
        }
        $creds = json_decode($raw, true);
        if (! is_array($creds)) {
            return null;
        }

        $clientEmail = (string) ($creds['client_email'] ?? '');
        $privateKey = (string) ($creds['private_key'] ?? '');
        $tokenUri = (string) ($creds['token_uri'] ?? 'https://oauth2.googleapis.com/token');
        if ($clientEmail === '' || $privateKey === '') {
            return null;
        }

        $now = time();
        $header = $this->base64UrlEncode(json_encode(['alg' => 'RS256', 'typ' => 'JWT']) ?: '{}');
        $claimSet = $this->base64UrlEncode(json_encode([
            'iss' => $clientEmail,
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => $tokenUri,
            'iat' => $now,
            'exp' => $now + 3600,
        ]) ?: '{}');

        $unsigned = $header.'.'.$claimSet;
        $signature = '';
        if (! openssl_sign($unsigned, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            return null;
        }
        $jwt = $unsigned.'.'.$this->base64UrlEncode($signature);

        try {
            $res = $this->http->post($tokenUri, [
                'form_params' => [
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion' => $jwt,
                ],
                'timeout' => 8,
            ]);
            $payload = json_decode((string) $res->getBody(), true);

            return is_array($payload) && isset($payload['access_token']) ? (string) $payload['access_token'] : null;
        } catch (GuzzleException) {
            return null;
        }
    }

    private function normalizeData(array $data): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            if ($v === null) {
                continue;
            }
            $out[(string) $k] = is_scalar($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE);
        }

        return $out;
    }

    private function base64UrlEncode(string $input): string
    {
        return rtrim(strtr(base64_encode($input), '+/', '-_'), '=');
    }
}
