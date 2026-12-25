<?php

namespace App\Services\Curriculum;

use App\Models\Course;
use App\Models\CoursePrerequisite;
use App\Models\StudyPlan;
use App\Models\StudyPlanCourse;
use App\Models\StudyPlanGroup;
use Illuminate\Support\Collection;

/**
 * What stands in the way of a study plan, and what is worth a second look
 * (plan: `StudyPlanValidator`).
 *
 * Errors stop it being approved: nothing in it (`empty`), a group whose
 * courses do not add up to its hours (`group_short`), an archived course in a
 * required group (`archived_required`).
 *
 * Warnings do not: a required group holding more than its hours, since every
 * course of it is taken (`group_over`); the groups not adding up to the
 * plan's hours (`total_mismatch`), or the plan to its programme's
 * (`program_total`); an archived elective (`archived_elective`); a required
 * course with no term (`unplaced`), one past the programme's length
 * (`beyond_duration`); a prerequisite, or an equivalent of it, missing from
 * the plan (`prerequisite_missing`) or placed no earlier than the course
 * (`prerequisite_order`), a co-requisite placed later (`corequisite_order`).
 *
 * Each names what it is about: `course_id`, with the course's code, or
 * `group`, with its names.
 */
final class StudyPlanReport
{
    /** A group's courses, with what is checked and shown of each. */
    public const COURSES = 'courses.course:id,code,name_ar,name_en,credit_hours,category,level,is_active,department_id';

    public function __construct(private readonly CourseEquivalencies $equivalencies) {}

    /**
     * @param  array<string, mixed>|null  $needs  what its courses require, read with other plans' (`needs`)
     * @return array{errors: list<array<string, mixed>>, warnings: list<array<string, mixed>>}
     */
    public function of(StudyPlan $plan, ?array $needs = null): array
    {
        $plan->loadMissing([StudyPlans::PROGRAM, 'groups.'.self::COURSES]);
        $placed = $plan->groups->flatMap(fn (StudyPlanGroup $group) => $group->courses)->keyBy('course_id');

        return [
            'errors' => [
                ...$placed->isEmpty() ? [['code' => 'empty']] : [],
                ...$plan->groups->filter(fn (StudyPlanGroup $group) => $this->hoursOf($group) < $group->min_credit_hours)
                    ->map(fn (StudyPlanGroup $group) => $this->group('group_short', $group)),
                ...$this->archived($plan, required: true),
            ],
            'warnings' => [
                ...$plan->groups->filter(fn (StudyPlanGroup $group) => StudyPlanGroup::isRequired($group->type) && $this->hoursOf($group) > $group->min_credit_hours)
                    ->map(fn (StudyPlanGroup $group) => $this->group('group_over', $group)),
                ...$this->archived($plan, required: false),
                ...$this->hours($plan),
                ...$this->terms($plan),
                ...$this->order($placed, $needs ?? $this->needs($placed->keys()->all())),
            ],
        ];
    }

    /**
     * What some courses require, and what counts for each thing required.
     *
     * @param  list<string>  $courseIds
     * @return array{rows: Collection<string, Collection<int, CoursePrerequisite>>, counts_for: array<string, list<string>>, codes: array<string, string>}
     */
    public function needs(array $courseIds): array
    {
        $rows = CoursePrerequisite::query()->whereIn('course_id', $courseIds)->orderBy('group_no')->get(['course_id', 'prerequisite_course_id', 'type', 'group_no']);
        $required = $rows->pluck('prerequisite_course_id')->unique()->values();

        return [
            'rows' => $rows->groupBy('course_id'),
            'counts_for' => $this->equivalencies->countsFor($required->all()),
            'codes' => Course::query()->whereIn('id', $required)->pluck('code', 'id')->all(),
        ];
    }

    private function hoursOf(StudyPlanGroup $group): int
    {
        return (int) $group->courses->sum(fn (StudyPlanCourse $entry) => (int) $entry->course?->credit_hours);
    }

    /** @return array<string, mixed> */
    private function group(string $code, StudyPlanGroup $group): array
    {
        return [
            'code' => $code,
            'group' => $group->id,
            'name_ar' => $group->name_ar,
            'name_en' => $group->name_en,
            'min' => $group->min_credit_hours,
            'available' => $this->hoursOf($group),
        ];
    }

