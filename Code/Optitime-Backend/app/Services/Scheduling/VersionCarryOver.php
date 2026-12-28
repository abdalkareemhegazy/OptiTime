<?php

namespace App\Services\Scheduling;

use App\Models\ScheduleSession;
use App\Models\SemesterSchedulePlan;
use App\Scheduling\DayMapping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What the lectures of a replaced timetable version hold, handed over to the
 * version published in its place (Phase 6, step 5).
 *
 * A term's timetable may be published again while it runs. Its lectures are
 * new rows, and without this a closed mark sheet, the requests and the room
 * reports made at a lecture would stay with the archived version, out of
 * everybody's sight. Marks need nothing: they are the student's in the
 * subject (`final_grades`), whichever version seats them.
 *
 * - A mark sheet closed stays closed, on the same section's lectures.
 * - Requests, resource requests and room reports made at a lecture go to the
 *   same lecture (the same section, day and time) when the new version has it.
 */
final class VersionCarryOver
{
    /**
     * @param  list<string>  $replacedIds
     * @return array{records: int}
     */
    public function carry(array $replacedIds, SemesterSchedulePlan $published): array
    {
        if ($replacedIds === []) {
            return ['records' => 0];
        }

        $new = ScheduleSession::query()
            ->where('schedule_plan_id', $published->id)
            ->with('sectionInstructor:id,section_id')
            ->orderBy('day_value')->orderBy('start_time')->orderBy('id')
            ->get();
        $sectionOf = fn (ScheduleSession $s): string => (string) $s->sectionInstructor?->section_id;
        $exact = [];
        $bySection = [];
        foreach ($new as $lecture) {
            $exact[$this->key($lecture, $sectionOf($lecture))] ??= (string) $lecture->id;
            $bySection[$sectionOf($lecture)][] = $lecture;
        }

        $old = ScheduleSession::query()
            ->whereIn('schedule_plan_id', $replacedIds)
            ->with('sectionInstructor:id,section_id')
            ->get();

        $this->closedSheets($old, $bySection, $sectionOf);

        return ['records' => $this->lectureRecords($old, $exact, $sectionOf)];
    }

    /** A section whose mark sheet was closed keeps it closed in the new version. */
    private function closedSheets($old, array $bySection, callable $sectionOf): void
    {
        foreach ($old->where('grades_entry_status', '!=', 'open')->groupBy($sectionOf) as $section => $lectures) {
            $first = $lectures->first();
            foreach ($bySection[$section] ?? [] as $lecture) {
                if ($lecture->grades_entry_status === 'open') {
                    $lecture->forceFill([
                        'grades_entry_status' => $first->grades_entry_status,
                        'grades_marked_done_at' => $first->grades_marked_done_at,
                    ])->save();
                }
            }
        }
    }

    /**
     * Requests, resource requests and room reports made at a lecture, to the
     * same lecture in the new version.
     */
    private function lectureRecords($old, array $exact, callable $sectionOf): int
    {
        $moved = 0;
        $tables = array_values(array_filter(
            ['lecture_requests', 'resource_requests', 'maintenance_logs'],
            fn (string $table) => Schema::hasColumn($table, 'schedule_session_id'),
        ));
        foreach ($old as $lecture) {
            $target = $exact[$this->key($lecture, $sectionOf($lecture))] ?? null;
            if ($target === null) {
                continue;
            }
            foreach ($tables as $table) {
                $moved += DB::table($table)->where('schedule_session_id', $lecture->id)->update(['schedule_session_id' => $target]);
            }
        }

        return $moved;
    }

    private function key(ScheduleSession $lecture, string $section): string
    {
        return implode('|', [
            $section,
            DayMapping::toShort((string) $lecture->day_value),
            substr((string) $lecture->start_time, 0, 5),
            substr((string) $lecture->end_time, 0, 5),
        ]);
    }
}
