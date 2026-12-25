<?php

namespace App\Services\Curriculum;

use App\Exceptions\BusinessRuleException;
use App\Models\Course;
use App\Models\Department;
use App\Support\Access\Reach;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * What was drawn on a department's requirements map, saved together or not at
 * all: courses added, courses moved to another year, and the lines between
 * them (`CourseDrawing`).
 */
final class RequirementsDrawing
{
    public function __construct(
        private readonly RequirementsMap $map,
        private readonly CourseDrawing $courses,
    ) {}

    /** The department drawn on. */
    public function save(Request $request): string
    {
        $departmentId = (string) $request->validate(['department_id' => ['required', 'uuid', 'exists:departments,id']])['department_id'];
        Reach::assertCovers($request->user(), 'courses.update', $departmentId);
        $drawn = $this->courses->checked($request, [
            'stamp' => ['required', 'string'],
            'years' => ['present', 'list', 'max:'.CourseDrawing::MAX_CHANGED],
            'years.*.course' => ['required', 'uuid', 'distinct'],
            'years.*.level' => ['present', 'nullable', 'integer', 'min:1', 'max:'.Course::MAX_LEVEL],
        ]);
        if ($drawn['courses'] !== []) {
            Reach::assertCovers($request->user(), 'courses.create', $departmentId);
        }

        DB::transaction(function () use ($request, $departmentId, $drawn) {
            // One drawing of a department is saved at a time, and only over the map it was drawn on.
            Department::query()->whereKey($departmentId)->lockForUpdate()->first();
            if ($this->map->stamp($departmentId) !== $drawn['stamp']) {
                throw BusinessRuleException::of('CUR_MAP_CHANGED', 409);
            }
            $this->courses->add($request, $drawn['courses'], $departmentId);
            $this->courses->name($request, $drawn, ['years' => array_column($drawn['years'], 'course')]);
            $this->move($request, $drawn['years']);
            $this->courses->tieAll($request, $drawn);
        });

        return $departmentId;
    }

    /** @param  list<array{course: string, level: ?int}>  $years */
    private function move(Request $request, array $years): void
    {
        foreach ($years as ['course' => $name, 'level' => $level]) {
            $course = $this->courses->named($name);
            $before = ['level' => $course->level];
            if ($before['level'] === $level) {
                continue;
            }
            $course->update(['level' => $level]);
            $this->courses->record('courses.update', $course, $request, $before, ['level' => $level], ['fields' => ['level']]);
        }
    }
}
