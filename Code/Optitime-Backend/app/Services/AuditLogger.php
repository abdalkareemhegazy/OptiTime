<?php

namespace App\Services;

use App\Http\Middleware\AssignRequestId;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Writes one entry of the audit trail.
 *
 * Every entry used to be filed under the module "api" with the event type
 * "info" and a description holding the PHP class of the row that changed, so
 * the trail read as a list of "App\Models\Course" and the page's filters and
 * counters had a single value to work with. What an entry is about is now
 * worked out from its action by AuditCatalogue, and the description carries a
 * label naming the row a reader would recognise.
 *
 * Writing the trail never breaks the action it records: a failure here is
 * reported and swallowed, because losing an entry is better than losing the
 * save it belongs to.
 */
final class AuditLogger
{
    /** Never written to the trail, whatever a caller passes. */
    private const SECRET_FIELDS = [
        'password', 'password_confirmation', 'current_password', 'password_hash',
        'token', 'plain_text_token', 'otp', 'secret', 'api_key', 'access_token',
        'recovery_code', 'recovery_codes', 'challenge_token', 'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    /** The columns hold this much; a longer value would be refused outright. */
    private const IP_MAX = 45;

    private const USER_AGENT_MAX = 255;

    private const TARGET_ID_MAX = 36;

    /** A payload past this is summarised rather than stored whole. */
    private const METADATA_MAX_BYTES = 16000;

    /**
     * The call every controller already makes.
     *
     * @param  array<string, mixed>|null  $payload
     */
    public static function log(
        ?User $user,
        string $action,
        mixed $entityType = null,
        mixed $entityId = null,
        ?array $payload = null,
        ?Request $request = null,
    ): void {
        self::record(
            action: $action,
            user: $user,
            entity: $entityType,
            entityId: $entityId,
            payload: $payload,
            request: $request,
        );
    }

    /**
     * An entry with everything the page can show.
     *
     * @param  array<string, mixed>|null  $payload
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public static function record(
        string $action,
        ?User $user = null,
        mixed $entity = null,
        mixed $entityId = null,
        ?array $payload = null,
        ?Request $request = null,
        ?string $subject = null,
        ?string $eventType = null,
        ?array $before = null,
        ?array $after = null,
    ): void {
        try {
            $request ??= self::currentRequest();
            $user ??= $request?->user();
            $payload = self::redact($payload);

            // Work done while an administrator is signed in as somebody else
            // is filed under that person, and says who was really at the keys.
            $impersonator = self::impersonatorOf($user);
            if ($impersonator !== null) {
                $payload = ($payload ?? []) + ['impersonator_id' => $impersonator];
            }

            [$targetId, $payload] = self::splitTargetId($entityId, $payload);

            AuditLog::query()->create([
                'actor_user_id' => $user?->id,
                'event_type' => $eventType ?? AuditCatalogue::eventTypeFor($action),
                'module' => AuditCatalogue::moduleFor($action),
                'action' => Str::limit($action, 120, ''),
                // A label naming what changed, not the class it was stored in.
                'description' => $subject ?? AuditCatalogue::subjectFrom($payload),
                'target_table' => AuditCatalogue::entityFor($entity),
                'target_id' => $targetId,
                // Entries written while serving one request share this, so the
                // page can show a save and everything it touched together.
                'request_id' => self::requestId($request),
                'ip_address' => self::clip($request?->ip(), self::IP_MAX),
                'user_agent' => self::clip($request?->userAgent(), self::USER_AGENT_MAX),
                'metadata' => self::bounded($payload),
                'before_data' => self::bounded(self::redact($before)),
                'after_data' => self::bounded(self::redact($after)),
            ]);
        } catch (\Throwable $e) {
            // The trail is a record of the work, never a reason to undo it.
            report($e);
        }
    }

    /**
     * The trail as the page reads it, for one saved row that changed.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public static function changed(
        string $action,
        mixed $entity,
        mixed $entityId,
        array $before,
        array $after,
        ?User $user = null,
        ?Request $request = null,
        ?string $subject = null,
    ): void {
        $touched = [];
        foreach ($after as $field => $value) {
            if (! array_key_exists($field, $before) || $before[$field] !== $value) {
                $touched[$field] = $value;
            }
        }

        self::record(
            action: $action,
            user: $user,
            entity: $entity,
            entityId: $entityId,
            payload: $touched === [] ? $after : $touched,
            request: $request,
            subject: $subject,
            before: array_intersect_key($before, $touched ?: $after),
            after: $touched ?: $after,
        );
    }

    private static function impersonatorOf(?User $user): ?string
    {
        $token = $user?->currentAccessToken();
        $id = is_object($token) && isset($token->impersonator_id) ? $token->impersonator_id : null;

        return $id ? (string) $id : null;
    }

    private static function currentRequest(): ?Request
    {
        if (app()->runningInConsole() || ! app()->bound('request')) {
            return null;
        }

        return request();
    }

    private static function requestId(?Request $request): ?string
    {
        $id = $request?->attributes->get(AssignRequestId::ATTRIBUTE);

        return is_string($id) && $id !== '' ? Str::limit($id, 120, '') : null;
    }

    /**
     * The target column holds a uuid. An id of another shape (a composite key,
     * a slug) used to reach the database as it was and fail the whole request;
     * it is kept with the rest of the detail instead.
     *
     * @param  array<string, mixed>|null  $payload
     * @return array{0: string|null, 1: array<string, mixed>|null}
     */
    private static function splitTargetId(mixed $entityId, ?array $payload): array
    {
        if ($entityId === null || $entityId === '' || is_array($entityId)) {
            return [null, $payload];
        }

        $id = (string) $entityId;
        if (strlen($id) <= self::TARGET_ID_MAX) {
            return [$id, $payload];
        }

        return [null, ($payload ?? []) + ['target_id' => $id]];
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @return array<string, mixed>|null
     */
    private static function redact(?array $payload): ?array
    {
        if ($payload === null) {
            return null;
        }

        $clean = [];
        foreach ($payload as $field => $value) {
            if (is_string($field) && in_array(strtolower($field), self::SECRET_FIELDS, true)) {
                continue;
            }
            $clean[$field] = is_array($value) ? self::redact($value) : $value;
        }

        return $clean;
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @return array<string, mixed>|null
     */
    private static function bounded(?array $payload): ?array
    {
        if ($payload === null || $payload === []) {
            return $payload === [] ? null : null;
        }

        $encoded = json_encode($payload);
        if ($encoded !== false && strlen($encoded) <= self::METADATA_MAX_BYTES) {
            return $payload;
        }

        return [
            'omitted' => true,
            'fields' => array_slice(array_keys($payload), 0, 40),
            'size_bytes' => $encoded === false ? null : strlen($encoded),
        ];
    }

    private static function clip(?string $value, int $max): ?string
    {
        $value = is_string($value) ? trim($value) : '';
        // A header holding Latin-1 bytes (see SessionService::headerText)
        // would otherwise make MySQL refuse the whole entry.
        if ($value !== '' && ! mb_check_encoding($value, 'UTF-8')) {
            $value = mb_convert_encoding($value, 'UTF-8', 'ISO-8859-1');
        }

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
