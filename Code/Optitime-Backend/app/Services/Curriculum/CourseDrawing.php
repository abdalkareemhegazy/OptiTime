<?php

namespace App\Services\Curriculum;

use App\Models\Course;
use App\Models\CoursePrerequisite;
use App\Services\AuditLogger;
use App\Support\Access\Reach;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Courses and the lines between them as they were drawn on a board: the ones
 * added, the requirements of every course a line was drawn to or taken from,
 * and the equivalents tied or untied. Written inside the transaction of what
 * was drawn on (`RequirementsDrawing`, `StudyPlanDrawing`), all or nothing.
 *
 * A course added in the drawing is named by the key the drawing gave it until
 * it has an id. A problem is said where it was drawn, with the reasons the
 * screen knows: `requirements.3.prerequisites.0.1.course`, `courses.0.code`,
 * `equivalents.2.other`.
 */
final class CourseDrawing
{
    /** A whole study plan, pasted at once. */
    private const MAX_COURSES = 120;

    public const MAX_CHANGED = 500;

    /** @var array<string, Course> the courses the drawing names, by the id or the key it names them with */
    private array $named = [];

    public function __construct(
        private readonly CourseRequirements $requirements,
        private readonly CourseEquivalencies $equivalencies,
    ) {}

    /**
     * What a drawing holds of courses and lines, checked.
     *
     * @param  array<string, mixed>  $also  the rules of what else it holds
     * @return array<string, mixed>
     */
    public function checked(Request $request, array $also): array
    {
        $request->merge(['courses' => array_map(
            fn ($course) => is_array($course) ? ['code' => strtoupper(trim((string) ($course['code'] ?? '')))] + $course : $course,
            (array) $request->input('courses', []),
        )]);
        $group = ['list', 'max:'.CourseRequirements::MAX_GROUPS];
        $items = ['list', 'min:1', 'max:'.CourseRequirements::MAX_PER_GROUP];

        $drawn = $request->validate($also + [
            'courses' => ['present', 'list', 'max:'.self::MAX_COURSES],
            'courses.*.key' => ['required', 'string', 'max:40', 'distinct'],
            'courses.*.code' => ['required', 'string', 'max:50'],
            'courses.*.name_ar' => ['required', 'string', 'max:190'],
            'courses.*.name_en' => ['required', 'string', 'max:190'],
            'courses.*.required_hours' => ['required', 'integer', 'min:1', 'max:'.Course::MAX_HOURS],
            'courses.*.credit_hours' => ['required', 'integer', 'min:0', 'max:'.Course::MAX_CREDIT_HOURS],
            'courses.*.category' => ['required', Rule::in(Course::CATEGORIES)],
            'courses.*.level' => ['nullable', 'integer', 'min:1', 'max:'.Course::MAX_LEVEL],
            'requirements' => ['present', 'list', 'max:'.self::MAX_CHANGED],
            'requirements.*.course' => ['required', 'string', 'distinct'],
            'requirements.*.prerequisites' => ['present', ...$group],
            'requirements.*.prerequisites.*' => $items,
            'requirements.*.prerequisites.*.*.course' => ['required', 'string'],
            'requirements.*.prerequisites.*.*.min_grade' => ['nullable', 'string', 'max:3'],
            'requirements.*.corequisites' => ['present', ...$group],
            'requirements.*.corequisites.*' => $items,
            'requirements.*.corequisites.*.*.course' => ['required', 'string'],
            'equivalents' => ['present', 'list', 'max:'.self::MAX_CHANGED],
            'equivalents.*.course' => ['required', 'string'],
            'equivalents.*.other' => ['required', 'string', 'different:equivalents.*.course'],
            // None unties them.
            'equivalents.*.direction' => ['present', 'nullable', Rule::in(CourseEquivalencies::DIRECTIONS)],
        ]);
        // A course says its department only where the drawing may hold another's.
        $fields = array_flip(['key', 'code', 'name_ar', 'name_en', 'required_hours', 'credit_hours', 'category', 'level',
            ...array_key_exists('courses.*.department_id', $also) ? ['department_id'] : []]);
        $drawn['courses'] = array_map(fn (array $course) => array_intersect_key($course, $fields), $drawn['courses']);

        return $drawn;
    }

