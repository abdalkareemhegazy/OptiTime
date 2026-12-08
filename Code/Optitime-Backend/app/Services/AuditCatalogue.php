<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * What an audit entry is about, worked out from the action it records.
 *
 * Every entry used to be filed under the module "api" with the event type
 * "info", and its description was the PHP class of the row that changed
 * ("App\Models\Course"). The trail was therefore unreadable, and the page's
 * module filter, event filter and counters had nothing to work with.
 *
 * The action key is the one thing every caller already passes, and it is
 * written as "<area>.<verb>" ("courses.create", "schedules.publish"), so the
 * module and the event type are derived from it here, in one place that the
 * writer, the reader and the page all agree on.
 */
final class AuditCatalogue
{
    /**
     * Whose screen the action came from, which is not what it acted on.
     *
     * "coordinator.rooms.update" is a change to a room; the prefix only says
     * who made it, and the actor is already a column of its own.
     */
    private const ROLE_PREFIXES = ['coordinator.', 'admin.', 'management.'];

    /** The modules the page groups the trail by. */
    public const MODULES = [
        'access',
        'auth',
        'backups',
        'courses',
        'exams',
        'notifications',
        'organization',
        'profile',
        'requests',
        'resources',
        'rooms',
        'schedules',
        'semesters',
        'settings',
        'system',
        'users',
    ];

    /** The first part of an action key → the module it belongs to. */
    private const AREA_MODULES = [
        'access' => 'access',
        'auth' => 'auth',
        'course_offering' => 'courses',
        'courses' => 'courses',
        'departments' => 'organization',
        'exam_grades' => 'exams',
        'exam_sessions' => 'exams',
        'faculties' => 'organization',
        'instructor_availability' => 'schedules',
        'instructors' => 'users',
        'lecture_requests' => 'requests',
        'notifications' => 'notifications',
        'permissions' => 'roles',
        'profile' => 'profile',
        'requests' => 'requests',
        'resources' => 'resources',
        'roles' => 'users',
        'rooms' => 'rooms',
        'schedule' => 'schedules',
        'schedule_settings' => 'settings',
        'schedule-settings' => 'settings',
        'schedules' => 'schedules',
        'sections' => 'courses',
        'semesters' => 'semesters',
        'specializations' => 'organization',
        'students' => 'users',
        'system_backups' => 'backups',
        'backups' => 'backups',
        'settings' => 'settings',
        'maintenance' => 'system',
        'health' => 'system',
        'queues' => 'system',
        'imports' => 'system',
        'exports' => 'system',
        'files' => 'system',
        'user_settings' => 'profile',
        'users' => 'users',
    ];

    /**
     * A verb written more than one way means the same thing to a reader.
     *
     * The page turns the verb into a sentence, so the set of verbs is kept
     * small on purpose.
     */
    private const VERB_ALIASES = [
        'create_full' => 'create',
        'update_current' => 'update',
        'upsert' => 'update',
        'read_all' => 'read',
        'store' => 'create',
        'destroy' => 'delete',
    ];

    /**
     * How serious the entry is. Deleting is filed as a warning because it is
     * the entry somebody looks for after something has gone missing.
     */
    private const VERB_EVENTS = [
        'create' => 'success',
        'publish' => 'success',
        'register' => 'success',
        'restore' => 'success',
        'login' => 'success',
        'make_current' => 'success',
        'completed' => 'success',
        'password_changed' => 'success',
        'password_reset' => 'success',
        'registered' => 'success',
        'device_registered' => 'info',
        'device_removed' => 'info',
        'update' => 'info',
        'sync' => 'info',
        'read' => 'info',
        'done' => 'info',
        'queued' => 'info',
        'logout' => 'info',
        'export' => 'info',
        'delete' => 'warning',
        'denied' => 'warning',
        'blocked' => 'warning',
        'login_failed' => 'warning',
        'failed' => 'error',
        // Account security (identity foundation).
        'account_locked' => 'warning',
        'unlock' => 'success',
        'sessions_ended' => 'info',
        'session_ended' => 'info',
        'two_factor_enabled' => 'success',
        'two_factor_disabled' => 'warning',
        'two_factor_reset' => 'warning',
        'recovery_codes_regenerated' => 'info',
        'impersonation_started' => 'warning',
        'impersonation_stopped' => 'info',
        'roles_update' => 'info',
        'password_reset_sent' => 'info',
        'preferences_update' => 'info',
        // System (settings, maintenance, backups, imports, exports).
        'reset' => 'info',
        'on' => 'warning',
        'window' => 'info',
        'off' => 'success',
        'run' => 'info',
        'retry' => 'info',
        'forget' => 'warning',
        'upload' => 'info',
        'commit' => 'success',
        'download' => 'info',
    ];

