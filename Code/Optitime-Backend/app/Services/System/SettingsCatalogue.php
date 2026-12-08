<?php

namespace App\Services\System;

use Illuminate\Support\Carbon;

/**
 * Every system setting this installation reads, with its group, type, default
 * and limits (plan: `system_settings`).
 *
 * Only settings that some code actually reads are listed: a switch on the
 * settings screen that nothing obeys is worse than no switch. The plan's other
 * groups (enrolment, attendance, grades, …) are added with their modules.
 *
 * Defaults come from `config/optitime.php` where a value lived there before,
 * so an installation that set it through the environment keeps its value until
 * somebody saves the setting on the screen.
 */
final class SettingsCatalogue
{
    /** Groups in the order the settings screen shows them. */
    public const GROUPS = ['app', 'security', 'scheduling', 'files', 'backups', 'exports'];

    /** Groups that exist but are edited on their own screen, not the settings screen. */
    public const HIDDEN_GROUPS = ['maintenance'];

    /** Groups that decide how accounts and data are protected; saving them asks the editor to confirm it is them. */
    public const STEP_UP_GROUPS = ['security', 'backups'];

    /**
     * @return array<string, array{
     *     group: string,
     *     type: 'int'|'bool'|'string'|'email'|'enum'|'list'|'datetime',
     *     default: mixed,
     *     public?: bool,
     *     min?: int,
     *     max?: int,
     *     options?: list<string>,
     *     nullable?: bool,
     *     max_length?: int,
     * }>
     */
    public static function definitions(): array
    {
        $security = config('optitime.security', []);
        $generation = config('optitime.generation', []);

        return [
            // The institution, as the sign-in page, e-mails and printed timetables name it.
            'app.institution_name_ar' => ['group' => 'app', 'type' => 'string', 'default' => '', 'public' => true, 'nullable' => true, 'max_length' => 150],
            'app.institution_name_en' => ['group' => 'app', 'type' => 'string', 'default' => '', 'public' => true, 'nullable' => true, 'max_length' => 150],
            // The language used when neither the request nor the account says otherwise.
            'app.default_locale' => ['group' => 'app', 'type' => 'enum', 'default' => (string) config('optitime.default_locale', 'ar'), 'public' => true, 'options' => ['ar', 'en']],
            // Where people are told to write when they cannot sign in or the system is down.
            'app.support_email' => ['group' => 'app', 'type' => 'email', 'default' => '', 'public' => true, 'nullable' => true, 'max_length' => 190],

            'security.max_login_attempts' => ['group' => 'security', 'type' => 'int', 'default' => (int) ($security['max_login_attempts'] ?? 5), 'min' => 3, 'max' => 20],
            'security.lockout_minutes' => ['group' => 'security', 'type' => 'int', 'default' => (int) ($security['lockout_minutes'] ?? 15), 'min' => 1, 'max' => 1440],
            'security.session_idle_days' => ['group' => 'security', 'type' => 'int', 'default' => (int) ($security['session_idle_days'] ?? 14), 'min' => 1, 'max' => 90],
            // Public: the password screens show the rule before the server has to refuse it.
            'security.password_min_length' => ['group' => 'security', 'type' => 'int', 'default' => (int) ($security['password_min_length'] ?? 8), 'min' => 8, 'max' => 64, 'public' => true],
            'security.password_history' => ['group' => 'security', 'type' => 'int', 'default' => (int) ($security['password_history'] ?? 5), 'min' => 0, 'max' => 24],
            'security.step_up_minutes' => ['group' => 'security', 'type' => 'int', 'default' => (int) ($security['step_up_minutes'] ?? 10), 'min' => 1, 'max' => 60],
            'security.two_factor_challenge_minutes' => ['group' => 'security', 'type' => 'int', 'default' => (int) ($security['two_factor_challenge_minutes'] ?? 5), 'min' => 1, 'max' => 15],

            'scheduling.generation_stale_minutes' => ['group' => 'scheduling', 'type' => 'int', 'default' => (int) ($generation['stale_after_minutes'] ?? 20), 'min' => 5, 'max' => 240],
            'scheduling.genetic_max_seconds' => ['group' => 'scheduling', 'type' => 'int', 'default' => (float) config('optitime.genetic.max_seconds', 45), 'min' => 5, 'max' => 600],
            'scheduling.backtracking_max_seconds' => ['group' => 'scheduling', 'type' => 'int', 'default' => (float) config('optitime.backtracking.max_seconds', 300), 'min' => 10, 'max' => 1800],

            'files.max_upload_mb' => ['group' => 'files', 'type' => 'int', 'default' => 10, 'min' => 1, 'max' => 100, 'public' => true],
            'files.allowed_extensions' => ['group' => 'files', 'type' => 'list', 'default' => ['pdf', 'png', 'jpg', 'jpeg', 'webp', 'xlsx', 'csv', 'docx'], 'public' => true, 'options' => FileRules::KNOWN_EXTENSIONS],

            'backups.schedule' => ['group' => 'backups', 'type' => 'enum', 'default' => 'off', 'options' => ['off', 'daily', 'weekly']],
            'backups.keep_last' => ['group' => 'backups', 'type' => 'int', 'default' => 10, 'min' => 1, 'max' => 60],
            'backups.encrypt' => ['group' => 'backups', 'type' => 'bool', 'default' => true],

            'exports.keep_hours' => ['group' => 'exports', 'type' => 'int', 'default' => 24, 'min' => 1, 'max' => 168, 'public' => true],

            // Maintenance mode; edited on its own screen (MaintenanceController).
            'maintenance.enabled' => ['group' => 'maintenance', 'type' => 'bool', 'default' => false, 'public' => true],
            'maintenance.starts_at' => ['group' => 'maintenance', 'type' => 'datetime', 'default' => null, 'public' => true, 'nullable' => true],
            'maintenance.ends_at' => ['group' => 'maintenance', 'type' => 'datetime', 'default' => null, 'public' => true, 'nullable' => true],
            'maintenance.message_ar' => ['group' => 'maintenance', 'type' => 'string', 'default' => '', 'public' => true, 'nullable' => true, 'max_length' => 500],
            'maintenance.message_en' => ['group' => 'maintenance', 'type' => 'string', 'default' => '', 'public' => true, 'nullable' => true, 'max_length' => 500],
        ];
    }

