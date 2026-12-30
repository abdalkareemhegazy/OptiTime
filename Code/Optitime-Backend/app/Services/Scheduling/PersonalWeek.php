<?php

namespace App\Services\Scheduling;

use App\Models\Instructor;
use App\Models\ScheduleSession;
use App\Models\SemesterSchedulePlan;
use App\Models\Student;
use App\Scheduling\DayMapping;
use App\Services\ScheduleSettingAdminSerializer;
use App\Services\WeeklyScheduleSemesterResolver;
use App\Support\Scheduling\Seats;
use App\Support\Scheduling\TimetableInForce;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * One person's own week in the published timetable: a teacher's or a
 * student's, read alike, by their week's page and by their home screen.
 *
 * An empty week has three quite different reasons behind it (no term is
 * running, nobody has published a timetable for it yet, or one exists and this
 * person is on none of it), so `state` says which.
 */
final class PersonalWeek
{
    /**
     * @param  bool  $roster  who sits in each lecture, by name, as the week's
     *                        own page lists them; otherwise how many
     * @return array<string, mixed>
     */
    public function ofTeacher(Instructor $teacher, ?string $semesterId, bool $roster = true): array
    {
        $week = $this->week($semesterId, fn (Builder $lectures) => $lectures->taughtBy((string) $teacher->id));
        // Who sits in each, read once for the whole week.
        $ids = array_map(fn (array $item) => (string) $item['id'], $week['items']);
        $students = $roster ? $this->rosters($ids) : Seats::countEach($ids);
        $week['items'] = array_map(fn (array $item) => $item + ($roster
            ? ['students' => $students[(string) $item['id']] ?? []]
            : ['students_count' => $students[(string) $item['id']] ?? 0]), $week['items']);

        return $week;
    }

    /** @return array<string, mixed> */
    public function ofStudent(Student $student, ?string $semesterId): array
    {
        return $this->week($semesterId, fn (Builder $lectures) => Seats::whereSits($lectures, (string) $student->user_id));
    }

    /**
     * @param  Closure(Builder): mixed  $mine  narrows the timetable to this person's lectures
     * @return array<string, mixed>
     */
    private function week(?string $semesterId, Closure $mine): array
    {
        $board = ScheduleSettingAdminSerializer::toWeeklyBoardContext();
        unset($board['settings_id']);
        $base = [
            'semester' => WeeklyScheduleSemesterResolver::semesterPayload($semesterId),
            'board' => $board,
        ];
        if ($semesterId === null) {
            return $base + ['state' => 'no_semester', 'schedule' => null, 'items' => []];
        }

        // Every version in force for the term, one for each scope: the whole
        // institution, or a faculty (Phase 6, step 5). The newest names it.
        $planIds = TimetableInForce::planIds($semesterId);
        $plan = $planIds === [] ? null : SemesterSchedulePlan::query()->find($planIds[0]);
        if (! $plan) {
            return $base + ['state' => 'not_published', 'schedule' => null, 'items' => []];
        }

        $lectures = ScheduleSession::query()
            ->whereIn('schedule_plan_id', $planIds)
            ->with([
                'room:id,name_ar,name_en',
                'courseOffering:id,course_id',
                'courseOffering.course:id,code,name_ar,name_en',
                'sectionInstructor:id,section_id,instructor_id',
                'sectionInstructor.section',
                'sectionInstructor.instructor:id,user_id',
                'sectionInstructor.instructor.user:id,full_name',
            ])
            ->tap($mine)
            ->orderBy('day_value')
            ->orderBy('start_time')
            ->get();

        return $base + [
            'state' => 'published',
            // Only what the screens read. The plan row also carries working
            // notes and the coordinator's choice of algorithm.
            'schedule' => [
                'id' => (string) $plan->id,
                'status' => (string) $plan->status,
                'generated_at' => $plan->generated_at?->toIso8601String(),
            ],
            'items' => $lectures->map(fn (ScheduleSession $lecture) => $this->present($lecture))->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function present(ScheduleSession $lecture): array
    {
        $course = $lecture->courseOffering->course;
        $section = $lecture->sectionInstructor->section;

        return [
            'id' => $lecture->id,
            'day_of_week' => DayMapping::toLong($lecture->day_value),
            // The short form the boards and grids are keyed on, so no screen
            // has to translate it back.
            'day_value' => DayMapping::toShort((string) $lecture->day_value),
            'start_time' => substr((string) $lecture->start_time, 0, 5),
            'end_time' => substr((string) $lecture->end_time, 0, 5),
            // Every week, or every other week (Phase 6, step 6).
            'week_pattern' => $lecture->weeks(),
            'course_id' => $lecture->courseOffering->course_id,
            'section_id' => $lecture->sectionInstructor->section_id,
            'instructor_id' => $lecture->sectionInstructor->instructor_id,
            'instructor_name' => $lecture->sectionInstructor->instructor->user?->full_name ?? '',
            'course_offering_id' => $lecture->course_offering_id,
            'section_instructor_id' => $lecture->section_instructor_id,
            'room_id' => $lecture->room_id,
            'section' => [
                'id' => $section->id,
                'section_name' => $section->section_name,
                // Older callers read section_number; it has always carried
                // the same value as the name.
                'section_number' => $section->section_name,
                'section_type' => $section->section_type,
                // Theory, lab or tutorial (null before the sections' migration),
                // which the sheets taken out of the week name.
                'component' => $section->component,
                'capacity' => $section->capacity,
                // Both names travel, here and for the room: `name` prefers
                // English, and an Arabic screen had nothing else to show.
                'course' => [
                    'id' => $course->id,
                    'code' => $course->code,
                    'name' => $course->name,
                    'name_ar' => $course->name_ar,
                    'name_en' => $course->name_en,
                ],
            ],
            'room' => [
                'id' => $lecture->room_id,
                'name' => $lecture->room->name,
                'name_ar' => $lecture->room->name_ar,
                'name_en' => $lecture->room->name_en,
            ],
        ];
    }

    /**
     * Who sits in each of these lectures, by name.
     *
     * @param  list<string>  $lectureIds
     * @return array<string, list<array<string, mixed>>> by lecture
     */
    private function rosters(array $lectureIds): array
    {
        if ($lectureIds === []) {
            return [];
        }
        $rosters = [];
        $seats = Seats::in($lectureIds)
            ->join('students as student', 'student.user_id', '=', 'seat.student_id')
            ->join('users as person', 'person.id', '=', 'student.user_id')
            ->addSelect('person.full_name', 'student.university_number', 'student.year_level', 'student.study_status')
            ->orderBy('student.university_number')
            ->get();
        foreach ($seats as $seat) {
            $rosters[(string) $seat->lecture_id][] = [
                'id' => (string) $seat->student_id,
                'name' => (string) ($seat->full_name ?? ''),
                'university_number' => (string) ($seat->university_number ?? ''),
                'year_level' => $seat->year_level !== null ? (int) $seat->year_level : null,
                'study_status' => $seat->study_status,
            ];
        }

        return $rosters;
    }
}
