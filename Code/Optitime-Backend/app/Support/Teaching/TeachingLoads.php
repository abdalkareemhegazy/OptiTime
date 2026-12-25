<?php

namespace App\Support\Teaching;

use App\Models\Semester;
use App\Services\SectionMeetingPlanner;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What each teacher holds, and what it costs in the week: the sections they
 * are assigned, those of courses offered in the current term, and the weekly
 * hours those carry (a lab section its lab hours, a tutorial an hour, any
 * other its room hours, else the course's hours). The instructors list and
 * the teaching profile read it alike, for the current term; the availability
 * screens for the term they are about.
 *
 * Sections belong to a term (Phase 6, step 4): only the term's own count, a
 * cancelled one not at all, and a teacher counts their share of each
 * (whatever their role on it). Before the migration, every section a teacher
 * holds, in full, as v1 had it.
 */
final class TeachingLoads
{
    /**
     * @param  string|null  $semesterId  the term whose offerings count; the current one by default
     * @return array<string, array{sections: int, planned_sections: int, hours: int|float}> by instructor id
     */
    public static function of(?string $instructorId = null, ?string $semesterId = null): array
    {
        $loads = [];
        foreach (self::rows($instructorId, $semesterId) as $row) {
            $key = (string) $row->instructor_id;
            $loads[$key] ??= ['sections' => 0, 'planned_sections' => 0, 'hours' => 0];
            $loads[$key]['sections']++;

            // Only courses actually offered this semester reach the timetable.
            if ($row->offering_id === null) {
                continue;
            }
            $loads[$key]['planned_sections']++;
            $loads[$key]['hours'] += self::hoursOf($row);
        }

        return $loads;
    }

    /**
     * The courses one teacher holds sections of: the parts, how many sections,
     * and whether the course is offered in the current term.
     *
     * @return array<string, array{components: list<string>, sections: int, offered: bool, hours: int|float}> by course id
     */
    public static function coursesOf(string $instructorId, ?string $semesterId = null): array
    {
        $out = [];
        foreach (self::rows($instructorId, $semesterId) as $row) {
            $key = (string) $row->course_id;
            $out[$key] ??= ['components' => [], 'sections' => 0, 'offered' => false, 'hours' => 0];
            $out[$key]['sections']++;
            // A teacher's profile knows theory and lab; a tutorial is taught as theory is.
            $component = $row->section_type === 'lab' ? 'lab' : 'theory';
            if (! in_array($component, $out[$key]['components'], true)) {
                $out[$key]['components'][] = $component;
            }
            if ($row->offering_id !== null) {
                $out[$key]['offered'] = true;
                $out[$key]['hours'] += self::hoursOf($row);
            }
        }

        return $out;
    }

    /** @return Collection<int, object> */
    private static function rows(?string $instructorId, ?string $semesterId): Collection
    {
        $semesterId ??= Semester::query()->where('is_active', true)->value('id');

        return DB::table('course_section_instructors as csi')
            ->join('course_sections as cs', 'cs.id', '=', 'csi.section_id')
            ->join('courses as c', 'c.id', '=', 'cs.course_id')
            ->leftJoin('course_offerings as co', function ($join) use ($semesterId) {
                $join->on('co.course_id', '=', 'c.id')
                    ->where('co.semester_id', '=', $semesterId)
                    ->where('co.is_active', '=', true);
            })->where('cs.semester_id', $semesterId)->where('cs.status', '!=', 'cancelled')
            ->when($instructorId !== null, fn ($query) => $query->where('csi.instructor_id', $instructorId))
            ->get([
                'csi.instructor_id', 'csi.load_share', 'cs.course_id', 'cs.section_type', 'cs.component',
                'c.required_hours', 'c.room_consumed_hours', 'c.lab_consumed_hours', 'co.id as offering_id',
            ]);
    }

    /** A section's weekly hours, as much of them as this teacher's share. */
    private static function hoursOf(object $row): int|float
    {
        $hours = SectionMeetingPlanner::weeklyMinutes($row, $row) / 60 * (float) $row->load_share;

        return floor($hours) === $hours ? (int) $hours : round($hours, 1);
    }
}
