<?php

namespace App\Services\System;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Reads and writes the system settings (plan: `SettingsService`).
 *
 * A read never fails: a key without a stored row gives its catalogue default,
 * and so does every key when the table is not there yet (an installation that
 * has not run the migration still signs people in).
 *
 * Stored values are cached until the next write; one instance serves the
 * whole request, so a setting read many times costs one lookup.
 */
final class SettingsService
{
    private const CACHE_KEY = 'optitime.system_settings';

    /** @var array<string, array{value: mixed, updated_at: ?string, updated_by: ?string}>|null */
    private ?array $stored = null;

    public static function instance(): self
    {
        return app(self::class);
    }

    /** Shorthand for `SettingsService::instance()->get($key)`. */
    public static function value(string $key): mixed
    {
        return self::instance()->get($key);
    }

    public function get(string $key): mixed
    {
        $definition = SettingsCatalogue::definition($key);
        if ($definition === null) {
            throw new \InvalidArgumentException("Unknown setting [$key].");
        }

        $stored = $this->stored()[$key] ?? null;

        return $stored === null
            ? $definition['default']
            : SettingsCatalogue::cast($key, $stored['value']);
    }

    /** @return array<string, mixed> key => value, for one group */
    public function group(string $group): array
    {
        $values = [];
        foreach (SettingsCatalogue::keysOf($group) as $key) {
            $values[$key] = $this->get($key);
        }

        return $values;
    }

    /** @return array<string, mixed> the settings the interface may read before anyone signs in */
    public function publicValues(): array
    {
        $values = [];
        foreach (SettingsCatalogue::publicKeys() as $key) {
            $values[$key] = $this->get($key);
        }

        return $values;
    }

    /**
     * One group as the settings screen shows it: each setting with its value,
     * default, limits and who changed it last.
     *
     * @return list<array<string, mixed>>
     */
    public function describe(string $group): array
    {
        $stored = $this->stored();
        $editors = User::query()
            ->whereIn('id', collect($stored)->only(SettingsCatalogue::keysOf($group))->pluck('updated_by')->filter()->unique()->values())
            ->get(['id', 'full_name', 'name_en'])
            ->keyBy('id');

        $rows = [];
        foreach (SettingsCatalogue::keysOf($group) as $key) {
            $d = SettingsCatalogue::definition($key);
            $row = $stored[$key] ?? null;
            $editor = $row && $row['updated_by'] ? $editors->get($row['updated_by']) : null;
            $rows[] = [
                'key' => $key,
                'type' => $d['type'],
                'value' => $this->get($key),
                'default' => $d['default'],
                'is_default' => $row === null,
                'is_public' => (bool) ($d['public'] ?? false),
                'nullable' => (bool) ($d['nullable'] ?? false),
                'min' => $d['min'] ?? null,
                'max' => $d['max'] ?? null,
                'max_length' => $d['max_length'] ?? null,
                'options' => $d['options'] ?? null,
                'updated_at' => $row['updated_at'] ?? null,
                'updated_by' => $editor ? ['id' => $editor->id, 'full_name' => $editor->full_name, 'name_en' => $editor->name_en] : null,
            ];
        }

        return $rows;
    }

    /**
     * Saves some settings of one group. Keys outside the group are refused;
     * values are checked against the catalogue. A value equal to the default
     * is still stored, so "chosen on purpose" and "never touched" stay apart.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, array{from: mixed, to: mixed}> what actually changed
     *
     * @throws ValidationException
     */
    public function update(string $group, array $values, ?User $actor): array
    {
        $keys = SettingsCatalogue::keysOf($group);
        $unknown = array_diff(array_keys($values), $keys);
        if ($unknown !== []) {
            throw ValidationException::withMessages(
                collect($unknown)->mapWithKeys(fn ($k) => ["values.$k" => [__('validation.in', ['attribute' => $k])]])->all()
            );
        }

        $rules = [];
        foreach (array_keys($values) as $key) {
            $rules["values.$key"] = SettingsCatalogue::rulesFor($key);
            if (SettingsCatalogue::definition($key)['type'] === 'list') {
                $rules["values.$key.*"] = SettingsCatalogue::itemRulesFor($key);
            }
        }
        // Keys hold dots; validate against a flat copy so they are not read as paths.
        $flat = ['values' => []];
        foreach ($values as $key => $value) {
            Arr::set($flat, 'values.'.$key, $value);
        }
        Validator::make($flat, $rules)->validate();

        $changes = [];
        DB::transaction(function () use ($values, $group, $actor, &$changes) {
            foreach ($values as $key => $value) {
                $before = $this->get($key);
                $after = SettingsCatalogue::cast($key, $value);
                SystemSetting::query()->updateOrCreate(['key' => $key], [
                    'group' => $group,
                    'type' => SettingsCatalogue::definition($key)['type'],
                    'value' => $after,
                    'is_public' => (bool) (SettingsCatalogue::definition($key)['public'] ?? false),
                    'updated_by' => $actor?->id,
                ]);
                if ($before !== $after) {
                    $changes[$key] = ['from' => $before, 'to' => $after];
                }
            }
        });

        $this->forget();

        return $changes;
    }

    /**
     * Puts settings back on their defaults by removing their rows.
     *
     * @param  list<string>  $keys  empty = the whole group
     * @return array<string, array{from: mixed, to: mixed}>
     */
    public function reset(string $group, array $keys = []): array
    {
        $groupKeys = SettingsCatalogue::keysOf($group);
        $keys = $keys === [] ? $groupKeys : array_values(array_intersect($keys, $groupKeys));

        $changes = [];
        foreach ($keys as $key) {
            $before = $this->get($key);
            $after = SettingsCatalogue::definition($key)['default'];
            if ($before !== $after) {
                $changes[$key] = ['from' => $before, 'to' => $after];
            }
        }
        SystemSetting::query()->whereIn('key', $keys)->delete();
        $this->forget();

        return $changes;
    }

    /** Drops what this request and the cache remember, after a write. */
    public function forget(): void
    {
        $this->stored = null;
        Cache::forget(self::CACHE_KEY);
    }

    /** @return array<string, array{value: mixed, updated_at: ?string, updated_by: ?string}> */
    private function stored(): array
    {
        if ($this->stored !== null) {
            return $this->stored;
        }

        try {
            $this->stored = Cache::rememberForever(self::CACHE_KEY, fn () => SystemSetting::query()
                ->get(['key', 'value', 'updated_at', 'updated_by'])
                ->mapWithKeys(fn (SystemSetting $s) => [$s->key => [
                    'value' => $s->value,
                    'updated_at' => $s->updated_at?->toIso8601String(),
                    'updated_by' => $s->updated_by,
                ]])
                ->all());
        } catch (QueryException) {
            // No table yet (migration not run): everything is on its default.
            $this->stored = [];
        }

        return $this->stored;
    }
}
