<?php

namespace App\Http\Controllers\Api\Instructor;

use App\Http\Controllers\Controller;
use App\Models\ScheduleSession;
use App\Models\SemesterSchedulePlan;
use App\Scheduling\DayMapping;
use App\Services\ScheduleSettingAdminSerializer;
use App\Services\WeeklyScheduleSemesterResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InstructorScheduleController extends Controller
{
    public function weekly(Request $request): JsonResponse
    {
        $ins = $request->user()->instructor;
        abort_if(! $ins, 403);

        $semesterId = WeeklyScheduleSemesterResolver::resolveSemesterId($request);
        $semesterPayload = WeeklyScheduleSemesterResolver::semesterPayload($semesterId);

        $board = ScheduleSettingAdminSerializer::toWeeklyBoardContext();
        unset($board['settings_id']);

        $base = [
            'semester' => $semesterPayload,
            'board' => $board,
        ];

        // An empty week has three quite different reasons behind it — no term is
        // running, nobody has published a timetable for it yet, or one exists
        // and this teacher is on none of it. They all used to arrive as the same
        // empty list, so the screen could only ever draw a blank grid and leave
        // the teacher to guess which had happened.
        if ($semesterId === null) {
            return response()->json(array_merge($base, [
                'state' => 'no_semester',
                'schedule' => null,
                'items' => [],
            ]));
        }

        $plan = SemesterSchedulePlan::query()
            ->where('semester_id', $semesterId)
            ->where('status', 'published')
            ->orderByDesc('created_at')
            ->first();
        if (! $plan) {
            return response()->json(array_merge($base, [
                'state' => 'not_published',
                'schedule' => null,
                'items' => [],
            ]));
        }

        $sessions = ScheduleSession::query()
            ->where('schedule_plan_id', $plan->id)
            ->whereHas('sectionInstructor', fn ($q) => $q->where('instructor_id', $ins->id))
            ->with([
                'room',
                'courseOffering.course',
                'sectionInstructor.section',
                'sectionInstructor.instructor.user',
                'sessionStudents.student.user',
            ])
            ->orderBy('day_value')
            ->orderBy('start_time')
            ->get();

        $items = $sessions->map(function ($s) {
            $insUser = $s->sectionInstructor->instructor->user ?? null;
            $course = $s->courseOffering->course;
            $section = $s->sectionInstructor->section;

            return [
                'id' => $s->id,
                'day_of_week' => DayMapping::toLong($s->day_value),
                // The short form the boards and grids are keyed on, so no screen
                // has to translate it back.
                'day_value' => DayMapping::toShort((string) $s->day_value),
                'start_time' => substr((string) $s->start_time, 0, 5),
                'end_time' => substr((string) $s->end_time, 0, 5),
                'course_id' => $s->courseOffering->course_id,
                'section_id' => $s->sectionInstructor->section_id,
                'instructor_id' => $s->sectionInstructor->instructor_id,
                'instructor_name' => $insUser?->full_name ?? '',
                'course_offering_id' => $s->course_offering_id,
                'section_instructor_id' => $s->section_instructor_id,
                'room_id' => $s->room_id,
                'section' => [
                    'id' => $section->id,
                    'section_name' => $section->section_name,
                    // Older callers read section_number; it has always carried
                    // the same value as the name.
                    'section_number' => $section->section_name,
                    'section_type' => $section->section_type,
                    'capacity' => $section->capacity,
                    'course' => [
                        'id' => $course->id,
                        'code' => $course->code,
                        // Both names travel. The `name` accessor prefers English,
                        // so an Arabic-first screen was being handed the English
                        // title of every course and had nothing else to show.
                        'name' => $course->name,
                        'name_ar' => $course->name_ar,
                        'name_en' => $course->name_en,
                    ],
                ],
                'room' => [
                    'id' => $s->room_id,
                    // As with the course, `name` resolves to English and the
                    // accessor never reaches the wire on its own, so both names
                    // travel and the screens choose.
                    'name' => $s->room->name,
                    'name_ar' => $s->room->name_ar,
                    'name_en' => $s->room->name_en,
                ],
                'students' => $s->sessionStudents->map(function ($ss) {
                    $st = $ss->student;
                    $u = $st?->user;

                    return [
                        'id' => $st?->user_id,
                        'name' => $u?->full_name ?? '',
                        'university_number' => $st?->university_number ?? '',
                        'year_level' => $st?->year_level,
                        'study_status' => $st?->study_status,
                    ];
                })->values()->all(),
            ];
        })->values()->all();

        return response()->json(array_merge($base, [
            'state' => 'published',
            // Only what the screens read. The plan row also carries working
            // notes and the coordinator's choice of algorithm, which are not a
            // teacher's business.
            'schedule' => [
                'id' => (string) $plan->id,
                'status' => (string) $plan->status,
                'generated_at' => $plan->generated_at?->toIso8601String(),
            ],
            'items' => $items,
        ]));
    }
}
