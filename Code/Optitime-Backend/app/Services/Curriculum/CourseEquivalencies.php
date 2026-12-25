<?php

namespace App\Services\Curriculum;

use App\Models\Course;
use App\Models\CourseEquivalency;
use App\Models\CoursePrerequisite;
use App\Models\User;
use App\Support\Access\Reach;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Course equivalencies (plan: `CourseEquivalency`, `EquivalencyController`).
 *
 * Seen from one course, each equivalent course counts one of three ways:
 * - `both`: passing either counts as passing the other;
 * - `counts_for_this`: passing the other course counts for this one, not the
 *   other way round (an old course, say, for the one that replaced it);
 * - `counts_for_other`: passing this course counts for the other one.
 *
 * Stored as the plan has it: a row (course, equivalent, bidirectional) means
 * passing the equivalent counts for the course, and when bidirectional also
 * the other way round. A pair has one row, whichever course it was written
 * from. Only a pair written down counts: equivalencies do not chain.
 */
final class CourseEquivalencies
{
    public const DIRECTIONS = ['both', 'counts_for_this', 'counts_for_other'];

    public const MAX_PER_COURSE = 30;

    public const MAX_NOTES = 500;

    /**
     * A course's equivalent courses, from its side, by code.
     *
     * @return list<array{course_id: string, code: string, name_ar: ?string, name_en: ?string, is_active: bool, department: ?array, direction: string, notes: ?string}>
     */
    public function forCourse(string $courseId): array
    {
        $rows = CourseEquivalency::query()
            ->where('course_id', $courseId)
            ->orWhere('equivalent_course_id', $courseId)
            ->with([
                'course:id,code,name_ar,name_en,is_active,department_id',
                'course.department:id,code,name_ar,name_en',
                'equivalentCourse:id,code,name_ar,name_en,is_active,department_id',
                'equivalentCourse.department:id,code,name_ar,name_en',
            ])
            ->get();

        return $this->fromRows($courseId, $rows);
    }

    /**
     * The same, from rows already loaded (with `course` and `equivalentCourse`).
     *
     * @param  iterable<CourseEquivalency>  $rows
     */
    public function fromRows(string $courseId, iterable $rows): array
    {
        $items = [];
        foreach ($rows as $row) {
            $mine = (string) $row->course_id === $courseId;
            $other = $mine ? $row->equivalentCourse : $row->course;
            if ($other === null) {
                continue;
            }
            $items[] = [
                'course_id' => (string) $other->id,
                'code' => (string) $other->code,
                'name_ar' => $other->name_ar,
                'name_en' => $other->name_en,
                'is_active' => $other->is_active !== false,
                'department_id' => (string) $other->department_id,
                'department' => $other->relationLoaded('department') && $other->department ? [
                    'code' => (string) $other->department->code,
                    'name_ar' => $other->department->name_ar,
                    'name_en' => $other->department->name_en,
                ] : null,
                'direction' => $row->is_bidirectional ? 'both' : ($mine ? 'counts_for_this' : 'counts_for_other'),
                'notes' => $row->notes,
            ];
        }
        usort($items, fn ($a, $b) => strnatcasecmp($a['code'], $b['code']));

        return $items;
    }

    /** @return list<string> the ids of every course equivalent to this one, whichever way */
    public function idsFor(string $courseId): array
    {
        return collect($this->forCourse($courseId))->pluck('course_id')->all();
    }

