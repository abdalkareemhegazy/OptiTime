<?php

namespace App\Support\Scheduling;

use App\Scheduling\DayMapping;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The lectures of a week as every weekly screen reads them: a short row each,
 * and beside them the courses, rooms, teachers, departments and buildings they
 * belong to, each named once, by id. The screens put the two together
 * (`lecturesOf` in the interface).
 *
 * Read as plain rows. A term has some three thousand lectures; as models, each
 * carrying its own copy of its course, section and room, they took ten seconds
 * and nineteen megabytes to say the same.
 */
final class WeekLectures
{
    /**
     * @param  list<string>  $planIds  the versions read together: one, or those in force
     * @param  list<string>|null  $departmentIds  only these departments' courses; null for every one
     * @return array{lectures: list<array<string, mixed>>, courses: object, rooms: object, teachers: object, departments: object, buildings: object}
     */
    public static function of(array $planIds, ?array $departmentIds = null): array
    {
        $rows = DB::table('schedule_sessions as lecture')
            ->join('course_section_instructors as assignment', 'assignment.id', '=', 'lecture.section_instructor_id')
            ->join('course_sections as section', 'section.id', '=', 'assignment.section_id')
            ->join('course_offerings as offering', 'offering.id', '=', 'lecture.course_offering_id')
            ->join('courses as course', 'course.id', '=', 'offering.course_id')
            ->whereIn('lecture.schedule_plan_id', $planIds)
            ->when($departmentIds !== null, fn ($q) => $q->whereIn('course.department_id', $departmentIds))
            ->orderBy('lecture.day_value')->orderBy('lecture.start_time')->orderBy('lecture.id')
            ->get([
                'lecture.id', 'lecture.day_value', 'lecture.start_time', 'lecture.end_time', 'lecture.week_pattern', 'lecture.is_locked',
                'lecture.room_id', 'lecture.section_instructor_id', 'lecture.course_offering_id',
                'assignment.section_id', 'assignment.instructor_id', 'course.id as course_id',
                'section.section_name', 'section.section_number', 'section.section_type', 'section.component', 'section.capacity',
            ]);
        $seated = Seats::perLecture($planIds);

        $courses = self::named('courses', $rows->pluck('course_id'), ['code', 'name_ar', 'name_en', 'level', 'department_id']);
        $rooms = self::named('rooms', $rows->pluck('room_id'), ['code', 'name_ar', 'name_en', 'capacity', 'building_id']);
        $teachers = self::teachers($rows->pluck('instructor_id'));

        return [
            'lectures' => $rows->map(fn (object $row) => [
                'id' => (string) $row->id,
                'day' => DayMapping::toShort((string) $row->day_value),
                'start' => substr((string) $row->start_time, 0, 5),
                'end' => substr((string) $row->end_time, 0, 5),
                'weeks' => WeekPattern::normalize($row->week_pattern),
                'locked' => (bool) $row->is_locked,
                'course_id' => (string) $row->course_id,
                'offering_id' => (string) $row->course_offering_id,
                'section_id' => (string) $row->section_id,
                'section_name' => (string) $row->section_name,
                'section_number' => (string) ($row->section_number ?? $row->section_name),
                'section_type' => (string) $row->section_type,
                'component' => $row->component,
                'capacity' => (int) $row->capacity,
                'assignment_id' => (string) $row->section_instructor_id,
                'teacher_id' => (string) $row->instructor_id,
                'room_id' => (string) $row->room_id,
                'seated' => (int) ($seated[$row->id] ?? 0),
            ])->all(),
            'courses' => (object) $courses,
            'rooms' => (object) $rooms,
            'teachers' => (object) $teachers,
            'departments' => (object) self::named(
                'departments',
                collect($courses)->merge($teachers)->pluck('department_id'),
                ['code', 'name_ar', 'name_en', 'faculty_id'],
            ),
            'buildings' => (object) self::named('buildings', collect($rooms)->pluck('building_id'), ['code', 'name_ar', 'name_en']),
        ];
    }

    /**
     * @param  Collection<int, string|null>  $ids
     * @param  list<string>  $columns
     * @return array<string, object> by id
     */
    private static function named(string $table, Collection $ids, array $columns): array
    {
        return DB::table($table)->whereIn('id', self::each($ids))->get(['id', ...$columns])
            ->keyBy('id')
            ->map(fn (object $row) => collect((array) $row)->except('id')->all())
            ->all();
    }

    /**
     * @param  Collection<int, string|null>  $ids
     * @return array<string, array<string, mixed>> by id
     */
    private static function teachers(Collection $ids): array
    {
        return DB::table('instructors as teacher')
            ->join('users as person', 'person.id', '=', 'teacher.user_id')
            ->whereIn('teacher.id', self::each($ids))
            ->get(['teacher.id', 'person.full_name', 'person.name_en', 'person.department_id', 'teacher.max_work_hours_per_week'])
            ->keyBy('id')
            ->map(fn (object $row) => [
                'name' => (string) $row->full_name,
                'name_en' => $row->name_en,
                'department_id' => $row->department_id,
                // The most hours a week they may teach.
                'max_hours' => $row->max_work_hours_per_week === null ? null : (int) $row->max_work_hours_per_week,
            ])
            ->all();
    }

    /**
     * @param  Collection<int, string|null>  $ids
     * @return list<string>
     */
    private static function each(Collection $ids): array
    {
        return $ids->filter()->unique()->values()->all();
    }
}