    /** Fields that name a row in a way a person would recognise it by. */
    private const SUBJECT_FIELDS = [
        'code', 'name', 'name_ar', 'name_en', 'title', 'full_name',
        'email', 'section_name', 'file_name', 'university_number',
    ];

    /** The action with any "who did it" prefix removed. */
    public static function normalizeAction(string $action): string
    {
        foreach (self::ROLE_PREFIXES as $prefix) {
            if (str_starts_with($action, $prefix)) {
                return substr($action, strlen($prefix));
            }
        }

        return $action;
    }

    public static function moduleFor(string $action): string
    {
        $area = explode('.', self::normalizeAction($action))[0] ?? '';

        return self::AREA_MODULES[$area] ?? 'system';
    }

    /** The last part of the action, as one of a small set of known verbs. */
    public static function verbFor(string $action): string
    {
        $parts = explode('.', self::normalizeAction($action));
        $verb = (string) end($parts);

        return self::VERB_ALIASES[$verb] ?? $verb;
    }

    public static function eventTypeFor(string $action): string
    {
        return self::VERB_EVENTS[self::verbFor($action)] ?? 'info';
    }

    /**
     * The table a row lives in, from a model class, a model, or a plain name.
     *
     * The column used to hold "App\Models\Course", which meant nothing to a
     * reader and could not be filtered on either.
     */
    public static function entityFor(mixed $entity): ?string
    {
        if ($entity instanceof Model) {
            return $entity->getTable();
        }
        if (! is_string($entity) || trim($entity) === '') {
            return null;
        }

        $entity = trim($entity);
        if (class_exists($entity) && is_subclass_of($entity, Model::class)) {
            return (new $entity)->getTable();
        }

        // Something like "UserSetting" or "App\Models\UserSetting", written by
        // hand before the class was the thing being passed.
        $short = str_contains($entity, '\\') ? Str::afterLast($entity, '\\') : $entity;
        if ($short === '') {
            return null;
        }

        return str_contains($short, '_') || ctype_lower($short[0])
            ? $short
            : Str::snake(Str::pluralStudly($short));
    }

    /**
     * A short label naming the row that changed, taken from what was saved.
     *
     * Reading the row back would cost a query per entry and would fail for a
     * deletion, so the label comes from the payload the caller already has.
     *
     * @param  array<string, mixed>|null  $payload
     */
    public static function subjectFrom(?array $payload): ?string
    {
        if (! is_array($payload)) {
            return null;
        }

        $parts = [];
        foreach (['code', 'university_number'] as $field) {
            if (self::usable($payload[$field] ?? null)) {
                $parts[] = trim((string) $payload[$field]);
                break;
            }
        }
        foreach (['name_ar', 'name', 'name_en', 'title', 'full_name', 'section_name', 'file_name', 'email'] as $field) {
            if (self::usable($payload[$field] ?? null)) {
                $parts[] = trim((string) $payload[$field]);
                break;
            }
        }

        if ($parts === []) {
            foreach (self::SUBJECT_FIELDS as $field) {
                if (self::usable($payload[$field] ?? null)) {
                    $parts[] = trim((string) $payload[$field]);
                    break;
                }
            }
        }

        $label = trim(implode(' — ', array_unique($parts)));

        return $label === '' ? null : Str::limit($label, 160, '');
    }

    private static function usable(mixed $value): bool
    {
        return (is_string($value) || is_numeric($value)) && trim((string) $value) !== '';
    }
}