    /**
     * The courses added, each in the department it says or else the one given.
     *
     * @param  list<array<string, mixed>>  $courses
     * @return array<string, string> their ids, by the key each was drawn under
     */
    public function add(Request $request, array $courses, string $departmentId): array
    {
        $there = [];
        $errors = [];
        foreach ($courses as $at => $drawn) {
            $department = $drawn['department_id'] ?? $departmentId;
            if (! Reach::covers($request->user(), 'courses.create', $department)) {
                $errors["courses.$at.department_id"] = ['reach'];
            }
            if (isset($there[$place = $department.' '.$drawn['code']])
                || Course::query()->where('department_id', $department)->where('code', $drawn['code'])->exists()) {
                $errors["courses.$at.code"] = ['taken'];
            }
            $there[$place] = true;
        }
        $this->refuse($errors);

        foreach ($courses as $drawn) {
            $course = Course::query()->create([
                'department_id' => $drawn['department_id'] ?? $departmentId,
                'name_ar' => trim($drawn['name_ar']),
                'name_en' => trim($drawn['name_en']),
                'has_lab_component' => false,
            ] + array_intersect_key($drawn, array_flip(['code', 'required_hours', 'credit_hours', 'category', 'level'])));
            $this->named[$drawn['key']] = $course;
            AuditLogger::log($request->user(), 'courses.create', Course::class, $course->id, ['code' => $course->code, 'sections' => 0], $request);
        }

        return array_map(fn (Course $course) => (string) $course->id, $this->named);
    }

    /**
     * Finds every course the drawing names, and refuses to change one the
     * person may not.
     *
     * @param  array<string, mixed>  $drawn
     * @param  array<string, list<string>>  $changed  what else of the drawing changes courses: names, by its list
     */
    public function name(Request $request, array $drawn, array $changed = []): void
    {
        $changed += [
            'requirements' => array_column($drawn['requirements'], 'course'),
            'equivalents' => array_column($drawn['equivalents'], 'course'),
        ];
        $needed = collect($drawn['requirements'])->flatMap(fn (array $one) => [...$one['prerequisites'], ...$one['corequisites']])->flatten(1)->pluck('course');
        $ids = collect($changed)->flatten()->concat($needed)->concat(array_column($drawn['equivalents'], 'other'))
            ->unique()->diff(array_keys($this->named))->values();
        $this->named += Course::query()->whereKey($ids)->get()->keyBy('id')->all();

        $errors = [];
        foreach ($changed as $list => $names) {
            foreach ($names as $at => $name) {
                $course = $this->named[$name] ?? null;
                $reason = match (true) {
                    $course === null => 'missing',
                    ! Reach::covers($request->user(), 'courses.update', $course->department_id) => 'reach',
                    default => null,
                };
                if ($reason !== null) {
                    $errors["$list.$at.course"] = [$reason];
                }
            }
        }
        $this->refuse($errors);
    }

    public function named(string $name): Course
    {
        return $this->named[$name];
    }

    /**
     * The lines, once every course has been named. What is untied goes first
     * and what is tied comes last: one line may have taken the other's place.
     *
     * @param  array<string, mixed>  $drawn
     */
    public function tieAll(Request $request, array $drawn): void
    {
        $this->tie($request, array_filter($drawn['equivalents'], fn (array $pair) => $pair['direction'] === null));
        $this->require($request, $drawn['requirements']);
        $this->tie($request, array_filter($drawn['equivalents'], fn (array $pair) => $pair['direction'] !== null));
    }

