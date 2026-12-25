<?php

namespace App\Services\System\Imports;

use App\Models\Course;
use App\Support\Access\Reach;

/**
 * Finds a course named in a row by its code, and its department only when
 * two departments use the same code; for the imports that refer to existing
 * courses (equivalencies, syllabi).
 */
final class CourseLookup
{
    /** Loads the courses once per import run. */
    public static function prepare(ImportContext $context): void
    {
        $context->remember('departments', DepartmentLookup::map());
        $byCode = [];
        $byDepartment = [];
        $departmentOf = [];
        foreach (Course::query()->get(['id', 'department_id', 'code']) as $course) {
            $code = mb_strtolower(trim((string) $course->code));
            $byCode[$code][] = (string) $course->id;
            $byDepartment[$course->department_id.'|'.$code] = (string) $course->id;
            $departmentOf[(string) $course->id] = (string) $course->department_id;
        }
        $context->remember('courses_by_code', $byCode);
        $context->remember('courses', $byDepartment);
        $context->remember('course_departments', $departmentOf);
    }

    /**
     * The course a row names, or null with the problem in `$errors`:
     * `required`, `not_found`, `ambiguous_course` (two departments share the
     * code and none is given), or `outside_reach` (a department the person
     * importing may not change).
     *
     * @param  array<string, string>  $values
     * @param  array<string, string>  $errors
     */
    public static function find(array $values, string $codeField, string $departmentField, ImportContext $context, array &$errors, ?string $reachPermission = 'courses.update'): ?string
    {
        $code = mb_strtolower(trim($values[$codeField] ?? ''));
        if ($code === '') {
            $errors[$codeField] = 'required';

            return null;
        }
        $departmentText = trim($values[$departmentField] ?? '');
        if ($departmentText !== '') {
            $departmentId = $context->lookup('departments', Importer::normalize($departmentText));
            if (! $departmentId) {
                $errors[$departmentField] = 'not_found';

                return null;
            }
            $id = $context->lookup('courses', $departmentId.'|'.$code);
        } else {
            $matches = $context->lookup('courses_by_code', $code) ?? [];
            if (count($matches) > 1) {
                $errors[$codeField] = 'ambiguous_course';

                return null;
            }
            $id = $matches[0] ?? null;
        }
        if (! $id) {
            $errors[$codeField] = 'not_found';

            return null;
        }
        // A whole-institution role reaches every department.
        if ($reachPermission && $context->actor && ! Reach::covers($context->actor, $reachPermission, $context->lookup('course_departments', $id))) {
            $errors[$codeField] = 'outside_reach';

            return null;
        }

        return $id;
    }
}
