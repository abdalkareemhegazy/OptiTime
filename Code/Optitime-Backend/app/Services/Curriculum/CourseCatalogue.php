<?php

namespace App\Services\Curriculum;

use App\Services\CourseStructureService;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Courses as the catalogue and the screens that build on it read them: each
 * with who may take it, what it requires and what counts for it, its syllabus'
 * and its plans' figures, and its sections of one term with who teaches them
 * and the lectures hanging off each.
 *
 * The whole catalogue and one course are the same reading, of rows. The other
 * courses a course names, it names by id: the catalogue has them all.
 */
final class CourseCatalogue
{
    private const COURSE = [
        'id', 'department_id', 'code', 'name_ar', 'name_en', 'required_hours', 'room_consumed_hours', 'lab_consumed_hours',
        'has_lab_component', 'credit_hours', 'category', 'level', 'description_ar', 'description_en', 'grading_mode',
        'is_repeatable', 'is_active',
    ];

    private const SECTION = [
        'id', 'course_id', 'section_name', 'section_number', 'component', 'section_type', 'capacity', 'meetings_per_week', 'meeting_minutes', 'status',
    ];

    public function __construct(private readonly CourseStructureService $structure) {}

    /**
     * Every course of these departments, or of all of them.
     *
     * @param  list<string>|null  $departmentIds
     * @param  string|null  $semesterId  the term whose sections they carry
     * @return list<array<string, mixed>>
     */
    public function whole(?array $departmentIds, ?string $semesterId): array
    {
        return $this->read(fn (Builder $courses) => $courses->when($departmentIds !== null, fn (Builder $query) => $query->whereIn('department_id', $departmentIds)), $semesterId);
    }

    /** @return array<string, mixed> */
    public function one(string $id, ?string $semesterId): array
    {
        return $this->read(fn (Builder $courses) => $courses->where('id', $id), $semesterId)[0];
    }

    /**
     * @param  Closure(Builder): Builder  $which
     * @return list<array<string, mixed>>
     */
    private function read(Closure $which, ?string $semesterId): array
    {
        $courses = $which(DB::table('courses'))->orderBy('created_at')->orderBy('id')->get(self::COURSE);
        $ids = $courses->pluck('id')->all();
        $limits = DB::table('course_constraints')->whereIn('course_id', $ids)
            ->get(['course_id', 'min_student_year_level', 'max_student_year_level'])->keyBy('course_id');
        $requirements = $this->requirements($ids);
        $equivalents = $this->equivalents($ids);
        $sections = $this->sections($ids, $semesterId);
        $count = fn (string $table, string $column) => DB::table($table)->whereIn($column, $ids)
            ->groupBy($column)->selectRaw("$column as course_id, count(*) as total")->pluck('total', 'course_id');
        $components = $count('course_assessment_components', 'course_id');
        $plans = $count('study_plan_courses', 'course_id');
        $requiredBy = $count('course_prerequisites', 'prerequisite_course_id');
        $topics = DB::table('course_topics')->whereIn('course_id', $ids)
            ->groupBy('course_id')->selectRaw('course_id, count(*) as total, max(week_no) as last_week')->get()->keyBy('course_id');

        return $courses->map(function (object $course) use ($limits, $requirements, $equivalents, $sections, $components, $plans, $requiredBy, $topics) {
            $own = $sections[$course->id] ?? [];
            $limit = $limits->get($course->id);

            return [
                'has_lab_component' => (bool) $course->has_lab_component,
                'is_repeatable' => (bool) $course->is_repeatable,
                'is_active' => (bool) $course->is_active,
            ] + (array) $course + [
                'course_constraint' => $limit === null ? null : [
                    'min_student_year_level' => $limit->min_student_year_level,
                    'max_student_year_level' => $limit->max_student_year_level,
                ],
                'requirements' => $requirements[$course->id] ?? ['prerequisites' => [], 'corequisites' => []],
                'equivalencies' => $equivalents[$course->id] ?? [],
                // Its usual grade components: how many, none meaning the standard four.
                'assessment_template_count' => $components[$course->id] ?? 0,
                'topics_count' => $topics->get($course->id)?->total ?? 0,
                'topics_last_week' => $topics->get($course->id)?->last_week,
                // What keeps it from being deleted: the plans it is in, and the courses that ask for it first.
                'study_plans_count' => $plans[$course->id] ?? 0,
                'required_by_count' => $requiredBy[$course->id] ?? 0,
                'sections' => $own,
            ] + $this->sum($own);
        })->all();
    }