    /**
     * Each course's requirements, whole. What was taken away goes first, from
     * all of them, so a line turned round is no loop on the way.
     *
     * @param  list<array{course: string, prerequisites: list<list<array<string, mixed>>>, corequisites: list<list<array<string, mixed>>>}>  $changed
     */
    private function require(Request $request, array $changed): void
    {
        $before = [];
        foreach ($changed as $at => $drawn) {
            $course = $this->named[$drawn['course']];
            $before[$at] = $this->requirements->summary($course);
            $stays = [];
            foreach (['prerequisite' => $drawn['prerequisites'], 'corequisite' => $drawn['corequisites']] as $type => $groups) {
                foreach (array_merge(...$groups) as $item) {
                    $stays[$type.' '.($this->named[$item['course']]->id ?? '')] = true;
                }
            }
            CoursePrerequisite::query()->where('course_id', $course->id)->get()
                ->reject(fn (CoursePrerequisite $row) => isset($stays[$row->type.' '.$row->prerequisite_course_id]))
                ->each(fn (CoursePrerequisite $row) => $row->delete());
        }

        foreach ($changed as $at => $drawn) {
            $course = $this->named[$drawn['course']];
            $asked = fn (array $groups) => array_map(fn (array $group) => array_map(fn (array $item) => [
                'course_id' => $this->named[$item['course']]->id ?? '',
                'min_grade' => $item['min_grade'] ?? null,
            ], $group), $groups);
            try {
                $this->requirements->sync($course, ...$this->requirements->resolve($course, [
                    'prerequisites' => $asked($drawn['prerequisites']),
                    'corequisites' => $asked($drawn['corequisites']),
                ]));
            } catch (ValidationException $wrong) {
                throw $this->at("requirements.$at.", $wrong);
            }
            $after = $this->requirements->summary($course);
            if ($after !== $before[$at]) {
                $this->record('courses.requirements', $course, $request, $before[$at], $after);
            }
        }
    }

    /** @param  array<int, array{course: string, other: string, direction: ?string}>  $pairs */
    private function tie(Request $request, array $pairs): void
    {
        foreach ($pairs as $at => ['course' => $name, 'other' => $otherName, 'direction' => $direction]) {
            $course = $this->named[$name];
            $other = $this->named[$otherName]->id ?? '';
            $before = $this->equivalencies->summary($course->id);
            $stored = collect($this->equivalencies->forCourse($course->id))->keyBy('course_id');
            $items = $stored->except($other)->values()->all();
            if ($direction !== null) {
                $items[] = ['course_id' => $other, 'direction' => $direction, 'notes' => $stored[$other]['notes'] ?? null];
            }
            try {
                $this->equivalencies->sync($course, $this->equivalencies->resolve($course, $items, $request->user()));
            } catch (ValidationException $wrong) {
                throw ValidationException::withMessages(["equivalents.$at.other" => [head(head($wrong->errors()))]]);
            }
            $after = $this->equivalencies->summary($course->id);
            if ($after !== $before) {
                $this->record('courses.equivalencies', $course, $request, ['equivalencies' => $before], ['equivalencies' => $after]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @param  array<string, mixed>  $said
     */
    public function record(string $action, Course $course, Request $request, array $before, array $after, array $said = []): void
    {
        AuditLogger::record(
            action: $action,
            user: $request->user(),
            entity: Course::class,
            entityId: $course->id,
            payload: ['code' => $course->code] + $said,
            request: $request,
            before: $before,
            after: $after,
        );
    }

    /** A course's own refusal, said of the place in the drawing it came from. */
    private function at(string $place, ValidationException $wrong): ValidationException
    {
        return ValidationException::withMessages(collect($wrong->errors())
            ->mapWithKeys(fn (array $reasons, string $field) => [$place.str_replace('.course_id', '.course', $field) => $reasons])
            ->all());
    }

    /** @param  array<string, list<string>>  $errors */
    private function refuse(array $errors): void
    {
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
