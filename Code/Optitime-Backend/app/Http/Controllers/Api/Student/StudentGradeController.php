<?php

namespace App\Http\Controllers\Api\Student;

use App\Http\Controllers\Controller;
use App\Models\ScheduleSessionStudent;
use App\Models\Semester;
use App\Services\WeeklyScheduleSemesterResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StudentGradeController extends Controller
{
    public function bySemester(Request $request): JsonResponse
    {
        $stu = $request->user()->student;
        abort_if(! $stu, 403);

        // The term is optional now, resolved the way every other screen resolves
        // it. A home screen should not have to know the semester's id before it
        // can ask what this student is carrying.
        $semesterId = WeeklyScheduleSemesterResolver::resolveSemesterId($request);
        if ($semesterId === null) {
            return response()->json([]);
        }

        $rows = ScheduleSessionStudent::query()
            ->where('student_id', $stu->user_id)
            ->whereHas('session.plan', fn ($q) => $q->where('semester_id', $semesterId))
            ->with([
                'session.courseOffering.course',
                'session.sectionInstructor.section',
                'session.room',
            ])
            ->get();

        $grades = $rows->map(function (ScheduleSessionStudent $g) {
            $session = $g->session;
            $course = $session->courseOffering->course;

            return [
                'id' => (string) $g->id,
                'schedule_session_id' => (string) $session->id,
                'student_id' => (string) $g->student_id,
                'oral' => $g->oral,
                'lab' => $g->lab,
                'midterm' => $g->midterm,
                'final' => $g->final,
                'total' => $g->total,
                'numeric_grade' => $g->total,
                'letter_grade' => $g->letter_grade,
                // A mark nobody has entered yet and a mark of zero are not the
                // same thing, and every screen was reading them as one.
                'graded' => $g->grade_entered_at !== null,
                'grade_entered_at' => $g->grade_entered_at?->toIso8601String(),
                'day' => (string) $session->day_value,
                'start' => substr((string) $session->start_time, 0, 5),
                'end' => substr((string) $session->end_time, 0, 5),
                'section' => [
                    'id' => (string) $session->sectionInstructor->section->id,
                    'section_name' => $session->sectionInstructor->section->section_name,
                    'course' => [
                        'id' => (string) $course->id,
                        'code' => $course->code,
                        // Both names travel: `name` resolves to English, so an
                        // Arabic screen had nothing else to show a student.
                        'name' => $course->name,
                        'name_ar' => $course->name_ar,
                        'name_en' => $course->name_en,
                    ],
                ],
                'room' => [
                    'name' => $session->room?->name,
                    'name_ar' => $session->room?->name_ar,
                    'name_en' => $session->room?->name_en,
                ],
            ];
        })->values()->all();

        return response()->json($grades);
    }

    /**
     * The terms this student has marks in, newest first.
     *
     * Without this a student could only ever be shown the term that happens to
     * be running: their earlier results existed but nothing could ask for them,
     * because naming a semester required knowing its id already.
     */
    public function semesters(Request $request): JsonResponse
    {
        $stu = $request->user()->student;
        abort_if(! $stu, 403);

        $rows = Semester::query()
            ->whereHas(
                'schedulePlans.sessions.sessionStudents',
                fn ($q) => $q->where('student_id', $stu->user_id)
            )
            ->orderByDesc('start_date')
            ->get()
            ->map(fn (Semester $row) => [
                'id' => (string) $row->id,
                'name' => (string) $row->name,
                'code' => (string) $row->code,
                'academic_year' => (string) $row->academic_year,
                'start_date' => $row->start_date?->format('Y-m-d'),
                'end_date' => $row->end_date?->format('Y-m-d'),
                'is_active' => (bool) $row->is_active,
            ])
            ->values()
            ->all();

        return response()->json($rows);
    }
}