    /** @return array<string, mixed> */
    private function course(string $code, StudyPlanCourse $entry): array
    {
        return ['code' => $code, 'course_id' => $entry->course_id, 'course' => (string) $entry->course?->code];
    }

    /** @return Collection<int, array<string, mixed>> */
    private function archived(StudyPlan $plan, bool $required): Collection
    {
        return $plan->groups->filter(fn (StudyPlanGroup $group) => StudyPlanGroup::isRequired($group->type) === $required)
            ->flatMap(fn (StudyPlanGroup $group) => $group->courses)
            ->filter(fn (StudyPlanCourse $entry) => $entry->course?->is_active === false)
            ->map(fn (StudyPlanCourse $entry) => $this->course($required ? 'archived_required' : 'archived_elective', $entry));
    }

    /**
     * The hours the groups ask for, the plan's, and its programme's.
     *
     * @return list<array<string, mixed>>
     */
    private function hours(StudyPlan $plan): array
    {
        $groups = (int) $plan->groups->sum('min_credit_hours');
        $program = (int) $plan->program?->total_credit_hours;

        return [
            ...$plan->groups->isNotEmpty() && $groups !== $plan->total_credit_hours
                ? [['code' => 'total_mismatch', 'total' => $plan->total_credit_hours, 'groups' => $groups]] : [],
            ...$program > 0 && $program !== $plan->total_credit_hours
                ? [['code' => 'program_total', 'plan' => $plan->total_credit_hours, 'program' => $program]] : [],
        ];
    }

    /**
     * Required courses with no term, and courses after the programme's last.
     *
     * @return list<array<string, mixed>>
     */
    private function terms(StudyPlan $plan): array
    {
        $last = (int) $plan->program?->duration_semesters;
        $required = $plan->groups->filter(fn (StudyPlanGroup $group) => StudyPlanGroup::isRequired($group->type));

        return [
            ...$required->flatMap(fn (StudyPlanGroup $group) => $group->courses->whereNull('recommended_semester'))
                ->map(fn (StudyPlanCourse $entry) => $this->course('unplaced', $entry)),
            ...$plan->groups->flatMap(fn (StudyPlanGroup $group) => $group->courses)
                ->filter(fn (StudyPlanCourse $entry) => $last > 0 && $entry->recommended_semester > $last)
                ->map(fn (StudyPlanCourse $entry) => $this->course('beyond_duration', $entry)
                    + ['semester' => $entry->recommended_semester, 'duration' => $last]),
        ];
    }

    /**
     * The requirements of its courses against the order it puts them in: of a
     * requirement's alternatives, and what counts for each, one is enough.
     *
     * @param  Collection<string, StudyPlanCourse>  $placed
     * @param  array<string, mixed>  $needs
     * @return list<array<string, mixed>>
     */
    private function order(Collection $placed, array $needs): array
    {
        $found = [];
        foreach ($placed as $courseId => $entry) {
            $semester = $entry->recommended_semester;
            $groups = $needs['rows']->get($courseId, collect())->groupBy(fn (CoursePrerequisite $need) => $need->type.'|'.$need->group_no);
            foreach ($groups as $group) {
                $before = $group->first()->type === 'prerequisite';
                $ids = $group->pluck('prerequisite_course_id');
                $there = $placed->only($ids->flatMap(fn (string $id) => [$id, ...$needs['counts_for'][$id] ?? []])->all());
                $said = ['needs' => $ids->map(fn (string $id) => $needs['codes'][$id] ?? '')->all()];
                if ($there->isEmpty()) {
                    if ($before) {
                        $found[] = $this->course('prerequisite_missing', $entry) + $said;
                    }

                    continue;
                }
                $first = $there->pluck('recommended_semester')->filter()->min();
                if ($semester === null || $first === null || $first < $semester || (! $before && $first === $semester)) {
                    continue;
                }
                $found[] = $this->course($before ? 'prerequisite_order' : 'corequisite_order', $entry) + $said
                    + ['semester' => $semester, 'needs_semester' => $first];
            }
        }

        return $found;
    }
}
