<?php

namespace App\Services\Curriculum;

use App\Models\Semester;
use App\Models\User;
use App\Support\Access\Reach;
use App\Support\Organization\Colleges;
use App\Support\Resources\RoomLimits;
use App\Support\Teaching\TeachingLoads;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The register of courses in one answer: the running term, the courses with
 * their sections in it and those it offers, the colleges and departments they
 * belong to with the rooms each can be given, and the people who teach them.
 *
 * Whoever may see courses gets all of it. Whether a course can be timetabled
 * follows from its teachers and its rooms, so it must not depend on whether
 * the person looking may also open the pages of rooms or of teachers.
 */
final class CourseRegister
{
    public function __construct(private readonly CourseCatalogue $catalogue) {}

    /** @return array<string, mixed> */
    public function read(User $viewer, ?Semester $term): array
    {
        $reach = Reach::departmentIds($viewer, 'courses.view');
        $courses = $this->catalogue->whole($reach, $term?->id);

        return [
            'term' => $term?->heading(),
            'faculties' => $this->faculties($reach),
            'teachers' => $this->teachers($viewer, $courses),
            'offerings' => $this->offerings($term, $reach),
            'courses' => $courses,
        ];
    }

    /**
     * The colleges with a department in reach, each with the rooms its lectures
     * can be given.
     *
     * @param  list<string>|null  $reach
     * @return list<array<string, mixed>>
     */
    private function faculties(?array $reach): array
    {
        $limits = new RoomLimits;

        return Colleges::within($reach)->map(fn (array $faculty) => $faculty + ['room_limits' => $limits->of($faculty['id'])])->all();
    }

    /**
     * Whoever teaches these courses, and whoever the viewer may give a section
     * to. The address of a person whose page the viewer may not open is left out.
     *
     * @param  list<array<string, mixed>>  $courses
     * @return list<array<string, mixed>>
     */
    private function teachers(User $viewer, array $courses): array
    {
        $teaching = [];
        foreach ($courses as $course) {
            foreach ($course['sections'] as $section) {
                foreach ($section['assignments'] as $assignment) {
                    $teaching[$assignment['instructor_id']] = true;
                }
            }
        }
        $known = $viewer->canPermission('instructors.view') ? Reach::departmentIds($viewer, 'instructors.view') : [];
        $loads = TeachingLoads::of();

        return DB::table('instructors as teacher')->join('users as person', 'person.id', '=', 'teacher.user_id')
            ->when($known !== null, fn (Builder $query) => $query->where(
                fn (Builder $either) => $either->whereIn('teacher.id', array_keys($teaching))->orWhereIn('person.department_id', $known),
            ))
            ->orderBy('person.full_name')->orderBy('teacher.id')
            ->get(['teacher.id', 'person.full_name as name', 'person.email', 'person.department_id', 'person.is_active', 'teacher.max_work_hours_per_week'])
            ->map(fn (object $teacher) => [
                'email' => $known === null || in_array($teacher->department_id, $known, true) ? $teacher->email : null,
                'is_active' => (bool) $teacher->is_active,
            ] + (array) $teacher + [
                'planned_weekly_minutes' => ($loads[$teacher->id]['hours'] ?? 0) * 60,
            ])
            ->all();
    }

    /**
     * What the term offers; a confirmed offering is not withdrawn from this page.
     *
     * @param  list<string>|null  $reach
     * @return list<array<string, mixed>>
     */
    private function offerings(?Semester $term, ?array $reach): array
    {
        return DB::table('course_offerings as offering')
            ->where('offering.semester_id', $term?->id)
            ->when($reach !== null, fn (Builder $query) => $query->join('courses as course', 'course.id', '=', 'offering.course_id')->whereIn('course.department_id', $reach))
            ->orderBy('offering.created_at')->orderBy('offering.id')
            ->get(['offering.id', 'offering.course_id', 'offering.semester_id', 'offering.is_active', 'offering.status'])
            ->map(fn (object $offering) => ['is_active' => (bool) $offering->is_active] + (array) $offering)
            ->all();
    }
}
