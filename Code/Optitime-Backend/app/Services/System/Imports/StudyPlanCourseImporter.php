<?php

namespace App\Services\System\Imports;

use App\Models\StudyPlan;
use App\Models\StudyPlanCourse;
use App\Models\StudyPlanGroup;
use App\Models\User;
use App\Services\Curriculum\StudyPlans;
use App\Support\Access\Reach;
use Illuminate\Database\Eloquent\Model;

/**
 * A study plan's courses from a spreadsheet, one course a row: the plan (by
 * its code, a draft), the group, the course, and the semester (and year) it
 * is suggested for. The group is found by its name in either language or by
 * its type; a type the plan has no group of yet makes one with the usual
 * name. A course already in the plan is moved to the row's group and
 * semester when the import is asked to update.
 */
final class StudyPlanCourseImporter extends Importer
{
    public function type(): string
    {
        return 'study_plan_courses';
    }

    public function permission(): string
    {
        return 'study_plans.update';
    }

    public function fields(): array
    {
        return [
            'plan_code' => ['required' => true, 'synonyms' => ['plan', 'study plan', 'الخطة', 'رمز الخطة'], 'example' => 'BSE-2026'],
            'group' => ['required' => true, 'synonyms' => ['requirement', 'group name', 'المجموعة', 'نوع المتطلب', 'المتطلب'], 'example' => 'major_required'],
            'course_code' => ['required' => true, 'synonyms' => ['course', 'المقرر', 'رمز المقرر'], 'example' => 'SW101'],
            'course_department' => ['synonyms' => ['course department', 'department', 'قسم المقرر', 'القسم'], 'example' => ''],
            'recommended_semester' => ['synonyms' => ['semester', 'term', 'الفصل', 'الفصل المقترح'], 'example' => '1'],
            'recommended_level' => ['synonyms' => ['year', 'level', 'السنة', 'المستوى'], 'example' => ''],
        ];
    }

    public function prepare(ImportContext $context): void
    {
        CourseLookup::prepare($context);
        $plans = [];
        foreach (StudyPlan::query()->with('program:id,department_id')->get(['id', 'code', 'status', 'program_id']) as $plan) {
            $plans[mb_strtolower((string) $plan->code)] = [
                'id' => (string) $plan->id,
                'status' => (string) $plan->status,
                'department_id' => (string) $plan->program?->department_id,
            ];
        }
        $context->remember('plans', $plans);
        $this->rememberGroups($context);
    }

    public function check(array $values, ImportContext $context): array
    {
        $errors = [];
        $data = [];

        $data['plan_id'] = null;
        $plan = $context->lookup('plans', mb_strtolower(trim($values['plan_code'] ?? '')));
        if (trim($values['plan_code'] ?? '') === '') {
            $errors['plan_code'] = 'required';
        } elseif (! $plan) {
            $errors['plan_code'] = 'not_found';
        } elseif ($plan['status'] !== 'draft') {
            $errors['plan_code'] = 'plan_locked';
        } elseif ($context->actor && ! Reach::covers($context->actor, 'study_plans.update', $plan['department_id'])) {
            $errors['plan_code'] = 'outside_reach';
        } else {
            $data['plan_id'] = $plan['id'];
        }

        // The group: one of the plan's by name or type, or a type to start a group of.
        $data['group_id'] = null;
        $data['group_type'] = null;
        $groupText = Importer::normalize($values['group'] ?? '');
        if ($groupText === '') {
            $errors['group'] = 'required';
        } elseif ($data['plan_id']) {
            $data['group_id'] = $context->lookup('groups', $data['plan_id'].'|'.$groupText);
            if (! $data['group_id']) {
                $data['group_type'] = self::typeOf($groupText);
                if (! $data['group_type']) {
                    $errors['group'] = 'group_not_found';
                }
            }
        }

        // The plan's own permission decides; the course need only exist.
        $data['course_id'] = CourseLookup::find($values, 'course_code', 'course_department', $context, $errors, null);
        $data['recommended_semester'] = self::integer($values['recommended_semester'] ?? '', 1, StudyPlans::MAX_SEMESTER, false, $errors, 'recommended_semester');
        $data['recommended_level'] = self::integer($values['recommended_level'] ?? '', 1, StudyPlans::MAX_LEVEL, false, $errors, 'recommended_level');
        $data['recommended_level'] ??= $data['recommended_semester'] ? (int) ceil($data['recommended_semester'] / 2) : null;

        $data['plan_course_key'] = $data['plan_id'] && $data['course_id'] ? $data['plan_id'].'|'.$data['course_id'] : null;

        return [$data, $errors];
    }

