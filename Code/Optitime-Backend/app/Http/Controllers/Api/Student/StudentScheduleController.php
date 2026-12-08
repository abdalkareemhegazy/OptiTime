<?php

namespace App\Http\Controllers\Api\Student;

use App\Http\Controllers\Controller;
use App\Models\ScheduleSession;
use App\Models\SemesterSchedulePlan;
use App\Scheduling\DayMapping;
use App\Services\ScheduleSettingAdminSerializer;
use App\Services\WeeklyScheduleSemesterResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StudentScheduleController extends Controller
{
    public function weekly(Request $request): JsonResponse
    {
        $stu = $request->user()->student;
        abort_if(! $stu, 403);

        $semesterId = WeeklyScheduleSemesterResolver::resolveSemesterId($request);
        $semesterPayload = WeeklyScheduleSemesterResolver::semesterPayload($semesterId);

        $board = ScheduleSettingAdminSerializer::toWeeklyBoardContext();
        unset($board['settings_id']);

        $base = [
            'semester' => $semesterPayload,
            'board' => $board,
        ];

        // An empty week has three quite different reasons behind it — no term is
        // running, nobody has published a timetable for it yet, or one exists and
        // this student is enrolled on none of it. They all used to arrive as the
        // same empty list, leaving the screen to draw a blank grid and the reader
        // to guess which had happened.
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
            ->whereHas(
                'sessionStudents',
                fn ($sub) => $sub->where('student_id', $stu->user_id)
            )
            ->with([
                'room',
                'courseOffering.course',
                'sectionInstructor.section',
                'sectionInstructor.instructor.user',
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
                    // Older callers read section_number; it has always carried the
                    // same value as the name.
                    'section_number' => $section->section_name,
                    'section_type' => $section->section_type,
                    'course' => [
                        'id' => $course->id,
                        'code' => $course->code,
                        // Both names travel. The `name` accessor resolves to
                        // English, so an Arabic-first screen was being handed the
                        // English title of every course and had nothing else.
                        'name' => $course->name,
                        'name_ar' => $course->name_ar,
                        'name_en' => $course->name_en,
                    ],
                ],
                'room' => [
                    'id' => $s->room_id,
                    'name' => $s->room->name,
                    'name_ar' => $s->room->name_ar,
                    'name_en' => $s->room->name_en,
                ],
            ];
        })->values()->all();

        return response()->json(array_merge($base, [
            'state' => 'published',
            // Only what the screens read; the plan row also carries working notes
            // and the coordinator's choice of algorithm.
            'schedule' => [
                'id' => (string) $plan->id,
                'status' => (string) $plan->status,
                'generated_at' => $plan->generated_at?->toIso8601String(),
            ],
            'items' => $items,
        ]));
    }
}
