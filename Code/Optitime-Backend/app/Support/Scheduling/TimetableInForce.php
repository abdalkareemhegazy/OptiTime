<?php

namespace App\Support\Scheduling;

use App\Models\Semester;
use App\Models\SemesterSchedulePlan;

/**
 * The timetable people are actually following.
 *
 * A term's timetable is published version by version, one for each scope
 * (the whole institution, or one faculty), and the versions published
 * together are the term's week (Phase 6, step 5): the teachers' and students'
 * weeks, the calendar, the rooms, the exams and the reports read them all.
 * Before that migration it is v1's rule: the newest published plan.
 *
 * Draft versions are the coordinator's working copies, and archived ones
 * were replaced: anything that measures what a room carries reads the
 * versions in force, not every lecture there is.
 */
final class TimetableInForce
{
    /** The running semester's id, else null. */
    public static function semesterId(): ?string
    {
        $id = Semester::query()->where('is_active', true)->orderByDesc('start_date')->value('id');

        return $id === null ? null : (string) $id;
    }

    /**
     * The versions in force for a term, the newest first.
     *
     * @return list<string>
     */
    public static function planIds(?string $semesterId = null): array
    {
        $semesterId ??= self::semesterId();
        if ($semesterId === null) {
            return [];
        }
        $query = SemesterSchedulePlan::query()
            ->where('semester_id', $semesterId)
            ->where('status', SemesterSchedulePlan::PUBLISHED)
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        return $query->pluck('id')->map(fn ($id) => (string) $id)->all();
    }

    /** The newest version in force: what a screen says when it speaks of "the" timetable. */
    public static function plan(?string $semesterId = null): ?SemesterSchedulePlan
    {
        $id = self::planIds($semesterId)[0] ?? null;

        return $id === null ? null : SemesterSchedulePlan::query()->find($id);
    }

    public static function planId(?string $semesterId = null): ?string
    {
        return self::planIds($semesterId)[0] ?? null;
    }

    /**
     * The term whose teaching weeks hold a date (a term still being planned
     * has no lectures yet), else null.
     */
    public static function semesterOn(string $date): ?Semester
    {
        return Semester::query()
            ->where('status', '!=', 'planning')
            ->whereNotNull('classes_start_date')
            ->whereDate('classes_start_date', '<=', $date)
            ->whereDate('classes_end_date', '>=', $date)
            ->orderByDesc('start_date')
            ->first();
    }
}
