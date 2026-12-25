<?php

namespace App\Services\Curriculum;

use App\Exceptions\BusinessRuleException;
use App\Models\Course;
use App\Models\StudyPlan;
use App\Models\StudyPlanCourse;
use App\Models\StudyPlanGroup;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Study plans as they are written (plan: `CloneStudyPlanAction`,
 * `ActivateStudyPlanAction`, `SyncPlanCoursesAction`); `StudyPlanReader` is
 * how they are read, and `StudyPlanReport` what each still lacks.
 *
 * A draft's groups and courses are saved whole, keeping the ids of those
 * sent back with one. Only a draft changes: an active plan is what its
 * students follow, so it is changed by making a new version from it and
 * activating that, which retires the old one for the same admission year.
 */
final class StudyPlans
{
    public const MAX_GROUPS = 30;

    public const MAX_COURSES = 300;

    public const MAX_SEMESTER = 20;

    public const MAX_LEVEL = 10;

    public const MAX_TOTAL_HOURS = 400;

    public const MAX_GROUP_HOURS = 300;

    /**
     * What a plan needs of its programme, loaded as one relation wherever a
     * plan is: a narrower copy loaded first would be the one kept, and the
     * header and the report would read it.
     */
    public const PROGRAM = 'program:id,code,name_ar,name_en,department_id,total_credit_hours,duration_semesters,max_duration_semesters';

    /** The names a group of each type starts with: [ar, en]. */
    public const DEFAULT_NAMES = [
        'university_required' => ['متطلبات الجامعة الإجبارية', 'University requirements'],
        'university_elective' => ['متطلبات الجامعة الاختيارية', 'University electives'],
        'faculty_required' => ['متطلبات الكلية الإجبارية', 'Faculty requirements'],
        'faculty_elective' => ['متطلبات الكلية الاختيارية', 'Faculty electives'],
        'major_required' => ['متطلبات التخصص الإجبارية', 'Major requirements'],
        'major_elective' => ['متطلبات التخصص الاختيارية', 'Major electives'],
        'free_elective' => ['مقررات حرة', 'Free electives'],
    ];

    public function __construct(private readonly StudyPlanReport $report) {}

    /* ---- Changing a draft ------------------------------------------------------------------- */

    public function assertDraft(StudyPlan $plan): void
    {
        if ($plan->status !== 'draft') {
            throw BusinessRuleException::of('CUR_PLAN_LOCKED', 409, details: ['status' => (string) $plan->status]);
        }
    }

