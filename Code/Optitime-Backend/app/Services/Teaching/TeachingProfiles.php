<?php

namespace App\Services\Teaching;

use App\Models\Course;
use App\Models\Instructor;
use App\Models\InstructorQualifiedCourse;
use App\Models\Specialization;
use App\Models\User;
use App\Scheduling\DayMapping;
use App\Services\NotificationDispatchService;
use App\Support\Access\Reach;
use App\Support\Teaching\TeachingLoads;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The teaching staff's profile (Phase 6, step 1): the academic side of a
 * teacher — rank, degree, specialization, part-time, proctoring, the weekly
 * hour limits, the office and office hours — and the courses each can teach,
 * the parts of each (theory, lab) and how much they would like to.
 *
 * Whoever keeps the profiles (`instructors.manage`, within its reach) sets
 * the profile and the courses; the teacher keeps their office hours and says
 * their preference for each course. The engine, the substitutes of a leave
 * and the section assignments read it in the steps that follow.
 */
final class TeachingProfiles
{
    public const MAX_OFFICE_SLOTS = 12;

    public const MAX_COURSES = 200;

    /** More degrees than anyone holds. */
    public const MAX_DEGREES = 8;

    public function __construct(private readonly NotificationDispatchService $dispatch) {}

    /** What the profile screens offer: the ranks with their usual hours, the degrees, the parts. */
    public function options(): array
    {
        return [
            'ranks' => array_map(
                fn (string $rank, array $hours) => ['key' => $rank, 'min_hours' => $hours[0], 'max_hours' => $hours[1]],
                array_keys(Instructor::RANKS),
                Instructor::RANKS,
            ),
            'degrees' => Instructor::DEGREES,
            'components' => Instructor::COMPONENTS,
            'days' => DayMapping::WEEK,
            'limits' => ['office_slots' => self::MAX_OFFICE_SLOTS, 'courses' => self::MAX_COURSES, 'weekly_hours' => 60],
            'specializations' => Specialization::query()->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name_ar', 'name_en']),
        ];
    }

