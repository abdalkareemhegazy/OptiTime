<?php

namespace App\Services\Scheduling;

use App\Models\Course;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Instructor;
use App\Models\Room;
use App\Models\SchedulingConstraint;
use App\Scheduling\ScopedConstraints;
use App\Scheduling\ScopedRuleCatalogue;
use Illuminate\Support\Collection;

/**
 * Reading and writing the rules that belong to one thing.
 *
 * The solver wants them boiled down to what it can act on; the screen wants
 * them whole, with the name of the thing each is about. Both come from here so
 * the two can never drift apart.
 */
final class ScopedConstraintStore
{
    /** The rules the solver should honour, already checked and normalised. */
    public static function active(): ScopedConstraints
    {
        $rows = SchedulingConstraint::query()
            ->where('is_active', true)
            ->get(['scope_type', 'scope_id', 'rule_key', 'value', 'is_hard', 'weight'])
            ->map(fn (SchedulingConstraint $row) => [
                'scope_type' => $row->scope_type,
                'scope_id' => $row->scope_id,
                'rule_key' => $row->rule_key,
                'value' => is_array($row->value) ? $row->value : [],
                'is_hard' => (bool) $row->is_hard,
                'weight' => (int) $row->weight,
            ]);

        return ScopedConstraints::fromRows($rows);
    }

    /**
     * Every rule as the screen shows it: what it is about, by name, and
     * whether the thing it is about still exists.
     *
     * A rule whose teacher has left is not deleted behind the coordinator's
     * back — it is shown as orphaned, so somebody can decide.
     *
     * @return list<array<string, mixed>>
     */
    public static function listing(string $locale = 'ar'): array
    {
        $rows = SchedulingConstraint::query()
            ->orderBy('scope_type')
            ->orderBy('rule_key')
            ->orderBy('created_at')
            ->get();

        $names = self::namesFor($rows, $locale);

        return $rows->map(function (SchedulingConstraint $row) use ($names) {
            $scopeId = (string) ($row->scope_id ?? '');
            $isGlobal = $row->scope_type === ScopedRuleCatalogue::GLOBAL_SCOPE;
            $name = $isGlobal ? '' : ($names[$row->scope_type][$scopeId] ?? '');

            return [
                'id' => (string) $row->id,
                'scope_type' => (string) $row->scope_type,
                'scope_id' => $scopeId === '' ? null : $scopeId,
                'scope_name' => $name,
                // The thing this rule is about is gone; the rule is still here.
                'orphaned' => ! $isGlobal && $name === '',
                'rule_key' => (string) $row->rule_key,
                'value' => is_array($row->value) ? $row->value : [],
                'is_hard' => (bool) $row->is_hard,
                'weight' => (int) $row->weight,
                'is_active' => (bool) $row->is_active,
            ];
        })->values()->all();
    }

    /**
     * The names of everything the given rules are about, one query per kind.
     *
     * @param  Collection<int, SchedulingConstraint>  $rows
     * @return array<string, array<string, string>>
     */
    private static function namesFor(Collection $rows, string $locale): array
    {
        $wanted = [];
        foreach ($rows as $row) {
            $id = (string) ($row->scope_id ?? '');
            if ($id !== '') {
                $wanted[$row->scope_type][$id] = true;
            }
        }

        $names = [];
        foreach ($wanted as $type => $ids) {
            $keys = array_keys($ids);
            $names[$type] = match ($type) {
                'faculty' => Faculty::query()->whereIn('id', $keys)->get()
                    ->mapWithKeys(fn (Faculty $row) => [(string) $row->id => self::localName($row, $locale)])->all(),
                'department' => Department::query()->whereIn('id', $keys)->get()
                    ->mapWithKeys(fn (Department $row) => [(string) $row->id => self::localName($row, $locale)])->all(),
                'room' => Room::query()->whereIn('id', $keys)->get()
                    ->mapWithKeys(fn (Room $row) => [(string) $row->id => self::localName($row, $locale)])->all(),
                'course' => Course::query()->whereIn('id', $keys)->get()
                    ->mapWithKeys(fn (Course $row) => [
                        (string) $row->id => trim($row->code.' — '.self::localName($row, $locale)),
                    ])->all(),
                'instructor' => Instructor::query()->with('user')->whereIn('id', $keys)->get()
                    ->mapWithKeys(fn (Instructor $row) => [
                        (string) $row->id => (string) ($row->user?->name ?? ''),
                    ])->all(),
                default => [],
            };
        }

        return $names;
    }

    private static function localName(mixed $row, string $locale): string
    {
        $ar = trim((string) ($row->name_ar ?? ''));
        $en = trim((string) ($row->name_en ?? ''));

        return $locale === 'en' ? ($en !== '' ? $en : $ar) : ($ar !== '' ? $ar : $en);
    }

    /**
     * Whether the thing a rule is about exists.
     *
     * A rule about a teacher who is not there would never fire, and would sit
     * in the list looking as though it did something.
     */
    public static function scopeExists(string $scopeType, ?string $scopeId): bool
    {
        if ($scopeType === ScopedRuleCatalogue::GLOBAL_SCOPE) {
            return true;
        }
        if ($scopeId === null || $scopeId === '') {
            return false;
        }

        return match ($scopeType) {
            'faculty' => Faculty::query()->whereKey($scopeId)->exists(),
            'department' => Department::query()->whereKey($scopeId)->exists(),
            'room' => Room::query()->whereKey($scopeId)->exists(),
            'course' => Course::query()->whereKey($scopeId)->exists(),
            'instructor' => Instructor::query()->whereKey($scopeId)->exists(),
            default => false,
        };
    }
}