    /**
     * A course's equivalencies from a request, checked. Refused per item with
     * a reason the screen translates, under `equivalencies`,
     * `equivalencies.{i}.course_id`, `.direction` or `.notes`: `too_many`,
     * `missing`, `self`, `duplicate`, `requirement` (one requires the other),
     * `direction`, `notes`, `reach` (another department's course the person
     * may not change).
     *
     * @param  list<string>|null  $requirementIds  the course's requirements when they are being saved with it; else its saved ones
     * @return list<array{course_id: string, direction: string, notes: ?string}>
     */
    public function resolve(?Course $course, mixed $items, ?User $user = null, ?array $requirementIds = null): array
    {
        $items = is_array($items) ? array_values($items) : [];
        $errors = [];
        if (count($items) > self::MAX_PER_COURSE) {
            throw ValidationException::withMessages(['equivalencies' => ['too_many']]);
        }

        $courseId = $course ? (string) $course->id : null;
        $ids = collect($items)->map(fn ($item) => is_array($item) ? (string) ($item['course_id'] ?? '') : '')->filter()->unique()->values();
        $known = Course::query()->whereIn('id', $ids)->get(['id', 'department_id'])->keyBy(fn ($c) => (string) $c->id);
        $requirementIds ??= $courseId
            ? CoursePrerequisite::query()->where('course_id', $courseId)->pluck('prerequisite_course_id')->map(fn ($id) => (string) $id)->all()
            : [];
        // Courses that require this one.
        $requiredBy = $courseId
            ? CoursePrerequisite::query()->where('prerequisite_course_id', $courseId)->pluck('course_id')->map(fn ($id) => (string) $id)->all()
            : [];
        $stored = $courseId ? collect($this->forCourse($courseId))->keyBy('course_id') : collect();

        $clean = [];
        $seen = [];
        foreach ($items as $i => $item) {
            $id = is_array($item) ? (string) ($item['course_id'] ?? '') : '';
            $path = "equivalencies.$i";
            $other = $known->get($id);
            if ($id === '' || ! $other) {
                $errors["$path.course_id"][] = 'missing';

                continue;
            }
            if ($id === $courseId) {
                $errors["$path.course_id"][] = 'self';

                continue;
            }
            if (isset($seen[$id])) {
                $errors["$path.course_id"][] = 'duplicate';

                continue;
            }
            $seen[$id] = true;
            if (in_array($id, $requirementIds, true) || in_array($id, $requiredBy, true)) {
                $errors["$path.course_id"][] = 'requirement';

                continue;
            }
            $direction = (string) ($item['direction'] ?? 'both');
            if (! in_array($direction, self::DIRECTIONS, true)) {
                $errors["$path.direction"][] = 'direction';

                continue;
            }
            $notes = trim((string) ($item['notes'] ?? ''));
            if (mb_strlen($notes) > self::MAX_NOTES) {
                $errors["$path.notes"][] = 'notes';

                continue;
            }
            $entry = ['course_id' => $id, 'direction' => $direction, 'notes' => $notes !== '' ? $notes : null];
            // Another department's course, changed: that department is the person's to change too.
            $before = $stored->get($id);
            $changed = $before === null || $before['direction'] !== $direction || ($before['notes'] ?? null) !== $entry['notes'];
            if ($changed && $user && ! Reach::covers($user, 'courses.update', (string) $other->department_id)) {
                $errors["$path.course_id"][] = 'reach';

                continue;
            }
            $clean[] = $entry;
        }

        // Taking one away changes the other course too.
        if ($user) {
            foreach ($stored as $id => $before) {
                if (! isset($seen[$id]) && ! Reach::covers($user, 'courses.update', (string) $before['department_id'])) {
                    $errors['equivalencies'][] = 'reach';
                    break;
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $clean;
    }

    /**
     * Replaces every equivalency the course takes part in.
     *
     * @param  list<array{course_id: string, direction: string, notes: ?string}>  $items
     */
    public function sync(Course $course, array $items): void
    {
        $id = (string) $course->id;
        CourseEquivalency::query()->where('course_id', $id)->orWhere('equivalent_course_id', $id)->delete();
        foreach ($items as $item) {
            // Written so that the course the other counts for comes first.
            [$target, $counts] = $item['direction'] === 'counts_for_other'
                ? [$item['course_id'], $id]
                : [$id, $item['course_id']];
            CourseEquivalency::query()->create([
                'course_id' => $target,
                'equivalent_course_id' => $counts,
                'is_bidirectional' => $item['direction'] === 'both',
                'notes' => $item['notes'],
            ]);
        }
    }

    /**
     * Course id → the courses whose pass counts for it.
     *
     * @param  list<string>|null  $courseIds  only these courses' pairs; null for all
     * @return array<string, list<string>>
     */
    public function countsFor(?array $courseIds = null): array
    {
        $query = CourseEquivalency::query();
        if ($courseIds !== null) {
            if ($courseIds === []) {
                return [];
            }
            $query->where(fn ($q) => $q->whereIn('course_id', $courseIds)->orWhereIn('equivalent_course_id', $courseIds));
        }
        $map = [];
        foreach ($query->get(['course_id', 'equivalent_course_id', 'is_bidirectional']) as $row) {
            $map[(string) $row->course_id][] = (string) $row->equivalent_course_id;
            if ($row->is_bidirectional) {
                $map[(string) $row->equivalent_course_id][] = (string) $row->course_id;
            }
        }

        return $map;
    }

    /**
     * A course's equivalencies in course codes, for the audit trail:
     * `["⇄ SW110", "← SW101", "→ SW120 · replaced by it in 2026"]`.
     *
     * @return list<string>
     */
    public function summary(string $courseId): array
    {
        $arrows = ['both' => '⇄', 'counts_for_this' => '←', 'counts_for_other' => '→'];

        return array_map(
            fn (array $item) => $arrows[$item['direction']].' '.$item['code'].($item['notes'] ? ' · '.$item['notes'] : ''),
            $this->forCourse($courseId),
        );
    }

    /**
     * Every pair touching the given courses, for the map.
     *
     * @param  list<string>  $courseIds
     * @return Collection<int, CourseEquivalency>
     */
    public function pairsTouching(array $courseIds): Collection
    {
        if ($courseIds === []) {
            return collect();
        }

        return CourseEquivalency::query()
            ->where(fn ($q) => $q->whereIn('course_id', $courseIds)->orWhereIn('equivalent_course_id', $courseIds))
            ->with([
                'course:id,code,name_ar,name_en,is_active,department_id',
                'equivalentCourse:id,code,name_ar,name_en,is_active,department_id',
            ])
            ->get();
    }
}
