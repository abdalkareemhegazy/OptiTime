<?php

namespace App\Services\Scheduling;

use App\Models\ScheduleSetting;
use App\Models\Semester;
use App\Scheduling\DayMapping;
use App\Scheduling\ScheduleSettings;
use App\Scheduling\TimeGrid;
use App\Scheduling\TimeUtil;
use App\Services\ScheduleSettingsLoader;
use App\Services\SectionMeetingPlanner;
use App\Support\Database\Names;
use App\Support\Scheduling\TimetableInForce;
use App\Support\Scheduling\WeekPattern;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The teaching staff's weekly load in a term, against their limits (Phase 6,
 * step 10; the plan's `/teaching-loads` and `/instructors/{id}/load`).
 *
 * A teacher's load is the hours a week their sections take: each section as
 * long as its teaching runs (its own meetings when it states them, else the
 * course's theory or lab hours), times the teacher's share of it. Beside it,
 * the hours the timetable in force places for them, a lecture held every
 * other week counting half. Their limits are their profile's least and most
 * hours a week; the status says whether the load falls under, within or over
 * them, or that the profile sets none. A unit's sections that have no teacher
 * yet are counted apart.
 *
 * Minutes on both sides: a lecture has no standard length, so nothing here
 * counts places in the week.
 */
final class TeachingLoads
{
    public const STATUSES = ['over', 'under', 'within', 'unset'];

    private ?TimeGrid $grid = null;

    private ?ScheduleSettings $settings = null;

    private bool $settingsRead = false;

    /** @var array<string, int> each section's minutes a week, read once */
    private array $planned = [];

    /**
     * Every teacher of the departments (all of them for null) with their load
     * in the term, and the unit's totals.
     *
     * @param  list<string>|null  $departmentIds
     * @return array{published: bool, teachers: list<array<string, mixed>>, totals: array<string, int|null>}
     */
    public function report(Semester $term, ?array $departmentIds): array
    {
        if ($departmentIds === []) {
            return ['published' => false, 'teachers' => [], 'totals' => self::emptyTotals()];
        }
        $planIds = TimetableInForce::planIds($term->id);
        $published = $planIds !== [];
        $teachers = $this->teachers(fn (Builder $query) => $query->when($departmentIds !== null, fn (Builder $q) => $q->whereIn('person.department_id', $departmentIds)));
        $assignments = $this->assignments($term);
        $scheduled = $published ? $this->scheduled($this->lectures($planIds)) : null;
        $departments = Names::of('departments', $teachers->pluck('department_id'));

        $rows = [];
        foreach ($teachers as $teacher) {
            $theirs = $assignments->get($teacher->id, collect());
            // Someone no longer teaching here shows only while they still have sections.
            if ($teacher->is_active || $theirs->isNotEmpty()) {
                $rows[] = $this->row($teacher, $departments[$teacher->department_id] ?? null, $theirs, $scheduled);
            }
        }
        usort($rows, fn (array $a, array $b) => [$a['department']->code ?? '', $a['name']] <=> [$b['department']->code ?? '', $b['name']]);

        $unassigned = $this->unassigned($term, $departmentIds);
        $totals = self::emptyTotals();
        foreach ($rows as $row) {
            $totals['teachers']++;
            $totals[$row['status']]++;
            $totals['assigned_minutes'] += $row['assigned_minutes'];
            if ($published) {
                $totals['scheduled_minutes'] += $row['scheduled_minutes'];
            }
            $totals['min_minutes'] += (int) ($row['limits']['min'] ?? 0) * 60;
            $totals['max_minutes'] += (int) ($row['limits']['max'] ?? 0) * 60;
        }
        $totals['unassigned_sections'] = $unassigned->count();
        $totals['unassigned_minutes'] = $unassigned->sum($this->plannedMinutes(...));

        return ['published' => $published, 'teachers' => $rows, 'totals' => $totals];
    }

    /**
     * One teacher's load in the term, section by section, with the meetings
     * the timetable in force gives each.
     *
     * @return array<string, mixed>
     */
    public function teacher(string $teacherId, Semester $term): array
    {
        $planIds = TimetableInForce::planIds($term->id);
        $published = $planIds !== [];
        $assignments = $this->assignments($term, $teacherId)->get($teacherId, collect());
        $lectures = $this->lectures($planIds, $assignments->pluck('id')->all());
        $scheduled = $published ? $this->scheduled($lectures) : null;
        $rooms = Names::of('rooms', $lectures->pluck('room_id'));
        $courses = Names::of('courses', $assignments->pluck('course_id'));
        $lectures = $lectures->groupBy('section_instructor_id');
        $teacher = $this->teachers(fn (Builder $query) => $query->where('teacher.id', $teacherId))->first();

        return [
            'published' => $published,
            'teacher' => $this->row($teacher, Names::of('departments', [$teacher->department_id])[$teacher->department_id] ?? null, $assignments, $scheduled),
            'sections' => $assignments->map(fn (object $assignment) => [
                'id' => $assignment->section_id,
                'course' => $courses[$assignment->course_id] ?? null,
                'name' => $assignment->section_name,
                'number' => $assignment->section_number ?? $assignment->section_name,
                'component' => $assignment->component ?? ($assignment->section_type === 'lab' ? 'lab' : 'theory'),
                'role' => $assignment->role ?? 'primary',
                'share' => (float) $assignment->load_share,
                'planned_minutes' => $this->plannedMinutes($assignment),
                'assigned_minutes' => (int) round($this->plannedMinutes($assignment) * (float) $assignment->load_share),
                'scheduled_minutes' => $published ? (int) round($scheduled[$assignment->id] ?? 0) : null,
                'meetings' => $lectures->get($assignment->id, collect())
                    ->sortBy(fn (object $lecture) => [DayMapping::position($lecture->day_value), $lecture->start_time])
                    ->map(fn (object $lecture) => [
                        'day_of_week' => DayMapping::toLong($lecture->day_value),
                        'day_value' => DayMapping::toShort($lecture->day_value),
                        'start' => substr($lecture->start_time, 0, 5),
                        'end' => substr($lecture->end_time, 0, 5),
                        'weeks' => WeekPattern::normalize($lecture->week_pattern),
                        'room' => $rooms[$lecture->room_id] ?? null,
                    ])->values()->all(),
            ])->sortBy(fn (array $section) => [$section['course']->code ?? '', $section['component'], $section['number']])->values()->all(),
        ];
    }

    /** @return array<string, int|null> */
    public static function emptyTotals(): array
    {
        return [
            'teachers' => 0, 'over' => 0, 'under' => 0, 'within' => 0, 'unset' => 0,
            'assigned_minutes' => 0, 'scheduled_minutes' => null, 'min_minutes' => 0, 'max_minutes' => 0,
            'unassigned_sections' => 0, 'unassigned_minutes' => 0,
        ];
    }

    /**
     * A teacher's line: who they are, their limits, their load and its status.
     *
     * @param  Collection<int, object>  $assignments
     * @param  array<string, float>|null  $scheduled  minutes by assignment, or null with nothing in force
     * @return array<string, mixed>
     */
    private function row(object $teacher, ?object $department, Collection $assignments, ?array $scheduled): array
    {
        $min = max(0, (int) $teacher->min_work_hours_per_week);
        $max = max(0, (int) $teacher->max_work_hours_per_week);
        $load = (int) round($assignments->sum(fn (object $assignment) => $this->plannedMinutes($assignment) * (float) $assignment->load_share));

        return [
            'id' => $teacher->id,
            'name' => $teacher->name,
            'name_en' => $teacher->name_en,
            'department' => $department,
            'rank' => $teacher->academic_rank,
            'degree' => $teacher->highest_degree,
            'part_time' => (bool) $teacher->is_part_time,
            'active' => (bool) $teacher->is_active,
            'limits' => ['min' => $min ?: null, 'max' => $max ?: null],
            'assigned_minutes' => $load,
            'scheduled_minutes' => $scheduled === null ? null : (int) round($assignments->sum(fn (object $assignment) => $scheduled[$assignment->id] ?? 0)),
            'sections' => $assignments->count(),
            'courses' => $assignments->unique('course_id')->count(),
            'status' => self::status($load, $min, $max),
        ];
    }

    /** Over the most, under the least, within both, or no limits set at all. */
    public static function status(int $minutes, int $minHours, int $maxHours): string
    {
        if ($minHours <= 0 && $maxHours <= 0) {
            return 'unset';
        }
        if ($maxHours > 0 && $minutes > $maxHours * 60) {
            return 'over';
        }
        if ($minutes < $minHours * 60) {
            return 'under';
        }

        return 'within';
    }

    /** What a section's length is worked out from, beside who teaches it. */
    private const SECTION = [
        'section.course_id', 'section.section_name', 'section.section_number', 'section.component', 'section.section_type', 'section.meeting_minutes', 'section.meetings_per_week',
        'course.required_hours', 'course.room_consumed_hours', 'course.lab_consumed_hours',
    ];

    /**
     * @param  Closure(Builder): mixed  $which
     * @return Collection<int, object>
     */
    private function teachers(Closure $which): Collection
    {
        return DB::table('instructors as teacher')->join('users as person', 'person.id', '=', 'teacher.user_id')->tap($which)
            ->get([
                'teacher.id', 'person.full_name as name', 'person.name_en', 'person.department_id', 'person.is_active', 'teacher.academic_rank', 'teacher.highest_degree',
                'teacher.is_part_time', 'teacher.min_work_hours_per_week', 'teacher.max_work_hours_per_week',
            ]);
    }

    /**
     * The term's sections that are taught (not those called off), by who teaches them.
     *
     * @return Collection<string, Collection<int, object>> by teacher
     */
    private function assignments(Semester $term, ?string $teacherId = null): Collection
    {
        return $this->sections($term)
            ->join('course_section_instructors as assignment', 'assignment.section_id', '=', 'section.id')
            ->when($teacherId !== null, fn (Builder $query) => $query->where('assignment.instructor_id', $teacherId))
            ->get(['assignment.id', 'assignment.instructor_id', 'assignment.section_id', 'assignment.role', 'assignment.load_share', ...self::SECTION])
            ->groupBy('instructor_id');
    }

    /**
     * The unit's sections in the term that nobody teaches yet.
     *
     * @param  list<string>|null  $departmentIds
     * @return Collection<int, object>
     */
    private function unassigned(Semester $term, ?array $departmentIds): Collection
    {
        return $this->sections($term)
            ->leftJoin('course_section_instructors as assignment', 'assignment.section_id', '=', 'section.id')
            ->whereNull('assignment.id')
            ->when($departmentIds !== null, fn (Builder $query) => $query->whereIn('course.department_id', $departmentIds))
            ->get(['section.id as section_id', ...self::SECTION]);
    }

    private function sections(Semester $term): Builder
    {
        return DB::table('course_sections as section')->join('courses as course', 'course.id', '=', 'section.course_id')
            ->where('section.semester_id', $term->id)->where('section.status', '!=', 'cancelled');
    }

    /**
     * The lectures of the timetable in force, those of some assignments or all of them.
     *
     * @param  list<string>  $planIds
     * @param  list<string>|null  $assignmentIds
     * @return Collection<int, object>
     */
    private function lectures(array $planIds, ?array $assignmentIds = null): Collection
    {
        return DB::table('schedule_sessions')->whereIn('schedule_plan_id', $planIds)
            ->when($assignmentIds !== null, fn (Builder $query) => $query->whereIn('section_instructor_id', $assignmentIds))
            ->get(['section_instructor_id', 'room_id', 'day_value', 'start_time', 'end_time', 'week_pattern']);
    }

    /**
     * The minutes a week lectures take of each assignment: their own length, half when held every other week.
     *
     * @param  Collection<int, object>  $lectures
     * @return array<string, float>
     */
    private function scheduled(Collection $lectures): array
    {
        $minutes = [];
        foreach ($lectures as $lecture) {
            $length = max(0, TimeUtil::toMinutes(substr($lecture->end_time, 0, 5)) - TimeUtil::toMinutes(substr($lecture->start_time, 0, 5)));
            $minutes[$lecture->section_instructor_id] = ($minutes[$lecture->section_instructor_id] ?? 0) + $length * WeekPattern::weeklyShare($lecture->week_pattern);
        }

        return $minutes;
    }

    /**
     * A section's minutes a week: its own meetings when it states them, else
     * its course's theory or lab hours, on the grain of the day.
     */
    private function plannedMinutes(object $section): int
    {
        $settings = $this->settings();

        return $this->planned[$section->section_id] ??= $settings === null
            ? SectionMeetingPlanner::weeklyMinutes($section, $section)
            : (int) array_sum(SectionMeetingPlanner::meetings($section, $section, $settings, $this->grid));
    }

    private function settings(): ?ScheduleSettings
    {
        if (! $this->settingsRead) {
            $this->settingsRead = true;
            $root = ScheduleSetting::query()->with(['studyDays', 'breakTimes'])->orderBy('created_at')->first();
            if ($root) {
                $this->settings = ScheduleSettingsLoader::toScheduleSettings($root);
                $this->grid = TimeGrid::for($this->settings);
            }
        }

        return $this->settings;
    }
}
