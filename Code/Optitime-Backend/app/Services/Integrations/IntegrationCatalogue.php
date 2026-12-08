<?php

namespace App\Services\Integrations;

use App\Models\Integration;
use Illuminate\Support\Facades\Mail;

/**
 * The systems this one can be told to talk to, and what each needs to know.
 *
 * Only these exist: a screen that let somebody invent an integration key would
 * be a screen that stores settings nothing reads. Each field says whether it
 * holds a secret, because a secret is never sent back to the screen — the
 * screen is told that it is set, not what it is.
 */
final class IntegrationCatalogue
{
    /**
     * @var array<string, array{drivers: list<string>, fields: array<string, array{secret: bool, required: bool}>}>
     */
    private const KINDS = [
        // How the system sends e-mail. The one integration that can be given a
        // real test here, because the server is reachable from this machine.
        'mail' => [
            'drivers' => ['smtp', 'log'],
            'fields' => [
                'host' => ['secret' => false, 'required' => true],
                'port' => ['secret' => false, 'required' => true],
                'username' => ['secret' => false, 'required' => false],
                'password' => ['secret' => true, 'required' => false],
                'encryption' => ['secret' => false, 'required' => false],
                'from_address' => ['secret' => false, 'required' => true],
                'from_name' => ['secret' => false, 'required' => false],
            ],
        ],
        'sms' => [
            'drivers' => ['http'],
            'fields' => [
                'endpoint' => ['secret' => false, 'required' => true],
                'sender' => ['secret' => false, 'required' => false],
                'token' => ['secret' => true, 'required' => true],
            ],
        ],
        // The readers at the doors, which push attendance in with an API key.
        'biometric' => [
            'drivers' => ['push'],
            'fields' => [
                'device_ids' => ['secret' => false, 'required' => false],
                'shared_secret' => ['secret' => true, 'required' => false],
            ],
        ],
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::KINDS);
    }

    public static function isKnown(string $key): bool
    {
        return isset(self::KINDS[$key]);
    }

    /** @return array<string, array{drivers: list<string>, fields: array<string, array{secret: bool, required: bool}>}> */
    public static function all(): array
    {
        return self::KINDS;
    }

    public static function allowsDriver(string $key, string $driver): bool
    {
        return in_array($driver, self::KINDS[$key]['drivers'] ?? [], true);
    }

    /**
     * The settings as the screen may see them: a secret is shown as set or
     * not, never as itself.
     *
     * @return array<string, mixed>
     */
    public static function maskConfig(string $key, array $config): array
    {
        $out = [];
        foreach (self::KINDS[$key]['fields'] ?? [] as $field => $shape) {
            $value = $config[$field] ?? null;
            $out[$field] = $shape['secret']
                ? ['is_set' => is_string($value) ? trim($value) !== '' : $value !== null]
                : $value;
        }

        return $out;
    }

    /**
     * What to store, given what the screen sent.
     *
     * A secret left untouched on the screen arrives as null, and keeping the
     * old one is the only reasonable reading: the alternative is that opening
     * a screen and saving it wipes the mail password.
     *
     * @param  array<string, mixed>  $given
     * @param  array<string, mixed>  $existing
     * @return array{config: array<string, mixed>, missing: list<string>}
     */
    public static function mergeConfig(string $key, array $given, array $existing): array
    {
        $config = [];
        $missing = [];

        foreach (self::KINDS[$key]['fields'] ?? [] as $field => $shape) {
            $value = $given[$field] ?? null;
            if ($shape['secret'] && ($value === null || $value === '')) {
                $value = $existing[$field] ?? null;
            }
            if (is_string($value)) {
                $value = trim($value);
            }
            if ($value === null || $value === '') {
                if ($shape['required']) {
                    $missing[] = $field;
                }

                continue;
            }
            $config[$field] = $value;
        }

        return ['config' => $config, 'missing' => $missing];
    }

    /**
     * Tries the connection and says plainly what happened.
     *
     * Only mail can really be tried from here; for the others the settings are
     * checked for completeness and the answer says so rather than reporting a
     * success nobody verified.
     *
     * @return array{result: string, message: string}
     */
    public static function test(Integration $integration): array
    {
        $config = $integration->config();
        $merged = self::mergeConfig($integration->key, $config, $config);
        if ($merged['missing'] !== []) {
            return [
                'result' => 'failed',
                'message' => 'Missing settings: '.implode(', ', $merged['missing']),
            ];
        }

        return match ($integration->key) {
            'mail' => self::testMail($integration, $config),
            default => [
                'result' => 'unverified',
                'message' => 'The settings are complete. This kind cannot be tried from here yet.',
            ],
        };
    }

    /** @param  array<string, mixed>  $config */
    private static function testMail(Integration $integration, array $config): array
    {
        if ($integration->driver === 'log') {
            return ['result' => 'ok', 'message' => 'Mail is written to the log; nothing is sent.'];
        }

        try {
            // Opening the connection is the test: it proves the host, the port
            // and the credentials without sending anybody an e-mail.
            $transport = Mail::build([
                'transport' => 'smtp',
                'host' => (string) ($config['host'] ?? ''),
                'port' => (int) ($config['port'] ?? 0),
                'encryption' => $config['encryption'] ?? null,
                'username' => $config['username'] ?? null,
                'password' => $config['password'] ?? null,
                'timeout' => 10,
            ]);
            $transport->getSymfonyTransport()->start();

            return ['result' => 'ok', 'message' => 'The mail server answered.'];
        } catch (\Throwable $error) {
            return [
                'result' => 'failed',
                // The server's own words: whoever is fixing this needs them,
                // and this screen is only ever open to an administrator.
                'message' => trim($error->getMessage()) ?: 'The mail server did not answer.',
            ];
        }
    }
}
