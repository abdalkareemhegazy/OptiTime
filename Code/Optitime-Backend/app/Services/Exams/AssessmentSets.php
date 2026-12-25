<?php

namespace App\Services\Exams;

use App\Support\Settings\SettingList;
use Illuminate\Support\Str;

/**
 * The ready-made sets of grade components: a name, and the components a
 * subject or a course is started from with it. They are one of the
 * installation's settings (`exams.assessment_sets` in `system_settings`), in
 * the order they were made; a subject's own components are its
 * `assessment_components`, as the ERD has them. Using a set copies its
 * components, so changing or deleting it changes nothing started from it.
 */
final class AssessmentSets
{
    public static function list(): SettingList
    {
        return new SettingList('exams.assessment_sets', 'exams');
    }

    /** @return list<array{id: string, name_ar: string, name_en: string, items: list<array<string, mixed>>}> */
    public static function all(): array
    {
        return array_map(fn (array $set) => [
            'id' => (string) $set['id'],
            'name_ar' => (string) $set['name_ar'],
            'name_en' => (string) $set['name_en'],
            'items' => array_values((array) ($set['items'] ?? [])),
        ], self::list()->all());
    }

    /** @return array{id: string, name_ar: string, name_en: string, items: list<array<string, mixed>>}|null */
    public static function find(string $id): ?array
    {
        return collect(self::all())->firstWhere('id', $id);
    }

    /**
     * @param  array{id: string, name_ar: string, name_en: string, items: list<array<string, mixed>>}  $set
     * @return array<string, mixed>
     */
    public static function present(array $set): array
    {
        return [
            'id' => $set['id'],
            'name_ar' => $set['name_ar'],
            'name_en' => $set['name_en'],
            'is_standard' => false,
            'items' => $set['items'],
        ];
    }

    /**
     * The sets given, after the others, but for one whose name a set already
     * carries: that one is left as it is.
     *
     * @param  list<array{name_ar: string, name_en: string, items: list<array<string, mixed>>}>  $sets
     * @return int how many were added
     */
    public static function addMissing(array $sets): int
    {
        return self::list()->change(function (array $kept) use ($sets) {
            $added = 0;
            foreach ($sets as $set) {
                $named = collect($kept)->contains(fn (array $one) => $one['name_ar'] === $set['name_ar'] || $one['name_en'] === $set['name_en']);
                if (! $named) {
                    $kept[] = ['id' => (string) Str::uuid7()] + $set;
                    $added++;
                }
            }

            return [$kept, $added];
        });
    }
}