    /** @return array<string, mixed> */
    public function present(Instructor $instructor, ?User $viewer = null): array
    {
        $instructor->loadMissing(['user.department.faculty', 'specialization']);
        $instructor->loadMissing(['qualifiedCourses.course.department', 'qualifiedCourses.setter']);
        $listed = $instructor->qualifiedCourses;
        $user = $instructor->user;
        $held = TeachingLoads::coursesOf((string) $instructor->id);
        $load = TeachingLoads::of((string) $instructor->id)[(string) $instructor->id] ?? ['sections' => 0, 'planned_sections' => 0, 'hours' => 0];
        $min = (int) $instructor->min_work_hours_per_week;
        $max = (int) $instructor->max_work_hours_per_week;

        $qualified = $listed
            ->sortBy(fn (InstructorQualifiedCourse $row) => (string) ($row->course?->code ?? ''))
            ->map(fn (InstructorQualifiedCourse $row) => [
                'id' => (string) $row->id,
                'course' => $this->coursePayload($row->course),
                'components' => array_values(array_intersect(Instructor::COMPONENTS, (array) $row->components)),
                'preference' => (int) $row->preference,
                'source' => (string) $row->source,
                'set_by' => $row->setter ? ['id' => (string) $row->setter->id, 'name' => (string) $row->setter->full_name, 'name_en' => (string) ($row->setter->name_en ?? '')] : null,
                'updated_at' => $row->updated_at?->toIso8601String(),
                'teaching' => isset($held[(string) $row->course_id]) ? [
                    'sections' => $held[(string) $row->course_id]['sections'],
                    'offered' => $held[(string) $row->course_id]['offered'],
                ] : null,
            ])
            ->values()
            ->all();

        // Sections they hold of a course not on their list: worth saying.
        $unlisted = array_values(array_diff(array_keys($held), $listed->pluck('course_id')->map(fn ($id) => (string) $id)->all()));
        $unlistedCourses = $unlisted === [] ? [] : Course::query()->with('department')->whereIn('id', $unlisted)->orderBy('code')->get()
            ->map(fn (Course $course) => $this->coursePayload($course) + ['components' => $held[(string) $course->id]['components'], 'sections' => $held[(string) $course->id]['sections']])
            ->values()
            ->all();

        $hours = Instructor::hoursFor($instructor->academic_rank);

        return [
            'id' => (string) $instructor->id,
            'user_id' => (string) $user->id,
            'name' => (string) $user->full_name,
            'name_en' => (string) ($user->name_en ?? ''),
            'email' => (string) $user->email,
            'employee_number' => $user->employee_number,
            'avatar_url' => $user->avatar_url,
            'is_active' => (bool) $user->is_active,
            'department' => $user->department ? [
                'id' => (string) $user->department->id,
                'code' => (string) ($user->department->code ?? ''),
                'name_ar' => (string) $user->department->name_ar,
                'name_en' => (string) $user->department->name_en,
                'faculty' => $user->department->faculty ? [
                    'id' => (string) $user->department->faculty->id,
                    'name_ar' => (string) $user->department->faculty->name_ar,
                    'name_en' => (string) $user->department->faculty->name_en,
                ] : null,
            ] : null,
            'academic_rank' => $instructor->academic_rank,
            'rank_hours' => $hours ? ['min' => $hours[0], 'max' => $hours[1]] : null,
            'highest_degree' => $instructor->highest_degree,
            'degrees' => $this->degreesOf($instructor),
            'specialization' => $instructor->specialization ? [
                'id' => (string) $instructor->specialization->id,
                'code' => (string) $instructor->specialization->code,
                'name_ar' => (string) $instructor->specialization->name_ar,
                'name_en' => (string) $instructor->specialization->name_en,
            ] : null,
            'specialization_ar' => $instructor->specialization_ar,
            'specialization_en' => $instructor->specialization_en,
            'is_part_time' => (bool) $instructor->is_part_time,
            'can_proctor' => (bool) $instructor->can_proctor,
            'min_hours' => $min,
            'max_hours' => $max,
            'office_location' => $instructor->office_location,
            'office_hours' => $this->sortedSlots((array) ($instructor->office_hours ?? [])),
            'load' => [
                'sections' => (int) $load['sections'],
                'planned_sections' => (int) $load['planned_sections'],
                'hours' => (int) $load['hours'],
                'state' => match (true) {
                    $max > 0 && $load['hours'] > $max => 'over',
                    $load['hours'] < $min => 'under',
                    default => 'within',
                },
            ],
            'qualified_courses' => $qualified,
            'unlisted_courses' => $unlistedCourses,
            'can' => $viewer ? $this->abilities($instructor, $viewer) : null,
        ];
    }

    /** @return array{manage: bool, account: bool, own: bool} */
    public function abilities(Instructor $instructor, User $viewer): array
    {
        $departmentId = $instructor->user?->department_id;

        return [
            'manage' => Reach::covers($viewer, 'instructors.manage', $departmentId === null ? null : (string) $departmentId),
            'account' => $viewer->canPermission('users.update'),
            'own' => (string) $instructor->user_id === (string) $viewer->id && $viewer->canPermission('instructor.profile.update'),
        ];
    }

