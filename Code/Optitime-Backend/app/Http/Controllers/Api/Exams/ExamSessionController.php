<?php

namespace App\Http\Controllers\Api\Exams;

use App\Http\Controllers\Controller;
use App\Models\ScheduleSession;
use App\Models\ScheduleSessionStudent;
use App\Models\Semester;
use App\Models\SemesterSchedulePlan;
use App\Scheduling\DayMapping;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The sittings an exams officer works through.
 *
 * Closing one used to close every sitting of its whole section, in one
 * irreversible stroke: `grades_entry_status` went to "closed" and nothing in
 * the system could ever set it back. A sitting is closed on its own now, only
 * once every student on it has a mark, and it can be reopened.
 */
class ExamSessionController extends Controller
{
    public function semesters(): JsonResponse
    {
        $rows = Semester::query()
            ->orderByDesc('is_active')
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

    public function index(Request $request): JsonResponse
    {
        $request->validate(['semester_id' => 'required|uuid|exists:semesters,id']);
        $semesterId = (string) $request->input('semester_id');
        $planId = $this->latestPublishedPlanId($semesterId);
        if (! $planId) {
            return response()->json([
                'state' => 'not_published',
                'sessions' => [],
            ]);
        }

        $sessions = ScheduleSession::query()
            ->where('schedule_plan_id', $planId)
            ->with([
                'room',
                'courseOffering.course',
                'sectionInstructor.section',
                'sectionInstructor.instructor.user',
            ])
            // How far along each sitting is, without dragging every roster in
            // the semester across the wire to count them.
            ->withCount([
                'sessionStudents as students_count',
                'sessionStudents as graded_count' => fn ($q) => $q->whereNotNull('grade_entered_at'),
            ])
            ->orderBy('day_value')
            ->orderBy('start_time')
            ->get();

        $rows = $sessions->map(function (ScheduleSession $session) use ($semesterId) {
            $course = $session->courseOffering?->course;
            $section = $session->sectionInstructor?->section;
            $students = (int) ($session->students_count ?? 0);
            $graded = (int) ($session->graded_count ?? 0);

            return [
                'id' => (string) $session->id,
                'schedule_session_id' => (string) $session->id,
                'section_id' => (string) ($section?->id ?? ''),
                'section_name' => (string) ($section?->section_name ?? ''),
                'semester_id' => $semesterId,
                'day' => DayMapping::toShort((string) $session->day_value),
                'start' => substr((string) $session->start_time, 0, 5),
                'end' => substr((string) $session->end_time, 0, 5),
                'course' => $course ? [
                    'id' => (string) $course->id,
                    'code' => (string) $course->code,
                    // Both names travel; `name` resolves to English on its own.
                    'name' => (string) $course->name,
                    'name_ar' => $course->name_ar,
                    'name_en' => $course->name_en,
                ] : null,
                'room' => [
                    'name' => (string) ($session->room?->name ?? ''),
                    'name_ar' => $session->room?->name_ar,
                    'name_en' => $session->room?->name_en,
                ],
                'instructor_name' => (string) ($session->sectionInstructor?->instructor?->user?->full_name ?? ''),
                'students' => $students,
                'graded' => $graded,
                'remaining' => max(0, $students - $graded),
                'is_done' => $session->grades_marked_done_at !== null,
                'closed_at' => $session->grades_marked_done_at?->toIso8601String(),
            ];
        })->values()->all();

        return response()->json([
            'state' => 'published',
            'sessions' => $rows,
        ]);
    }

    /**
     * Closes one sitting.
     *
     * Only once every student on it has a mark: closing over an ungraded
     * student would quietly turn "nobody has marked this" into a nought that
     * counts, and nothing could undo it.
     */
    public function close(Request $request): JsonResponse
    {
        $data = $request->validate([
            'schedule_session_id' => 'required|uuid|exists:schedule_sessions,id',
        ]);
        $session = ScheduleSession::query()->findOrFail((string) $data['schedule_session_id']);

        if ($session->grades_marked_done_at !== null) {
            return $this->refuse('already_closed', 'This sitting is already closed.');
        }

        $total = ScheduleSessionStudent::query()
            ->where('schedule_session_id', (string) $session->id)
            ->count();
        $ungraded = ScheduleSessionStudent::query()
            ->where('schedule_session_id', (string) $session->id)
            ->whereNull('grade_entered_at')
            ->count();

        if ($total === 0) {
            return $this->refuse('no_students', 'No students sit this session.');
        }
        if ($ungraded > 0) {
            return $this->refuse('incomplete', 'Some students have no mark yet.', [
                'remaining' => $ungraded,
                'students' => $total,
            ]);
        }

        $session->update([
            'grades_marked_done_at' => now(),
            'grades_entry_status' => 'closed',
        ]);
        AuditLogger::log($request->user(), 'exam_sessions.close', ScheduleSession::class, (string) $session->id, [
            'students' => $total,
        ], $request);

        return response()->json($this->state($session->fresh(), $total, $total));
    }

    /**
     * Reopens one sitting.
     *
     * The only way back. Without it a mistyped mark was permanent, which is why
     * the screen used to carry a button that could only say "not available".
     */
    public function reopen(Request $request): JsonResponse
    {
        $data = $request->validate([
            'schedule_session_id' => 'required|uuid|exists:schedule_sessions,id',
        ]);
        $session = ScheduleSession::query()->findOrFail((string) $data['schedule_session_id']);

        if ($session->grades_marked_done_at === null) {
            return $this->refuse('not_closed', 'This sitting is not closed.');
        }

        $session->update([
            'grades_marked_done_at' => null,
            'grades_entry_status' => 'open',
        ]);
        AuditLogger::log($request->user(), 'exam_sessions.reopen', ScheduleSession::class, (string) $session->id, null, $request);

        $total = ScheduleSessionStudent::query()
            ->where('schedule_session_id', (string) $session->id)
            ->count();
        $graded = ScheduleSessionStudent::query()
            ->where('schedule_session_id', (string) $session->id)
            ->whereNotNull('grade_entered_at')
            ->count();

        return response()->json($this->state($session->fresh(), $total, $graded));
    }

    /**
     * @return array<string, mixed>
     */
    private function state(ScheduleSession $session, int $students, int $graded): array
    {
        return [
            'schedule_session_id' => (string) $session->id,
            'is_done' => $session->grades_marked_done_at !== null,
            'closed_at' => $session->grades_marked_done_at?->toIso8601String(),
            'students' => $students,
            'graded' => $graded,
            'remaining' => max(0, $students - $graded),
        ];
    }

    /**
     * A code as well as a sentence, so the page can say why in its own words.
     *
     * @param  array<string, mixed>  $extra
     */
    private function refuse(string $code, string $message, array $extra = []): JsonResponse
    {
        return response()->json(array_merge([
            'message' => $message,
            'code' => $code,
        ], $extra), 422);
    }

    private function latestPublishedPlanId(string $semesterId): ?string
    {
        $plan = SemesterSchedulePlan::query()
            ->where('semester_id', $semesterId)
            ->where('status', 'published')
            ->orderByDesc('generated_at')
            ->orderByDesc('created_at')
            ->first();

        return $plan ? (string) $plan->id : null;
    }
}