    /**
     * A plan's groups and courses from a request, checked. Reasons, under
     * `groups`, `groups.{g}.{field}` or `groups.{g}.courses.{c}.{field}`:
     * `too_many`, `too_many_courses`, `missing`, `duplicate`, `type`,
     * `required`, `too_long`, `hours`, `semester`, `level`.
     *
     * @param  array<string, string>  $added  the ids of the courses drawn with it, by the key it names them with
     * @return list<array{id: ?string, type: string, name_ar: string, name_en: string, min_credit_hours: int, courses: list<array{id: ?string, course_id: string, recommended_semester: ?int, recommended_level: ?int}>}>
     */
    public function resolveContent(StudyPlan $plan, mixed $groups, array $added = []): array
    {
        $groups = is_array($groups) ? array_values($groups) : [];
        if (count($groups) > self::MAX_GROUPS) {
            throw ValidationException::withMessages(['groups' => ['too_many']]);
        }
        $courseCount = array_sum(array_map(fn ($g) => is_array($g) && is_array($g['courses'] ?? null) ? count($g['courses']) : 0, $groups));
        if ($courseCount > self::MAX_COURSES) {
            throw ValidationException::withMessages(['groups' => ['too_many_courses']]);
        }

        $ownGroups = StudyPlanGroup::query()->where('study_plan_id', $plan->id)->pluck('id')->map(fn ($id) => (string) $id)->flip();
        $ownEntries = StudyPlanCourse::query()->where('study_plan_id', $plan->id)->pluck('id')->map(fn ($id) => (string) $id)->flip();
        $idOf = function (mixed $item) use ($added): string {
            $id = is_array($item) && is_string($item['course_id'] ?? null) ? $item['course_id'] : '';

            return $added[$id] ?? $id;
        };
        $courseIds = collect($groups)->flatMap(fn ($g) => is_array($g['courses'] ?? null) ? $g['courses'] : [])
            ->map($idOf)->filter()->unique()->values();
        $known = Course::query()->whereIn('id', $courseIds)->pluck('id')->map(fn ($id) => (string) $id)->flip();

        $int = fn ($value) => $value === null || $value === '' ? null : filter_var($value, FILTER_VALIDATE_INT);
        $errors = [];
        $clean = [];
        $seenGroups = [];
        $seenEntries = [];
        $seenCourses = [];
        foreach ($groups as $g => $group) {
            $group = is_array($group) ? $group : [];
            $path = "groups.$g";
            $id = ($group['id'] ?? null) ? (string) $group['id'] : null;
            if ($id !== null) {
                if (! $ownGroups->has($id)) {
                    $errors["$path.id"][] = 'missing';
                } elseif (isset($seenGroups[$id])) {
                    $errors["$path.id"][] = 'duplicate';
                }
                $seenGroups[$id] = true;
            }
            $type = (string) ($group['type'] ?? '');
            if (! in_array($type, StudyPlanGroup::TYPES, true)) {
                $errors["$path.type"][] = 'type';
            }
            $names = [];
            foreach (['name_ar', 'name_en'] as $field) {
                $names[$field] = trim((string) ($group[$field] ?? ''));
                if ($names[$field] === '') {
                    $errors["$path.$field"][] = 'required';
                } elseif (mb_strlen($names[$field]) > 150) {
                    $errors["$path.$field"][] = 'too_long';
                }
            }
            $min = $int($group['min_credit_hours'] ?? 0);
            if ($min === false || $min === null || $min < 0 || $min > self::MAX_GROUP_HOURS) {
                $errors["$path.min_credit_hours"][] = 'hours';
            }

            $courses = [];
            foreach (array_values(is_array($group['courses'] ?? null) ? $group['courses'] : []) as $c => $item) {
                $item = is_array($item) ? $item : [];
                $cpath = "$path.courses.$c";
                $entryId = ($item['id'] ?? null) ? (string) $item['id'] : null;
                if ($entryId !== null) {
                    if (! $ownEntries->has($entryId)) {
                        $errors["$cpath.id"][] = 'missing';
                    } elseif (isset($seenEntries[$entryId])) {
                        $errors["$cpath.id"][] = 'duplicate';
                    }
                    $seenEntries[$entryId] = true;
                }
                $courseId = $idOf($item);
                if ($courseId === '' || ! $known->has($courseId)) {
                    $errors["$cpath.course_id"][] = 'missing';
                } elseif (isset($seenCourses[$courseId])) {
                    $errors["$cpath.course_id"][] = 'duplicate';
                }
                $seenCourses[$courseId] = true;
                $semester = $int($item['recommended_semester'] ?? null);
                if ($semester === false || ($semester !== null && ($semester < 1 || $semester > self::MAX_SEMESTER))) {
                    $errors["$cpath.recommended_semester"][] = 'semester';
                }
                $level = $int($item['recommended_level'] ?? null);
                if ($level === false || ($level !== null && ($level < 1 || $level > self::MAX_LEVEL))) {
                    $errors["$cpath.recommended_level"][] = 'level';
                }
                $courses[] = [
                    'id' => $entryId,
                    'course_id' => $courseId,
                    'recommended_semester' => $semester ?: null,
                    // A year follows from the semester when none is given: two a year.
                    'recommended_level' => $level ?: ($semester ? (int) ceil($semester / 2) : null),
                ];
            }

            $clean[] = [
                'id' => $id,
                'type' => $type,
                'name_ar' => $names['name_ar'],
                'name_en' => $names['name_en'],
                'min_credit_hours' => (int) $min,
                'courses' => $courses,
            ];
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $clean;
    }

    /** Replaces a draft's groups and courses; those sent with an id keep it. */
    public function syncContent(StudyPlan $plan, array $groups): void
    {
        $keptGroups = [];
        $groupIds = [];
        foreach (array_values($groups) as $g => $group) {
            $values = [
                'type' => $group['type'],
                'name_ar' => $group['name_ar'],
                'name_en' => $group['name_en'],
                'min_credit_hours' => $group['min_credit_hours'],
                'sort' => $g + 1,
            ];
            if ($group['id'] !== null) {
                StudyPlanGroup::query()->where('study_plan_id', $plan->id)->whereKey($group['id'])->update($values);
                $groupIds[$g] = $group['id'];
            } else {
                $groupIds[$g] = (string) StudyPlanGroup::query()->create($values + ['study_plan_id' => $plan->id])->id;
            }
            $keptGroups[] = $groupIds[$g];
        }

        $keptEntries = collect($groups)->flatMap(fn ($g) => $g['courses'])->pluck('id')->filter()->values()->all();
        // Stale rows first, so a course moved in this save never meets its old row.
        StudyPlanCourse::query()->where('study_plan_id', $plan->id)->whereNotIn('id', $keptEntries)->delete();
        foreach (array_values($groups) as $g => $group) {
            foreach (array_values($group['courses']) as $c => $item) {
                $values = [
                    'study_plan_group_id' => $groupIds[$g],
                    'course_id' => $item['course_id'],
                    'recommended_semester' => $item['recommended_semester'],
                    'recommended_level' => $item['recommended_level'],
                    'sort' => $c + 1,
                ];
                if ($item['id'] !== null) {
                    StudyPlanCourse::query()->where('study_plan_id', $plan->id)->whereKey($item['id'])->update($values);
                } else {
                    StudyPlanCourse::query()->create($values + ['study_plan_id' => $plan->id]);
                }
            }
        }
        StudyPlanGroup::query()->where('study_plan_id', $plan->id)->whereNotIn('id', $keptGroups)->delete();
        $plan->touch();
    }

    /**
     * Its courses' codes, by id.
     *
     * @return array<string, string>
     */
    public function codes(StudyPlan $plan): array
    {
        return Course::query()->whereIn('id', StudyPlanCourse::query()->where('study_plan_id', $plan->id)->select('course_id'))
            ->orderBy('code')->pluck('code', 'id')->all();
    }

    /** The usual groups, empty, for a new plan that asks for them. */
    public function addStandardGroups(StudyPlan $plan): void
    {
        foreach (array_keys(self::DEFAULT_NAMES) as $i => $type) {
            [$ar, $en] = self::DEFAULT_NAMES[$type];
            StudyPlanGroup::query()->create([
                'study_plan_id' => $plan->id,
                'type' => $type,
                'name_ar' => $ar,
                'name_en' => $en,
                'min_credit_hours' => 0,
                'sort' => $i + 1,
            ]);
        }
    }

    /* ---- Versions ----------------------------------------------------------------------------- */

    /** A new draft from a plan: its header (with what is given instead) and all of its content. */
    public function clone(StudyPlan $from, array $header): StudyPlan
    {
        return DB::transaction(function () use ($from, $header) {
            $plan = StudyPlan::query()->create([
                'program_id' => $from->program_id,
                'code' => $header['code'],
                'name_ar' => $header['name_ar'] ?? $from->name_ar,
                'name_en' => $header['name_en'] ?? $from->name_en,
                'effective_from_year' => $header['effective_from_year'] ?? $from->effective_from_year,
                'total_credit_hours' => $header['total_credit_hours'] ?? $from->total_credit_hours,
                'notes' => $header['notes'] ?? null,
                'status' => 'draft',
                'cloned_from_id' => $from->id,
            ]);
            foreach ($from->groups()->with('courses')->get() as $group) {
                $copy = StudyPlanGroup::query()->create([
                    'study_plan_id' => $plan->id,
                    'type' => $group->type,
                    'name_ar' => $group->name_ar,
                    'name_en' => $group->name_en,
                    'min_credit_hours' => $group->min_credit_hours,
                    'sort' => $group->sort,
                ]);
                foreach ($group->courses as $entry) {
                    StudyPlanCourse::query()->create([
                        'study_plan_id' => $plan->id,
                        'study_plan_group_id' => $copy->id,
                        'course_id' => $entry->course_id,
                        'recommended_semester' => $entry->recommended_semester,
                        'recommended_level' => $entry->recommended_level,
                        'sort' => $entry->sort,
                    ]);
                }
            }

            return $plan;
        });
    }

    /**
     * Approves a draft for its programme's students from its admission year.
     * The plan already active for that year, if any, is retired. Refused with
     * `CUR_PLAN_INVALID` and the report's errors while there are any.
     *
     * @return StudyPlan|null the plan it replaced
     */
    public function activate(StudyPlan $plan, User $user): ?StudyPlan
    {
        return DB::transaction(function () use ($plan, $user) {
            $plan = StudyPlan::query()->lockForUpdate()->findOrFail($plan->id);
            $this->assertDraft($plan);
            $report = $this->report->of($plan);
            if ($report['errors'] !== []) {
                throw BusinessRuleException::of('CUR_PLAN_INVALID', 422, details: ['errors' => $report['errors']]);
            }
            $replaced = StudyPlan::query()
                ->where('program_id', $plan->program_id)
                ->where('effective_from_year', $plan->effective_from_year)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();
            $replaced?->forceFill(['status' => 'archived'])->save();
            $plan->forceFill(['status' => 'active', 'approved_by' => $user->id, 'approved_at' => now()])->save();

            return $replaced;
        });
    }
}