    /**
     * The academic profile, as whoever keeps it sets it.
     *
     * @param  array<string, mixed>  $data  validated: academic_rank, highest_degree, specialization_id,
     *                                      specialization_ar/en, is_part_time, can_proctor, min_hours,
     *                                      max_hours, office_location, office_hours
     * @return list<string> what changed
     */
    public function update(Instructor $instructor, array $data, User $by): array
    {
        $before = $instructor->only(['academic_rank', 'highest_degree', 'specialization_id', 'specialization_ar', 'specialization_en', 'is_part_time', 'can_proctor', 'min_work_hours_per_week', 'max_work_hours_per_week', 'office_location', 'office_hours']);
        $values = [];
        foreach (['academic_rank', 'highest_degree', 'specialization_id', 'specialization_ar', 'specialization_en', 'is_part_time', 'can_proctor', 'office_location'] as $key) {
            if (array_key_exists($key, $data)) {
                $values[$key] = is_string($data[$key]) ? (trim($data[$key]) === '' ? null : trim($data[$key])) : $data[$key];
            }
        }
        if (array_key_exists('min_hours', $data)) {
            $values['min_work_hours_per_week'] = (int) $data['min_hours'];
        }
        if (array_key_exists('max_hours', $data)) {
            $values['max_work_hours_per_week'] = (int) $data['max_hours'];
        }
        if (array_key_exists('office_hours', $data)) {
            $values['office_hours'] = $this->sortedSlots((array) ($data['office_hours'] ?? []));
        }
        if (array_key_exists('specialization_id', $values) && $values['specialization_id'] === null) {
            // The managed specialization is required on the account; leaving it empty keeps it.
            unset($values['specialization_id']);
        }
        $degreesChanged = false;
        if (array_key_exists('degrees', $data)) {
            $degreesChanged = $this->degrees($instructor, (array) $data['degrees']);
            // Their highest is the highest of what they hold.
            $top = collect(Instructor::DEGREES)->first(fn (string $level) => collect($data['degrees'])->contains('level', $level));
            if ($top !== null) {
                $values['highest_degree'] = $top;
            }
        }
        $instructor->forceFill($values)->save();

        $changed = array_keys(array_filter(
            $instructor->only(array_keys($before)),
            fn ($value, $key) => $value != $before[$key],
            ARRAY_FILTER_USE_BOTH,
        ));
        if ($degreesChanged) {
            $changed[] = 'degrees';
        }
        $limits = array_intersect($changed, ['min_work_hours_per_week', 'max_work_hours_per_week']);
        if ($limits !== []) {
            $this->tell($instructor, $by, [], [], [
                'min' => (int) $instructor->min_work_hours_per_week,
                'max' => (int) $instructor->max_work_hours_per_week,
            ]);
        }

        return $changed;
    }

    /**
     * What one degree cannot say alone: a higher degree is not given before a
     * lower one they hold.
     *
     * @param  list<array<string, mixed>>  $degrees  validated
     */
    public function assertDegrees(array $degrees): void
    {
        $rank = array_flip(array_reverse(Instructor::DEGREES));
        $problems = [];
        foreach ($degrees as $at => $degree) {
            foreach ($degrees as $other) {
                if (isset($degree['year'], $other['year']) && $rank[$degree['level']] > $rank[$other['level']] && $degree['year'] < $other['year']) {
                    $problems["degrees.{$at}.year"] = ['before_lower'];
                }
            }
        }
        if ($problems !== []) {
            throw ValidationException::withMessages($problems);
        }
    }

    /**
     * Their degrees as a whole list, in place of those they had.
     *
     * @param  list<array<string, mixed>>  $degrees  validated and checked
     * @return bool whether anything changed
     */
    public function degrees(Instructor $instructor, array $degrees): bool
    {
        $shape = fn (array $one) => [
            'level' => (string) $one['level'],
            'field' => self::text($one['field'] ?? null),
            'institution' => (string) self::text($one['institution'] ?? null),
            'country' => self::text($one['country'] ?? null) === null ? null : strtoupper((string) $one['country']),
            'year' => isset($one['year']) ? (int) $one['year'] : null,
        ];
        $now = array_map($shape, $degrees);
        $before = array_map($shape, (array) ($instructor->degrees ?? []));
        $order = fn (array $list) => collect($list)->sortBy(fn ($one) => json_encode($one))->values()->all();
        if ($order($now) === $order($before)) {
            return false;
        }
        // On their own row, beside `highest_degree`, each with an id of its own.
        $instructor->forceFill([
            'degrees' => $now === [] ? null : array_map(fn (array $one) => ['id' => (string) Str::uuid7()] + $one, $now),
        ])->save();

        return true;
    }

