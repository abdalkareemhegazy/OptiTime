<?php

namespace App\Services\Identity;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Time-based one-time passwords (RFC 6238) and recovery codes.
 *
 * Written out here rather than pulled in as a package: the algorithm is an
 * HMAC over a 30-second counter, and every authenticator app (Google, Microsoft,
 * Authy, 1Password) speaks it. A code is accepted one step either side of now to
 * absorb clock drift, and never twice: the last step used is remembered per
 * account, so a code read over someone's shoulder cannot be replayed.
 */
final class TwoFactorService
{
    private const DIGITS = 6;

    private const PERIOD = 30;

    private const WINDOW = 1;

    private const ISSUER = 'OptiTime';

    private const BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public function generateSecret(): string
    {
        return $this->base32Encode(random_bytes(20));
    }

    /** The link an authenticator app reads from the QR code. */
    public function otpauthUri(User $user, string $secret): string
    {
        $label = rawurlencode(self::ISSUER.':'.$user->email);

        return 'otpauth://totp/'.$label.'?'.http_build_query([
            'secret' => $secret,
            'issuer' => self::ISSUER,
            'algorithm' => 'SHA1',
            'digits' => self::DIGITS,
            'period' => self::PERIOD,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** Whether the code is right for this secret right now (no replay check). */
    public function verify(string $secret, string $code): ?int
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';
        if (! preg_match('/^\d{'.self::DIGITS.'}$/', $code)) {
            return null;
        }

        $now = intdiv(time(), self::PERIOD);
        for ($offset = -self::WINDOW; $offset <= self::WINDOW; $offset++) {
            $step = $now + $offset;
            if (hash_equals($this->codeAt($secret, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    /** Checks a code against the account's confirmed secret and burns its step. */
    public function verifyForUser(User $user, string $code): bool
    {
        $secret = (string) $user->two_factor_secret;
        if ($secret === '') {
            return false;
        }

        $step = $this->verify($secret, $code);
        if ($step === null) {
            return false;
        }

        $key = 'two-factor:last-step:'.$user->id;
        $last = (int) Cache::get($key, -1);
        if ($step <= $last) {
            return false;
        }
        Cache::put($key, $step, now()->addMinutes(5));

        return true;
    }

    /**
     * Uses up one recovery code. Each works once; the rest are kept.
     */
    public function useRecoveryCode(User $user, string $code): bool
    {
        $wanted = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');
        if ($wanted === '') {
            return false;
        }

        $codes = (array) ($user->two_factor_recovery_codes ?? []);
        foreach ($codes as $index => $stored) {
            if (hash_equals(strtoupper(str_replace('-', '', (string) $stored)), $wanted)) {
                unset($codes[$index]);
                $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();

                return true;
            }
        }

        return false;
    }

    /** @return array<int, string> codes like `7K2QF-9XMWD` */
    public function generateRecoveryCodes(?int $count = null): array
    {
        $count ??= (int) config('optitime.security.recovery_codes', 8);
        $codes = [];
        while (count($codes) < $count) {
            $raw = strtoupper(Str::random(10));
            $raw = preg_replace('/[^A-Z0-9]/', '', $raw) ?? '';
            if (strlen($raw) < 10) {
                continue;
            }
            $codes[] = substr($raw, 0, 5).'-'.substr($raw, 5, 5);
        }

        return array_values(array_unique($codes));
    }

    public function codeAt(string $secret, int $step): string
    {
        $key = $this->base32Decode($secret);
        $counter = pack('N*', 0, $step);
        $hash = hash_hmac('sha1', $counter, $key, true);
        $offset = ord($hash[strlen($hash) - 1]) & 0x0F;
        $binary = ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF);

        return str_pad((string) ($binary % (10 ** self::DIGITS)), self::DIGITS, '0', STR_PAD_LEFT);
    }

    private function base32Encode(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }

        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::BASE32[bindec(str_pad($chunk, 5, '0', STR_PAD_RIGHT))];
        }

        return $out;
    }

    private function base32Decode(string $text): string
    {
        $text = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $text) ?? '');
        $bits = '';
        foreach (str_split($text) as $char) {
            $position = strpos(self::BASE32, $char);
            if ($position === false) {
                continue;
            }
            $bits .= str_pad(decbin($position), 5, '0', STR_PAD_LEFT);
        }

        $out = '';
        foreach (str_split($bits, 8) as $chunk) {
            if (strlen($chunk) === 8) {
                $out .= chr(bindec($chunk));
            }
        }

        return $out;
    }
}
