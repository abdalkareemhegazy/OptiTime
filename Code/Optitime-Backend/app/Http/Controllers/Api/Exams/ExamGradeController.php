<?php

namespace App\Http\Controllers\Api\Exams;

use App\Http\Controllers\Controller;
use App\Models\ScheduleSession;
use App\Models\ScheduleSessionStudent;
use App\Scheduling\DayMapping;
use App\Services\AuditLogger;
use App\Services\NotificationDispatchService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The marks of one sitting.
 *
 * This used to answer with every student of every sitting in the semester, as
 * raw Eloquent rows with their nested user records attached — a whole term's
 * roster to fill one screen. It answers for the sitting being worked on.
 */
class ExamGradeController extends Controller
{
    private const MAX_COMPONENT = 25;

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'schedule_session_id' => 'required|uuid|exists:schedule_sessions,id',
        ]);

        $session = ScheduleSession::query()
            ->with([
                'room',
                'courseOffering.course',
                'sectionInstructor.section',
                'sectionInstructor.instructor.user',
            ])
            ->findOrFail((string) $request->input('schedule_session_id'));

        $rows = ScheduleSessionStudent::query()
            ->where('schedule_session_id', (string) $session->id)
            ->with('student.user')
            ->get()
            ->map(fn (ScheduleSessionStudent $row) => $this->toRow($row))
            // An exam sheet is read by university number, not by insertion order.
            ->sortBy('university_number')
            ->values()
            ->all();

        $graded = count(array_filter($rows, fn ($row) => $row['graded']));

        return response()->json([
            'session' => $this->sessionContext($session, count($rows), $graded),
            'students' => $rows,
        ]);
    }

    public function storeOrUpdate(Request $request, NotificationDispatchService $notificationDispatch): JsonResponse
    {
        $data = $request->validate([
            'student_id' => 'required|uuid|exists:students,user_id',
            'schedule_session_id' => 'required|uuid|exists:schedule_sessions,id',
            'oral' => 'nullable|numeric|min:0|max:'.self::MAX_COMPONENT,
            'lab' => 'nullable|numeric|min:0|max:'.self::MAX_COMPONENT,
            'midterm' => 'nullable|numeric|min:0|max:'.self::MAX_COMPONENT,
            'final' => 'nullable|numeric|min:0|max:'.self::MAX_COMPONENT,
        ]);

        $session = ScheduleSession::query()->findOrFail((string) $data['schedule_session_id']);
        if ((string) $session->grades_entry_status === 'closed' || $session->grades_marked_done_at !== null) {
            return response()->json([
                'message' => 'Grades cannot be edited because this sitting is closed.',
                'code' => 'closed',
            ], 422);
        }

        $row = ScheduleSessionStudent::query()
            ->where('student_id', (string) $data['student_id'])
            ->where('schedule_session_id', (string) $data['schedule_session_id'])
            ->first();
        if (! $row) {
            return response()->json([
                'message' => 'This student does not sit this session.',
                'code' => 'not_enrolled',
            ], 422);
        }

        $oral = $this->normalizeComponent($data['oral'] ?? 0);
        $lab = $this->normalizeComponent($data['lab'] ?? 0);
        $midterm = $this->normalizeComponent($data['midterm'] ?? 0);
        $final = $this->normalizeComponent($data['final'] ?? 0);
        $total = round($oral + $lab + $midterm + $final, 2);
        $letter = $this->letterGradeForTotal($total);

        $payload = [
            'oral' => $oral,
            'lab' => $lab,
            'midterm' => $midterm,
            'final' => $final,
            'total' => $total,
            'letter_grade' => $letter,
            'grade_entered_at' => now(),
        ];
        $row->update($payload);

        $notificationDispatch->notifyUsers(
            [(string) $data['student_id']],
            'New grade posted',
            'A new grade was posted for one of your courses.',
            'grade_posted',
            'high',
            [
                'route' => '/student/grades',
                'link' => '/student/grades',
                'schedule_session_id' => (string) $data['schedule_session_id'],
            ]
        );

        AuditLogger::log($request->user(), 'exam_grades.upsert', ScheduleSessionStudent::class, $row->id, array_merge($data, [
            'computed_total' => $total,
            'computed_letter_grade' => $letter,
        ]), $request);

        return response()->json($this->toRow($row->fresh()->load('student.user')));
    }

    public function exportSessionPdf(Request $request): Response
    {
        $request->validate([
            'schedule_session_id' => 'required|uuid|exists:schedule_sessions,id',
        ]);

        $session = ScheduleSession::query()
            ->with([
                'room',
                'courseOffering.course',
                'sectionInstructor.section',
                'sectionInstructor.instructor.user',
            ])
            ->findOrFail((string) $request->input('schedule_session_id'));

        $rows = ScheduleSessionStudent::query()
            ->where('schedule_session_id', (string) $session->id)
            ->with('student.user')
            ->get()
            ->map(fn (ScheduleSessionStudent $row) => $this->toRow($row))
            ->sortBy('university_number')
            ->values()
            ->all();

        $graded = count(array_filter($rows, fn ($row) => $row['graded']));

        $pdf = Pdf::loadView('pdf.exam_session_grades', [
            'session' => $this->sessionContext($session, count($rows), $graded),
            'rows' => $rows,
            'max' => self::MAX_COMPONENT,
        ]);

        return $pdf->download('session-grades.pdf');
    }

    /**
     * @return array<string, mixed>
     */
    private function toRow(ScheduleSessionStudent $row): array
    {
        $student = $row->student;
        $user = $student?->user;

        return [
            'id' => (string) $row->id,
            'student_id' => (string) $row->student_id,
            'schedule_session_id' => (string) $row->schedule_session_id,
            'name' => (string) ($user?->full_name ?? ''),
            'university_number' => (string) ($student?->university_number ?? ''),
            'year_level' => $student?->year_level,
            'study_status' => (string) ($student?->study_status ?? ''),
            'oral' => (float) $row->oral,
            'lab' => (float) $row->lab,
            'midterm' => (float) $row->midterm,
            'final' => (float) $row->final,
            'total' => (float) $row->total,
            'letter_grade' => (string) ($row->letter_grade ?? ''),
            // A mark of zero and a mark nobody entered are different answers.
            'graded' => $row->grade_entered_at !== null,
            'grade_entered_at' => $row->grade_entered_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function sessionContext(ScheduleSession $session, int $students, int $graded): array
    {
        $course = $session->courseOffering?->course;
        $section = $session->sectionInstructor?->section;

        return [
            'schedule_session_id' => (string) $session->id,
            'section_id' => (string) ($section?->id ?? ''),
            'section_name' => (string) ($section?->section_name ?? ''),
            'day' => DayMapping::toShort((string) $session->day_value),
            'start' => substr((string) $session->start_time, 0, 5),
            'end' => substr((string) $session->end_time, 0, 5),
            'course' => $course ? [
                'id' => (string) $course->id,
                'code' => (string) $course->code,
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
    }

    private function normalizeComponent(mixed $value): float
    {
        $numeric = is_numeric($value) ? (float) $value : 0.0;
        $clamped = max(0.0, min((float) self::MAX_COMPONENT, $numeric));

        return round($clamped, 2);
    }

    private function letterGradeForTotal(float $total): string
    {
        $normalized = max(0.0, min(100.0, $total));

        return match (true) {
            $normalized >= 95 => 'A+',
            $normalized >= 90 => 'A',
            $normalized >= 85 => 'B+',
            $normalized >= 80 => 'B',
            $normalized >= 75 => 'C+',
            $normalized >= 70 => 'C',
            $normalized >= 65 => 'D+',
            $normalized >= 60 => 'D',
            default => 'F',
        };
    }
}