    public function existing(array $data, ImportContext $context): ?Model
    {
        if (! $data['plan_course_key']) {
            return null;
        }

        return StudyPlanCourse::query()->where('study_plan_id', $data['plan_id'])->where('course_id', $data['course_id'])->first();
    }

    public function create(array $data, ImportContext $context, User $actor): Model
    {
        $groupId = $this->groupFor($data, $context);
        $sort = (int) StudyPlanCourse::query()->where('study_plan_group_id', $groupId)->max('sort');

        return StudyPlanCourse::query()->create([
            'study_plan_id' => $data['plan_id'],
            'study_plan_group_id' => $groupId,
            'course_id' => $data['course_id'],
            'recommended_semester' => $data['recommended_semester'],
            'recommended_level' => $data['recommended_level'],
            'sort' => $sort + 1,
        ]);
    }

    public function update(Model $record, array $data, ImportContext $context, User $actor): void
    {
        /** @var StudyPlanCourse $record */
        $record->forceFill(array_filter([
            'study_plan_group_id' => $this->groupFor($data, $context),
            'recommended_semester' => $data['recommended_semester'],
            'recommended_level' => $data['recommended_level'],
        ], fn ($v) => $v !== null))->save();
    }

    /** The row's group, made with the usual name when the plan has none of that type yet. */
    private function groupFor(array $data, ImportContext $context): string
    {
        if ($data['group_id']) {
            return $data['group_id'];
        }
        // A group started by an earlier row of this file.
        $known = $context->lookup('groups', $data['plan_id'].'|'.$data['group_type']);
        if ($known) {
            return $known;
        }
        [$ar, $en] = StudyPlans::DEFAULT_NAMES[$data['group_type']];
        $group = StudyPlanGroup::query()->create([
            'study_plan_id' => $data['plan_id'],
            'type' => $data['group_type'],
            'name_ar' => $ar,
            'name_en' => $en,
            'min_credit_hours' => 0,
            'sort' => (int) StudyPlanGroup::query()->where('study_plan_id', $data['plan_id'])->max('sort') + 1,
        ]);
        $this->rememberGroups($context);

        return (string) $group->id;
    }

    /** "plan id|name, type or usual name" => group id; the first group of a type answers for it. */
    private function rememberGroups(ImportContext $context): void
    {
        $map = [];
        foreach (StudyPlanGroup::query()->orderBy('sort')->get(['id', 'study_plan_id', 'type', 'name_ar', 'name_en']) as $group) {
            foreach ([$group->name_ar, $group->name_en] as $name) {
                $map[$group->study_plan_id.'|'.Importer::normalize((string) $name)] ??= (string) $group->id;
            }
            $map[$group->study_plan_id.'|'.Importer::normalize((string) $group->type)] ??= (string) $group->id;
            [$ar, $en] = StudyPlans::DEFAULT_NAMES[$group->type] ?? ['', ''];
            foreach ([$ar, $en] as $name) {
                if ($name !== '') {
                    $map[$group->study_plan_id.'|'.Importer::normalize($name)] ??= (string) $group->id;
                }
            }
        }
        $context->remember('groups', $map);
    }

    /** A group type named by its code or its usual name, in either language. */
    private static function typeOf(string $normalized): ?string
    {
        foreach (StudyPlans::DEFAULT_NAMES as $type => [$ar, $en]) {
            if (in_array($normalized, [Importer::normalize($type), Importer::normalize($ar), Importer::normalize($en)], true)) {
                return $type;
            }
        }

        return null;
    }
}
