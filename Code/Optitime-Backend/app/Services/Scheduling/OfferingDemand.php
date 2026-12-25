<?php

namespace App\Services\Scheduling;

use App\Models\Course;
use App\Models\Semester;
use App\Services\Curriculum\GradeScaleResolver;
use App\Services\System\SettingsService;
use App\Support\Scheduling\Seats;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * How many students each course should expect in a term, and the sections
 * that takes: the proposal's formula (plan: DemandForecastService).
 *
 *   expected = the students the study plans send to the course this term
 *            + the students who failed it before × the repeat factor
 *   sections = expected ÷ a section's seats, rounded up, for theory and lab
 *
 * The students a plan sends: every regular student on an active account, at
 * the year they will be in that term (a year on for each academic year
 * ahead; past their programme's last year they have graduated), whose plan
 * in force (their programme's, for the year they were admitted) suggests the
 * course for that semester of the plan: semester 2y−1 in a fall term, 2y in a
 * spring term; a summer term has no plan semester. Who has passed the course
 * already is not counted.
 *
 * The failures: students still studying who have a graded seat in the course
 * that did not pass (on their own grading scheme), in a published timetable
 * of an earlier term, and no pass since. Someone the plan already sends this
 * term is counted there, not twice.
 *
 * A programme with no active plan cannot say which term a course is for. For
 * a course already offered (or asked about), its students are counted from
 * the course's department and suggested year, and the figure is marked as
 * the catalogue's.
 *
 * The seats of a section are each course's own (its largest classroom or lab
 * section), or the installation's defaults (settings, scheduling), or the
 * figure the coordinator gives for the whole run.
 */
final class OfferingDemand
{
    public const MAX_CAPACITY = 1000;

    /** Earlier terms a course's history goes back. */
    public const HISTORY = 3;

    public function __construct(
        private readonly GradeScaleResolver $scales,
        private readonly PlanCohorts $cohorts = new PlanCohorts,
    ) {}

    /** @return array{repeat_percent: int, theory_capacity: int, lab_capacity: int} */
    public static function defaults(): array
    {
        return [
            'repeat_percent' => (int) SettingsService::value('scheduling.offerings_repeat_percent'),
            'theory_capacity' => (int) SettingsService::value('scheduling.offerings_theory_capacity'),
            'lab_capacity' => (int) SettingsService::value('scheduling.offerings_lab_capacity'),
        ];
    }

    /**
     * The estimate for every course the plans and the failures bring to the
     * term, every course it already offers, and any asked about.
     *
     * @param  array{repeat_percent?: int|null, theory_capacity?: int|null, lab_capacity?: int|null}  $options
     * @param  list<string>  $also  more courses to estimate
     * @return array<string, array<string, mixed>> course id => estimate
     */
    public function estimate(Semester $term, array $options = [], array $also = []): array
    {
        $defaults = self::defaults();
        $percent = (int) max(0, min(100, $options['repeat_percent'] ?? $defaults['repeat_percent']));
        $theoryOverride = isset($options['theory_capacity']) ? (int) $options['theory_capacity'] : null;
        $labOverride = isset($options['lab_capacity']) ? (int) $options['lab_capacity'] : null;

        $position = PlanCohorts::position($term);
        $students = $this->cohorts->students($position);
        [$passed, $failed] = $this->results($term);
        $plans = $this->cohorts->plans();

        $cohorts = [];
        $inCohort = [];
        $planless = [];
        foreach ($students as $studentId => $student) {
            $programPlans = $plans[$student['program_id']] ?? null;
            if ($programPlans === null) {
                $planless[$studentId] = $student;

                continue;
            }
            $semester = PlanCohorts::semesterOf($position, $student['level']);
            if ($semester === null) {
                continue;
            }
            $plan = PlanCohorts::planFor($programPlans, $student['admitted']);
            foreach ($plan['semesters'][$semester] ?? [] as $courseId) {
                if (isset($passed[$studentId][$courseId])) {
                    continue;
                }
                $key = $student['program_id'].'|'.$student['level'];
                $cohorts[$courseId][$key] ??= [
                    'program_id' => $student['program_id'],
                    'program_code' => $student['program_code'],
                    'level' => $student['level'],
                    'plan_semester' => $semester,
                    'plan_code' => $plan['code'],
                    'catalogue' => false,
                    'students' => 0,
                ];
                $cohorts[$courseId][$key]['students']++;
                $inCohort[$courseId][$studentId] = true;
            }
        }

        $repeaters = [];
        foreach ($failed as $studentId => $courseIds) {
            if (! isset($students[$studentId])) {
                continue;
            }
            foreach (array_keys($courseIds) as $courseId) {
                if (isset($passed[$studentId][$courseId]) || isset($inCohort[$courseId][$studentId])) {
                    continue;
                }
                $repeaters[$courseId] = ($repeaters[$courseId] ?? 0) + 1;
            }
        }

        $offered = DB::table('course_offerings')->where('semester_id', $term->id)->pluck('course_id')->map(fn ($id) => (string) $id)->all();
        $courseIds = array_values(array_unique(array_merge(array_keys($cohorts), array_keys($repeaters), $offered, $also)));
        $courses = Course::query()
            ->whereIn('id', $courseIds)
            ->with(['sections:id,course_id,section_type,capacity', 'courseConstraint'])
            ->get()
            ->keyBy(fn (Course $course) => (string) $course->id);

        // Programmes with no plan: the catalogue's year, for what is offered or asked about.
        $catalogue = array_flip(array_merge($offered, $also));
        foreach ($planless as $studentId => $student) {
            foreach ($courses as $courseId => $course) {
                if (! isset($catalogue[$courseId]) || isset($passed[$studentId][$courseId])
                    || (string) $course->department_id !== (string) $student['department_id']
                    || ! $this->forYear($course, $student['level'])) {
                    continue;
                }
                $key = ($student['program_id'] ?? 'none').'|'.$student['level'];
                $cohorts[$courseId][$key] ??= [
                    'program_id' => $student['program_id'],
                    'program_code' => $student['program_code'],
                    'level' => $student['level'],
                    'plan_semester' => null,
                    'plan_code' => null,
                    'catalogue' => true,
                    'students' => 0,
                ];
                $cohorts[$courseId][$key]['students']++;
            }
        }

        $history = $this->history($term, array_keys($courses->all()));
        $estimates = [];
        foreach ($courses as $courseId => $course) {
            $groups = array_values($cohorts[$courseId] ?? []);
            usort($groups, fn ($a, $b) => [$a['level'], (string) $a['program_code']] <=> [$b['level'], (string) $b['program_code']]);
            $planStudents = array_sum(array_column($groups, 'students'));
            $failedBefore = $repeaters[$courseId] ?? 0;
            $returning = (int) ceil($failedBefore * $percent / 100);
            $expected = $planStudents + $returning;

            [$hasTheory, $hasLab] = $this->components($course);
            $theorySeats = $hasTheory ? $this->seats($course, 'room', $theoryOverride, $defaults['theory_capacity']) : null;
            $labSeats = $hasLab ? $this->seats($course, 'lab', $labOverride, $defaults['lab_capacity']) : null;

            $fromPlan = collect($groups)->contains(fn ($g) => ! $g['catalogue']);
            $estimates[$courseId] = [
                'course_id' => $courseId,
                'source' => match (true) {
                    $fromPlan => 'plan',
                    $planStudents > 0 => 'catalogue',
                    $failedBefore > 0 => 'repeaters',
                    // Nobody: neither the plans nor the failures bring anyone.
                    default => 'none',
                },
                'cohorts' => $groups,
                'plan_students' => $planStudents,
                'repeaters' => $failedBefore,
                'repeat_percent' => $percent,
                'repeaters_expected' => $returning,
                'expected' => $expected,
                'capacity' => ['theory' => $theorySeats, 'lab' => $labSeats],
                'sections' => [
                    'theory' => $theorySeats ? (int) ceil($expected / $theorySeats) : 0,
                    'lab' => $labSeats ? (int) ceil($expected / $labSeats) : 0,
                ],
                'history' => $history[$courseId] ?? [],
                'term' => ['type' => $position['type'], 'years_ahead' => $position['ahead']],
                'computed_at' => now()->toIso8601String(),
            ];
        }

        return $estimates;
    }

    /**
     * Who passed each course, and who failed it, before the term: graded
     * seats in published timetables of earlier terms, read on each student's
     * own scheme.
     *
     * @return array{0: array<string, array<string, true>>, 1: array<string, array<string, true>>}
     */
    private function results(Semester $term): array
    {
        // One complete grade per student per subject; before that migration, the graded seats.
        $rows = DB::table('final_grades as grade')
            ->join('semesters as earlier', 'earlier.id', '=', 'grade.semester_id')
            ->join('students', 'students.user_id', '=', 'grade.student_id')
            ->whereNotNull('grade.graded_at')
            ->where('earlier.start_date', '<', $this->day($term))
            ->get(['grade.student_id', 'grade.course_id', 'grade.letter as letter_grade', 'grade.total', 'students.program_id']);

        $passed = [];
        $failed = [];
        foreach ($rows as $row) {
            $studentId = (string) $row->student_id;
            $courseId = (string) $row->course_id;
            $scheme = $this->scales->forProgram($row->program_id ? (string) $row->program_id : null);
            if ($this->scales->passes($scheme, $row->letter_grade, (float) $row->total)) {
                $passed[$studentId][$courseId] = true;
            } else {
                $failed[$studentId][$courseId] = true;
            }
        }

        return [$passed, $failed];
    }

    /** The term's first day, as a date (a timestamp compares differently from one database to another). */
    private function day(Semester $term): string
    {
        return $term->start_date ? Carbon::parse($term->start_date)->toDateString() : now()->toDateString();
    }

    /** The catalogue's say on whether a course is for a year: its own year, else its year range. */
    private function forYear(Course $course, int $level): bool
    {
        if ($course->level !== null) {
            return (int) $course->level === $level;
        }
        $min = $course->courseConstraint?->min_student_year_level;
        $max = $course->courseConstraint?->max_student_year_level;
        if ($min === null && $max === null) {
            return false;
        }

        return ($min === null || $level >= (int) $min) && ($max === null || $level <= (int) $max);
    }

    /** @return array{0: bool, 1: bool} whether the course is taught in classrooms, and in labs */
    private function components(Course $course): array
    {
        $types = $course->sections->pluck('section_type')->unique()->all();
        $byCategory = Course::sectionTypesFor((string) $course->category);

        return [
            in_array('room', $byCategory, true) || in_array('room', $types, true),
            in_array('lab', $byCategory, true) || in_array('lab', $types, true),
        ];
    }

    private function seats(Course $course, string $type, ?int $override, int $default): int
    {
        if ($override !== null && $override > 0) {
            return min(self::MAX_CAPACITY, $override);
        }
        $own = (int) $course->sections->where('section_type', $type)->max('capacity');

        return max(1, min(self::MAX_CAPACITY, $own > 0 ? $own : $default));
    }

    /**
     * What each course drew when it last ran: the students seated and the
     * sections they sat in, in published timetables of earlier terms.
     *
     * @param  list<string>  $courseIds
     * @return array<string, list<array{semester_id: string, code: string, name_ar: ?string, name_en: ?string, students: int, sections: int}>>
     */
    private function history(Semester $term, array $courseIds): array
    {
        if ($courseIds === []) {
            return [];
        }
        $rows = Seats::join(DB::table('course_offerings as offering')
            ->join('semesters as earlier', 'earlier.id', '=', 'offering.semester_id')
            ->join('schedule_sessions as session', 'session.course_offering_id', '=', 'offering.id')
            ->join('semester_schedule_plans as plan', 'plan.id', '=', 'session.schedule_plan_id')
            ->leftJoin('course_section_instructors as taught', 'taught.id', '=', 'session.section_instructor_id'), 'session', type: 'left')
            ->whereIn('offering.course_id', $courseIds)
            ->where('plan.status', 'published')
            ->where('earlier.start_date', '<', $this->day($term))
            ->groupBy('offering.course_id', 'earlier.id', 'earlier.code', 'earlier.name_ar', 'earlier.name_en', 'earlier.start_date')
            ->orderByDesc('earlier.start_date')
            ->get([
                'offering.course_id', 'earlier.id as semester_id', 'earlier.code', 'earlier.name_ar', 'earlier.name_en', 'earlier.start_date',
                DB::raw('count(distinct seat.student_id) as students'),
                DB::raw('count(distinct taught.section_id) as sections'),
            ]);

        $history = [];
        foreach ($rows as $row) {
            $courseId = (string) $row->course_id;
            if (count($history[$courseId] ?? []) >= self::HISTORY) {
                continue;
            }
            $history[$courseId][] = [
                'semester_id' => (string) $row->semester_id,
                'code' => (string) $row->code,
                'name_ar' => $row->name_ar,
                'name_en' => $row->name_en,
                'students' => (int) $row->students,
                'sections' => (int) $row->sections,
            ];
        }

        return $history;
    }
}
