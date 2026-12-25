<?php

namespace App\Services\Scheduling;

use App\Models\AcademicYear;
use App\Models\Semester;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Who the study plans send to a term, read one way for the offerings'
 * estimate (OfferingDemand) and for seating a version's students in its
 * sections (ScheduleSessionStudentAssignmentService).
 *
 * A student is at the year they will be in by the term: a year on for each
 * academic year ahead, and past their programme's last year they have
 * graduated. They follow the plan in force for the year they were admitted
 * (their programme's latest active plan whose year had come, else its
 * earliest), in its semester 2y−1 in a fall term and 2y in a spring term; a
 * summer term has no plan semester. An elective of a plan draws the share of
 * a year its group's hours make of the hours the group offers.
 */
final class PlanCohorts
{
    /**
     * Where the term sits: fall, spring or summer, and how many academic
     * years after the current one.
     *
     * @return array{type: string, ahead: int, current_start: int}
     */
    public static function position(Semester $term): array
    {
        $termYear = $term->academic_year_id
            ? AcademicYear::query()->whereKey($term->academic_year_id)->value('starts_on')
            : null;
        $termStart = self::startYear($termYear ?? $term->start_date);
        $currentStart = self::currentStart() ?? $termStart;

        return [
            'type' => in_array($term->type, ['fall', 'spring', 'summer'], true) ? $term->type : 'fall',
            'ahead' => max(0, (int) $termStart - (int) $currentStart),
            'current_start' => (int) $currentStart,
        ];
    }

    /** The year the current academic year began in, or else the active term's; null while there is neither. */
    public static function currentStart(): ?int
    {
        return self::startYear(AcademicYear::query()->where('is_current', true)->value('starts_on')
            ?? Semester::query()->where('is_active', true)->first()?->start_date);
    }

    /** The academic year a day is in, by the year it began: one begins in August at the earliest. */
    public static function startYear(mixed $day): ?int
    {
        if ($day === null) {
            return null;
        }
        $date = Carbon::parse($day);

        return $date->month >= 8 ? $date->year : $date->year - 1;
    }

    /** The plan semester a year is in during the term: 2y−1 in a fall term, 2y in a spring one, none in a summer one. */
    public static function semesterOf(array $position, int $level): ?int
    {
        return match ($position['type']) {
            'fall' => 2 * $level - 1,
            'spring' => 2 * $level,
            default => null,
        };
    }

    /**
     * Every student who will be studying in the term: regular, on an active
     * account, at the year they will be in by then, inside their programme.
     *
     * @param  array{type: string, ahead: int, current_start: int}  $position
     * @return array<string, array{program_id: ?string, program_code: ?string, department_id: ?string, level: int, admitted: int}>
     */
    public function students(array $position): array
    {
        $rows = DB::table('students')
            ->join('users', 'users.id', '=', 'students.user_id')
            ->leftJoin('programs', 'programs.id', '=', 'students.program_id')
            ->where('students.study_status', 'regular')
            ->where('users.is_active', true)
            ->get([
                'students.user_id', 'students.year_level', 'students.program_id', 'users.department_id',
                'programs.code as program_code', 'programs.level_thresholds', 'programs.duration_semesters',
            ]);

        $students = [];
        foreach ($rows as $row) {
            $level = (int) $row->year_level + $position['ahead'];
            $thresholds = json_decode((string) ($row->level_thresholds ?? '[]'), true);
            $years = is_array($thresholds) && $thresholds !== []
                ? count($thresholds)
                : (int) ceil(((int) ($row->duration_semesters ?? 0)) / 2);
            if ($level < 1 || ($years > 0 && $level > $years)) {
                continue;
            }
            $students[(string) $row->user_id] = [
                'program_id' => $row->program_id ? (string) $row->program_id : null,
                'program_code' => $row->program_code,
                'department_id' => $row->department_id ? (string) $row->department_id : null,
                'level' => $level,
                'admitted' => $position['current_start'] - ((int) $row->year_level - 1),
            ];
        }

        return $students;
    }

    /**
     * The active plans of each programme, oldest first: their courses by
     * semester, and which of them are electives, of which group and drawing
     * which share of a year.
     *
     * @return array<string, list<array{id: string, code: string, from: int, semesters: array<int, list<string>>, electives: array<string, array{group: string, share: float}>}>>
     */
    public function plans(): array
    {
        $plans = DB::table('study_plans')->where('status', 'active')->orderBy('effective_from_year')
            ->get(['id', 'program_id', 'code', 'effective_from_year']);
        if ($plans->isEmpty()) {
            return [];
        }
        $courses = DB::table('study_plan_courses as entry')
            ->leftJoin('study_plan_groups as grp', 'grp.id', '=', 'entry.study_plan_group_id')
            ->leftJoin('courses', 'courses.id', '=', 'entry.course_id')
            ->whereIn('entry.study_plan_id', $plans->pluck('id'))
            ->get(['entry.study_plan_id', 'entry.course_id', 'entry.recommended_semester', 'entry.study_plan_group_id',
                'grp.type as group_type', 'grp.min_credit_hours', 'courses.credit_hours']);

        $byPlan = [];
        $groups = [];
        foreach ($courses as $row) {
            $planId = (string) $row->study_plan_id;
            if ($row->recommended_semester !== null) {
                $byPlan[$planId]['semesters'][(int) $row->recommended_semester][] = (string) $row->course_id;
            }
            if (str_ends_with((string) $row->group_type, 'elective')) {
                $group = (string) $row->study_plan_group_id;
                $groups[$group]['needed'] = (int) $row->min_credit_hours;
                $groups[$group]['offered'] = ($groups[$group]['offered'] ?? 0) + (int) $row->credit_hours;
                $byPlan[$planId]['electives'][(string) $row->course_id] = $group;
            }
        }

        $result = [];
        foreach ($plans as $plan) {
            $planId = (string) $plan->id;
            $electives = [];
            foreach ($byPlan[$planId]['electives'] ?? [] as $courseId => $group) {
                $offered = $groups[$group]['offered'] ?? 0;
                $electives[$courseId] = [
                    'group' => $group,
                    'share' => $offered > 0 ? min(1.0, $groups[$group]['needed'] / $offered) : 1.0,
                ];
            }
            $result[(string) $plan->program_id][] = [
                'id' => $planId,
                'code' => (string) $plan->code,
                'from' => (int) $plan->effective_from_year,
                'semesters' => $byPlan[$planId]['semesters'] ?? [],
                'electives' => $electives,
            ];
        }

        return $result;
    }

    /**
     * The plan in force for those admitted in a year: the latest whose year
     * has come, else the earliest.
     *
     * @param  list<array{id: string, code: string, from: int}>  $plans  oldest first
     * @return array{id: string, code: string, from: int, semesters: array<int, list<string>>, electives: array<string, array{group: string, share: float}>}
     */
    public static function planFor(array $plans, int $admitted): array
    {
        $chosen = $plans[0];
        foreach ($plans as $plan) {
            if ($plan['from'] <= $admitted) {
                $chosen = $plan;
            }
        }

        return $chosen;
    }
}
