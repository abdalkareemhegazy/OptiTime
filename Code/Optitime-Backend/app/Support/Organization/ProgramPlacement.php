<?php

namespace App\Support\Organization;

use App\Models\Program;
use App\Models\Student;

/**
 * Which programme a student is in, decided the same way wherever a student is
 * made or changed (the students screen, the spreadsheet import).
 *
 * - A programme named outright must belong to the student's department; when
 *   no department is given, the department follows the programme.
 * - A closed programme takes nobody new, though those already in it stay.
 * - With no programme named, a student keeps theirs while it still fits their
 *   department. A new student, or one moved to another department, is put in
 *   that department's only open programme; when it has several, a person has
 *   to choose, and when it has none, the student waits without one.
 *
 * `resolve()` returns the department and programme to store, or the reason it
 * cannot: `not_found`, `other_department`, `closed` or `choose`.
 */
final class ProgramPlacement
{
    /**
     * @return array{department_id: ?string, program: ?Program, error: ?string}
     */
    public static function resolve(
        ?Student $student,
        bool $departmentGiven,
        ?string $departmentId,
        bool $programGiven,
        ?string $programId,
    ): array {
        $currentDepartment = $student?->user?->department_id;
        $currentProgram = $student?->program_id;
        $department = $departmentGiven ? ($departmentId ?: null) : $currentDepartment;

        if ($programGiven && $programId) {
            $program = Program::query()->find($programId);
            if (! $program) {
                return self::refused('not_found', $department);
            }
            if (! $departmentGiven || ! $departmentId) {
                $department = $program->department_id;
            } elseif ($departmentId !== $program->department_id) {
                return self::refused('other_department', $department);
            }
            if (! $program->is_active && $program->id !== $currentProgram) {
                return self::refused('closed', $department);
            }

            return ['department_id' => $department, 'program' => $program, 'error' => null];
        }

        if ($programGiven) {
            // Taken out of any programme on purpose.
            return ['department_id' => $department, 'program' => null, 'error' => null];
        }

        $current = $currentProgram ? Program::query()->find($currentProgram) : null;
        $moved = $student === null || $department !== $currentDepartment;
        if (! $moved) {
            return ['department_id' => $department, 'program' => $current, 'error' => null];
        }
        if ($current && $current->department_id === $department) {
            return ['department_id' => $department, 'program' => $current, 'error' => null];
        }
        if (! $department) {
            return ['department_id' => null, 'program' => null, 'error' => null];
        }
        if ($sole = Program::soleOpenFor($department)) {
            return ['department_id' => $department, 'program' => $sole, 'error' => null];
        }
        $open = Program::query()->where('department_id', $department)->where('is_active', true)->count();

        return $open > 1
            ? self::refused('choose', $department)
            : ['department_id' => $department, 'program' => null, 'error' => null];
    }

    /** @return array{department_id: ?string, program: null, error: string} */
    private static function refused(string $reason, ?string $department): array
    {
        return ['department_id' => $department, 'program' => null, 'error' => $reason];
    }
}