    /**
     * Both kinds in their groups: every group needed, any one course of a group.
     *
     * @param  list<string>  $ids
     * @return array<string, array{prerequisites: list<list<array<string, mixed>>>, corequisites: list<list<array<string, mixed>>>}>
     */
    private function requirements(array $ids): array
    {
        $groups = [];
        foreach (DB::table('course_prerequisites')->whereIn('course_id', $ids)->orderBy('group_no')->orderBy('created_at')->orderBy('id')
            ->get(['course_id', 'prerequisite_course_id', 'type', 'group_no', 'min_grade']) as $row) {
            $groups[$row->course_id][$row->type][$row->group_no][] = ['course_id' => $row->prerequisite_course_id, 'min_grade' => $row->min_grade];
        }

        return array_map(fn (array $kinds) => [
            'prerequisites' => array_values($kinds['prerequisite'] ?? []),
            'corequisites' => array_values($kinds['corequisite'] ?? []),
        ], $groups);
    }

    /**
     * Each course's equivalents, with how each counts seen from its side.
     *
     * @param  list<string>  $ids
     * @return array<string, list<array{course_id: string, direction: string, notes: ?string}>>
     */
    private function equivalents(array $ids): array
    {
        $out = [];
        $rows = DB::table('course_equivalencies as pair')
            ->join('courses as course', 'course.id', '=', 'pair.course_id')
            ->join('courses as equivalent', 'equivalent.id', '=', 'pair.equivalent_course_id')
            ->whereIn('pair.course_id', $ids)->orWhereIn('pair.equivalent_course_id', $ids)
            ->get(['pair.course_id', 'pair.equivalent_course_id', 'pair.is_bidirectional', 'pair.notes', 'course.code', 'equivalent.code as equivalent_code']);
        foreach ($rows as $pair) {
            $both = $pair->is_bidirectional ? 'both' : null;
            $out[$pair->course_id]["$pair->equivalent_code $pair->equivalent_course_id"] = ['course_id' => $pair->equivalent_course_id, 'direction' => $both ?? 'counts_for_this', 'notes' => $pair->notes];
            $out[$pair->equivalent_course_id]["$pair->code $pair->course_id"] = ['course_id' => $pair->course_id, 'direction' => $both ?? 'counts_for_other', 'notes' => $pair->notes];
        }

        return array_map(function (array $byCode) {
            ksort($byCode, SORT_NATURAL | SORT_FLAG_CASE);

            return array_values($byCode);
        }, $out);
    }

    /**
     * Each course's sections of the term, in the order they were made, with
     * their teachers and what hangs off each.
     *
     * @param  list<string>  $courseIds
     * @return array<string, list<array<string, mixed>>>
     */
    private function sections(array $courseIds, ?string $semesterId): array
    {
        $sections = DB::table('course_sections')->where('semester_id', $semesterId)->whereIn('course_id', $courseIds)
            ->orderBy('created_at')->orderBy('id')->get(self::SECTION);
        $teams = DB::table('course_section_instructors as taught')->join('course_sections as section', 'section.id', '=', 'taught.section_id')
            ->where('section.semester_id', $semesterId)->whereIn('section.course_id', $courseIds)
            ->orderBy('taught.created_at')->orderBy('taught.id')
            ->get(['taught.id', 'taught.section_id', 'taught.instructor_id']);
        $usage = count($courseIds) > 1 ? $this->structure->termUsage($semesterId) : $this->structure->assignmentUsage($teams->pluck('id')->all());
        $teams = $teams->groupBy('section_id');

        $out = [];
        foreach ($sections as $section) {
            $assignments = ($teams->get($section->id) ?? collect())->map(fn (object $taught) => [
                'id' => $taught->id,
                'instructor_id' => $taught->instructor_id,
                'sessions_count' => $usage[$taught->id]['sessions'] ?? 0,
                'published_sessions_count' => $usage[$taught->id]['published'] ?? 0,
                'graded_count' => $usage[$taught->id]['graded'] ?? 0,
            ])->all();
            $courseId = $section->course_id;
            unset($section->course_id);
            $out[$courseId][] = (array) $section + ['assignments' => $assignments] + $this->sum($assignments);
        }

        return $out;
    }

    /**
     * What a course's sections, or a section's teachers, hold between them.
     *
     * @param  list<array<string, mixed>>  $parts
     * @return array{sessions_count: int, published_sessions_count: int, graded_count: int}
     */
    private function sum(array $parts): array
    {
        return [
            'sessions_count' => array_sum(array_column($parts, 'sessions_count')),
            'published_sessions_count' => array_sum(array_column($parts, 'published_sessions_count')),
            'graded_count' => array_sum(array_column($parts, 'graded_count')),
        ];
    }
}