    /** @return list<array<string, mixed>> highest first, then the latest */
    private function degreesOf(Instructor $instructor): array
    {
        $rank = array_flip(Instructor::DEGREES);

        return collect((array) ($instructor->degrees ?? []))
            ->sortBy([fn ($a, $b) => ($rank[$a['level']] ?? 9) <=> ($rank[$b['level']] ?? 9), fn ($a, $b) => ($b['year'] ?? 0) <=> ($a['year'] ?? 0)])
            ->map(fn (array $one) => [
                'id' => (string) ($one['id'] ?? ''),
                'level' => $one['level'],
                'field' => $one['field'] ?? null,
                'institution' => $one['institution'] ?? null,
                'country' => $one['country'] ?? null,
                'year' => isset($one['year']) ? (int) $one['year'] : null,
            ])
            ->values()
            ->all();
    }

    private static function text(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : $value;

        return $value === null || $value === '' ? null : (string) $value;
    }

    /**
     * The courses a teacher can teach, as a whole list: courses left out are
     * taken off, new ones added at the middle preference, and those kept
     * keep the preference the teacher gave them.
     *
     * @param  list<array{course_id: string, components: list<string>}>  $items  validated
     * @return array{added: list<string>, removed: list<string>, changed: list<string>} course ids
     */
    public function replaceCourses(Instructor $instructor, array $items, User $by): array
    {
        $courses = Course::query()->whereIn('id', array_column($items, 'course_id'))->get()->keyBy(fn (Course $course) => (string) $course->id);
        $errors = [];
        foreach ($items as $index => $item) {
            $course = $courses[(string) $item['course_id']] ?? null;
            if ($course === null) {
                $errors["courses.{$index}.course_id"] = ['missing'];

                continue;
            }
            if (in_array('lab', $item['components'], true) && ! $course->has_lab_component) {
                $errors["courses.{$index}.components"] = ['no_lab'];
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $result = DB::transaction(function () use ($instructor, $items, $by) {
            $existing = $instructor->qualifiedCourses()->get()->keyBy(fn (InstructorQualifiedCourse $row) => (string) $row->course_id);
            $wanted = [];
            $added = [];
            $changed = [];
            foreach ($items as $item) {
                $courseId = (string) $item['course_id'];
                $components = array_values(array_intersect(Instructor::COMPONENTS, array_unique($item['components'])));
                $wanted[$courseId] = true;
                $row = $existing[$courseId] ?? null;
                if ($row === null) {
                    $instructor->qualifiedCourses()->create([
                        'course_id' => $courseId,
                        'components' => $components,
                        'preference' => InstructorQualifiedCourse::PREFERENCE_DEFAULT,
                        'source' => 'set',
                        'set_by' => $by->id,
                    ]);
                    $added[] = $courseId;
                } elseif ($row->components != $components) {
                    $row->forceFill(['components' => $components, 'set_by' => $by->id])->save();
                    $changed[] = $courseId;
                }
            }
            $removed = $existing->keys()->reject(fn (string $id) => isset($wanted[$id]))->values()->all();
            if ($removed !== []) {
                $instructor->qualifiedCourses()->whereIn('course_id', $removed)->delete();
            }

            return ['added' => $added, 'removed' => $removed, 'changed' => $changed];
        });

        if ($result['added'] !== [] || $result['removed'] !== []) {
            $this->tell($instructor, $by, $result['added'], $result['removed']);
        }

        return $result;
    }

    /**
     * The teacher's own say: how much they would like each course they can teach.
     *
     * @param  list<array{course_id: string, preference: int}>  $items  validated
     * @return int how many changed
     */
    public function setPreferences(Instructor $instructor, array $items): int
    {
        $rows = $instructor->qualifiedCourses()->get()->keyBy(fn (InstructorQualifiedCourse $row) => (string) $row->course_id);
        $errors = [];
        foreach ($items as $index => $item) {
            if (! isset($rows[(string) $item['course_id']])) {
                $errors["preferences.{$index}.course_id"] = ['not_qualified'];
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $changed = 0;
        foreach ($items as $item) {
            $row = $rows[(string) $item['course_id']];
            if ((int) $row->preference !== (int) $item['preference']) {
                // The courses themselves are not the teacher's to change, so who set them stays.
                $row->forceFill(['preference' => (int) $item['preference']])->save();
                $changed++;
            }
        }

        return $changed;
    }

    /**
     * Office hours, checked and in week order: each a day, a start before its
     * end, in person or online, a short note; two on one day may not overlap.
     *
     * @param  list<array<string, mixed>>  $slots  validated for shape
     */
    public function assertSlots(array $slots, string $field = 'office_hours'): void
    {
        $errors = [];
        $byDay = [];
        foreach ($slots as $index => $slot) {
            $start = (string) $slot['start'];
            $end = (string) $slot['end'];
            if ($end <= $start) {
                $errors["{$field}.{$index}.end"] = ['before_start'];

                continue;
            }
            foreach ($byDay[$slot['day']] ?? [] as [$otherStart, $otherEnd]) {
                if ($start < $otherEnd && $otherStart < $end) {
                    $errors["{$field}.{$index}.start"] = ['overlaps'];
                }
            }
            $byDay[$slot['day']][] = [$start, $end];
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $slots
     * @return list<array{day: string, start: string, end: string, mode: string, note: ?string}>
     */
    private function sortedSlots(array $slots): array
    {
        $out = array_map(fn (array $slot) => [
            'day' => (string) $slot['day'],
            'start' => substr((string) $slot['start'], 0, 5),
            'end' => substr((string) $slot['end'], 0, 5),
            'mode' => ($slot['mode'] ?? 'in_person') === 'online' ? 'online' : 'in_person',
            'note' => isset($slot['note']) && trim((string) $slot['note']) !== '' ? trim((string) $slot['note']) : null,
        ], array_values($slots));
        usort($out, fn (array $a, array $b) => DayMapping::position($a['day']) <=> DayMapping::position($b['day']) ?: strcmp($a['start'], $b['start']));

        return $out;
    }

    /** @return array<string, mixed> */
    private function coursePayload(?Course $course): array
    {
        if ($course === null) {
            return ['id' => null, 'code' => '', 'name_ar' => '', 'name_en' => '', 'has_lab' => false, 'department' => null];
        }

        return [
            'id' => (string) $course->id,
            'code' => (string) $course->code,
            'name_ar' => (string) $course->name_ar,
            'name_en' => (string) $course->name_en,
            'has_lab' => (bool) $course->has_lab_component,
            'department' => $course->department ? [
                'id' => (string) $course->department->id,
                'name_ar' => (string) $course->department->name_ar,
                'name_en' => (string) $course->department->name_en,
            ] : null,
        ];
    }

    /**
     * Tells the teacher what changed on their profile: courses they can now
     * teach, courses taken off, or new weekly hour limits. Never their own change.
     *
     * @param  list<string>  $added  course ids
     * @param  list<string>  $removed  course ids
     * @param  array{min: int, max: int}|null  $limits
     */
    private function tell(Instructor $instructor, User $by, array $added, array $removed, ?array $limits = null): void
    {
        if ((string) $instructor->user_id === (string) $by->id) {
            return;
        }
        $names = fn (array $ids): array => $ids === [] ? [] : Course::query()->whereIn('id', $ids)->orderBy('code')->get(['code', 'name_ar', 'name_en'])
            ->map(fn (Course $course) => ['code' => (string) $course->code, 'name_ar' => (string) $course->name_ar, 'name_en' => (string) $course->name_en])
            ->all();
        $payload = [
            'added' => $names($added),
            'removed' => $names($removed),
            'limits' => $limits,
            'by' => (string) $by->full_name,
            'by_en' => (string) ($by->name_en ?? ''),
            'route' => '/instructor/profile',
            'link' => '/instructor/profile',
        ];
        $message = match (true) {
            $limits !== null => sprintf('Your weekly teaching hours are now %d–%d.', $limits['min'], $limits['max']),
            $added !== [] && $removed !== [] => sprintf('Courses you can teach: %d added, %d taken off.', count($added), count($removed)),
            $added !== [] => sprintf('You can now teach %s.', implode(', ', array_column($payload['added'], 'code'))),
            default => sprintf('Taken off the courses you can teach: %s.', implode(', ', array_column($payload['removed'], 'code'))),
        };
        $this->dispatch->notifyUsers([(string) $instructor->user_id], 'Your teaching profile changed', $message, 'teaching_profile_updated', 'medium', $payload);
    }
}