    /** @return array<string, mixed>|null */
    public static function definition(string $key): ?array
    {
        return self::definitions()[$key] ?? null;
    }

    public static function exists(string $key): bool
    {
        return array_key_exists($key, self::definitions());
    }

    public static function groupExists(string $group): bool
    {
        return in_array($group, self::GROUPS, true) || in_array($group, self::HIDDEN_GROUPS, true);
    }

    /** @return list<string> */
    public static function keysOf(string $group): array
    {
        return array_keys(array_filter(self::definitions(), fn (array $d) => $d['group'] === $group));
    }

    /** @return list<string> */
    public static function publicKeys(): array
    {
        return array_keys(array_filter(self::definitions(), fn (array $d) => (bool) ($d['public'] ?? false)));
    }

    /**
     * Validation rules for one value.
     *
     * @return list<mixed>
     */
    public static function rulesFor(string $key): array
    {
        $d = self::definition($key) ?? [];
        $rules = [($d['nullable'] ?? false) ? 'nullable' : 'present'];

        switch ($d['type'] ?? 'string') {
            case 'int':
                $rules[] = 'integer';
                $rules[] = 'min:'.($d['min'] ?? 0);
                $rules[] = 'max:'.($d['max'] ?? PHP_INT_MAX);
                break;
            case 'bool':
                $rules[] = 'boolean';
                break;
            case 'enum':
                $rules[] = 'string';
                $rules[] = 'in:'.implode(',', $d['options'] ?? []);
                break;
            case 'email':
                $rules[] = 'email';
                $rules[] = 'max:'.($d['max_length'] ?? 190);
                break;
            case 'list':
                $rules[] = 'array';
                break;
            case 'datetime':
                $rules[] = 'date';
                break;
            default:
                $rules[] = 'string';
                $rules[] = 'max:'.($d['max_length'] ?? 255);
        }

        return $rules;
    }

    /**
     * Rules for the items of a list setting.
     *
     * @return list<mixed>
     */
    public static function itemRulesFor(string $key): array
    {
        $options = self::definition($key)['options'] ?? null;

        return $options ? ['string', 'distinct', 'in:'.implode(',', $options)] : ['string', 'distinct', 'max:60'];
    }

    /** A value as its type says it should be, whatever shape it was stored or sent in. */
    public static function cast(string $key, mixed $value): mixed
    {
        $d = self::definition($key) ?? ['type' => 'string'];
        if ($value === null) {
            return ($d['nullable'] ?? false) ? null : $d['default'];
        }

        return match ($d['type']) {
            'int' => (int) $value,
            'bool' => filter_var($value, FILTER_VALIDATE_BOOL),
            'list' => array_values(array_map('strval', (array) $value)),
            'datetime' => $value === '' ? null : Carbon::parse((string) $value)->utc()->toIso8601ZuluString(),
            default => trim((string) $value),
        };
    }
}
