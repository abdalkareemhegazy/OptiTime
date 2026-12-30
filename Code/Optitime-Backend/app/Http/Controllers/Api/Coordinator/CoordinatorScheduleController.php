<?php

namespace App\Http\Controllers\Api\Coordinator;

use App\Enums\WindowType;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\SyncScheduleSessionsRequest;
use App\Models\CourseOffering;
use App\Models\CourseSectionInstructor;
use App\Models\ScheduleSession;
use App\Models\SemesterSchedulePlan;
use App\Scheduling\DayMapping;
use App\Services\AuditLogger;
use App\Services\Calendar\WindowService;
use App\Services\NotificationDispatchService;
use App\Services\ScheduleGenerateService;
use App\Services\ScheduleSessionStudentAssignmentService;
use App\Services\Scheduling\ScheduleConflicts;
use App\Support\Access\Reach;
use App\Support\Scheduling\Seats;
use App\Support\Scheduling\WeekLectures;
use App\Support\Scheduling\WeekPattern;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CoordinatorScheduleController extends Controller
{
    /**
     * Saves the week on the board into its version, and answers with it as the
     * version's lectures are read (`GET /schedule-versions/{id}/lectures`).
     */
    public function syncSessions(
        SyncScheduleSessionsRequest $request,
        string $id,
        ScheduleSessionStudentAssignmentService $sessionStudentAssignment,
        ScheduleGenerateService $generator
    ): JsonResponse {
        $plan = SemesterSchedulePlan::query()->findOrFail($id);
        // Only a draft or a returned version changes; one submitted is waiting
        // for academic affairs, one approved or published is decided (Phase 6, step 5).
        if (! $plan->isEditable()) {
            throw BusinessRuleException::of('SCH_VERSION_NOT_EDITABLE', 409, details: ['status' => $plan->status]);
        }
        if ($plan->faculty_id === null ? ! Reach::isGlobal($request->user(), 'schedules.update') : ! Reach::covers($request->user(), 'schedules.update', null, (string) $plan->faculty_id)) {
            throw BusinessRuleException::of('GEN_FORBIDDEN_SCOPE', 403, details: ['permission' => 'schedules.update']);
        }
        if ($request->filled('lock_version') && (int) $request->input('lock_version') !== (int) $plan->lock_version) {
            throw BusinessRuleException::of('SCH_VERSION_STALE', 409, details: ['lock_version' => (int) $plan->lock_version]);
        }
        // Building a term's timetable is held to its windows, once it has any.
        app(WindowService::class)->assertOpen($plan->semester, WindowType::Timetabling);

        $sessionsIn = $request->validated()['sessions'];
        $semesterId = $plan->semester_id;

        $errors = [];
        $normalized = [];
        // Read together: a term's week names thousands of each.
        $offerings = CourseOffering::query()->whereIn('id', array_column($sessionsIn, 'course_offering_id'))->get()->keyBy('id');
        $assignments = CourseSectionInstructor::query()->with('section')->whereIn('id', array_column($sessionsIn, 'section_instructor_id'))->get()->keyBy('id');

        foreach ($sessionsIn as $index => $row) {
            $dayShort = DayMapping::toShort($row['day']);
            $start = $this->normalizeTimeString($row['start']);
            $end = $this->normalizeTimeString($row['end']);
            if ($start >= $end) {
                $errors[] = "sessions.{$index}: start_time must be before end_time";

                continue;
            }

            $offering = $offerings->get($row['course_offering_id']);
            if (! $offering || $offering->semester_id !== $semesterId) {
                $errors[] = "sessions.{$index}: course_offering_id must belong to this plan semester";

                continue;
            }

            $csi = $assignments->get($row['section_instructor_id']);
            if (! $csi || ! $csi->section) {
                $errors[] = "sessions.{$index}: invalid section_instructor_id";

                continue;
            }
            if ($csi->section->course_id !== $offering->course_id) {
                $errors[] = "sessions.{$index}: section instructor does not match course offering course";

                continue;
            }

            $normalized[] = [
                'id' => isset($row['id']) && is_string($row['id']) ? $row['id'] : null,
                'room_id' => $row['room_id'],
                'section_instructor_id' => $row['section_instructor_id'],
                'course_offering_id' => $row['course_offering_id'],
                'day_value' => $dayShort,
                'start_time' => $start,
                'end_time' => $end,
                'instructor_id' => $csi->instructor_id,
                // Null when the board did not say: the lecture keeps what it had.
                'week_pattern' => isset($row['week_pattern']) ? WeekPattern::normalize($row['week_pattern']) : null,
                'is_locked' => array_key_exists('is_locked', $row) && $row['is_locked'] !== null ? (bool) $row['is_locked'] : null,
            ];
        }

        if ($errors !== []) {
            return response()->json(['message' => 'Validation failed.', 'errors' => $errors], 422);
        }

        $preFinalValidation = $generator->validateSessionsBeforePublish(
            (string) $semesterId,
            $sessionsIn,
            null,
            null,
            null,
            false
        );
        if (! $preFinalValidation['ok']) {
            return response()->json([
                'message' => 'Final hard-constraint validation failed.',
                'errors' => $preFinalValidation['errors'],
                'meta' => [
                    'hard_violations' => $preFinalValidation['hard_count'],
                    'hard_breakdown' => $preFinalValidation['hard_breakdown'],
                ],
            ], 422);
        }

        try {
            DB::transaction(function () use ($plan, $normalized, $sessionStudentAssignment, $request): void {
                // A lecture already saved is changed in place and keeps its id; the
                // rest are made, and the ones no longer on the board go.
                $existing = ScheduleSession::query()->where('schedule_plan_id', $plan->id)->get()->keyBy(fn ($s) => (string) $s->id);
                $kept = [];
                foreach ($normalized as $s) {
                    $lecture = $s['id'] !== null ? ($existing[$s['id']] ?? null) : null;
                    if ($lecture !== null && isset($kept[(string) $lecture->id])) {
                        $lecture = null;
                    }
                    $fields = [
                        'room_id' => $s['room_id'],
                        'section_instructor_id' => $s['section_instructor_id'],
                        'course_offering_id' => $s['course_offering_id'],
                        'day_value' => $s['day_value'],
                        'start_time' => $s['start_time'],
                        'end_time' => $s['end_time'],
                    ] + (self::meetingFields($s, $lecture, $request->user()?->id));
                    if ($lecture !== null) {
                        $lecture->fill($fields)->save();
                    } else {
                        $lecture = ScheduleSession::query()->create($fields + ['schedule_plan_id' => $plan->id]);
                    }
                    $kept[(string) $lecture->id] = true;
                }
                ScheduleSession::query()->where('schedule_plan_id', $plan->id)
                    ->whereNotIn('id', $kept === [] ? [''] : array_keys($kept))
                    ->delete();
                $algorithm = $request->input('generated.algorithm');
                $plan->forceFill(['lock_version' => (int) $plan->lock_version + 1] + ($algorithm ? [
                    'selected_algorithm' => $algorithm,
                    'generated_at' => now(),
                    'source' => $plan->source === 'cloned' ? 'cloned' : 'generated',
                ] : []))->save();

                $sessionStudentAssignment->syncForPlan((string) $plan->id);
                $postErrors = $this->postAssignmentValidationErrors(
                    (string) $plan->id,
                    $sessionStudentAssignment,
                );
                if ($postErrors !== []) {
                    throw ValidationException::withMessages($postErrors);
                }
            });
        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'Final validation failed after student assignment.',
                'errors' => $this->flattenValidationErrors($e),
                'meta' => ['problems' => $this->problemCounts($e)],
            ], 422);
        }

        $shouldNotify = $request->has('notify')
            ? $request->boolean('notify')
            : strtolower(trim((string) $plan->status)) === 'published';
        if ($shouldNotify) {
            $this->notifyPlanStakeholders(
                (string) $plan->id,
                'Schedule updated',
                'Your weekly schedule has been updated. Tap to open it.',
                'schedule_updated'
            );
        }

        AuditLogger::log($request->user(), 'schedules.update', SemesterSchedulePlan::class, $plan->id, ['sessions_synced' => count($normalized)], $request);

        $plan->refresh();

        return response()->json([
            'version' => ['id' => (string) $plan->id, 'status' => (string) $plan->status, 'lock_version' => (int) $plan->lock_version],
        ] + WeekLectures::of([(string) $plan->id]));
    }

    /**
     * A lecture's weeks and lock as the board sent them (Phase 6, step 6). Who
     * locked it, and when, stays while it stays locked; what the board did not
     * send keeps what the lecture had.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function meetingFields(array $row, ?ScheduleSession $lecture, ?string $userId): array
    {
        $fields = [];
        if ($row['week_pattern'] !== null) {
            $fields['week_pattern'] = $row['week_pattern'];
        }
        if ($row['is_locked'] === true && ! (bool) ($lecture?->is_locked ?? false)) {
            $fields += ['is_locked' => true, 'locked_by' => $userId, 'locked_at' => now()];
        } elseif ($row['is_locked'] === false) {
            $fields += ['is_locked' => false, 'locked_by' => null, 'locked_at' => null];
        }

        return $fields;
    }

    /**
     * Checks the week the board holds, unsaved (Phase 6, step 6): which rules
     * each lecture breaks, so a move is judged the moment it is made rather
     * than at the save. A faculty's week is held against the other faculties'
     * versions in force too. Nothing is written.
     */
    public function check(Request $request, string $id, ScheduleConflicts $conflicts): JsonResponse
    {
        $plan = $this->boardPlanFor($request, $id);
        $data = $request->validate(self::weekRules());

        if ($data['sessions'] === []) {
            return response()->json([
                'ok' => true, 'hard_count' => 0, 'breakdown' => (object) [], 'lectures' => (object) [], 'soft_penalty' => 0,
                'conflicts' => [], 'quality' => null,
            ]);
        }
        // Which rules each lecture breaks, and, since step 8, the week's
        // conflicts one by one and its quality out of 100.
        $result = $conflicts->checkBoard($plan, $data['sessions']);

        return response()->json([
            'ok' => $result['ok'],
            'hard_count' => $result['hard_count'],
            'breakdown' => (object) $result['breakdown'],
            'lectures' => (object) $result['lectures'],
            'soft_penalty' => $result['soft_penalty'],
            'conflicts' => $result['conflicts'],
            'quality' => $result['quality'],
        ]);
    }

    /**
     * The ways to mend one conflict of the board's unsaved week (Phase 6,
     * step 8): another room, another time, a swap, each checked against the
     * whole week, with what it does to the quality. Nothing is written; the
     * board applies the one chosen as a move of its own.
     */
    public function suggestions(Request $request, string $id, ScheduleConflicts $conflicts): JsonResponse
    {
        $plan = $this->boardPlanFor($request, $id);
        $data = $request->validate(self::weekRules() + [
            'key' => ['required', 'string', 'size:32'],
            'locked' => ['nullable', 'array', 'max:3000'],
            'locked.*' => ['string', 'max:64'],
        ]);

        return response()->json($conflicts->suggest($plan, $data['sessions'], $data['key'], $data['locked'] ?? []));
    }

    /** A plan the asker may build on the board: their reach over its faculty, or the whole institution. */
    private function boardPlanFor(Request $request, string $id): SemesterSchedulePlan
    {
        $plan = SemesterSchedulePlan::query()->findOrFail($id);
        if ($plan->faculty_id === null ? ! Reach::isGlobal($request->user(), 'schedules.update') : ! Reach::covers($request->user(), 'schedules.update', null, (string) $plan->faculty_id)) {
            throw BusinessRuleException::of('GEN_FORBIDDEN_SCOPE', 403, details: ['permission' => 'schedules.update']);
        }

        return $plan;
    }

    /** The week the board sends, unsaved: each lecture with the board's own id for it. */
    private static function weekRules(): array
    {
        return [
            'sessions' => ['present', 'array', 'max:3000'],
            // The board's own id for each lecture, saved or not: the answer is keyed by it.
            'sessions.*.id' => ['required', 'string', 'max:64'],
            'sessions.*.room_id' => ['required', 'uuid'],
            'sessions.*.section_instructor_id' => ['required', 'uuid'],
            'sessions.*.course_offering_id' => ['required', 'uuid'],
            'sessions.*.day' => ['required', 'string', 'max:32'],
            'sessions.*.start' => ['required', 'string', 'max:8'],
            'sessions.*.end' => ['required', 'string', 'max:8'],
            'sessions.*.week_pattern' => ['nullable', 'string', 'in:every,odd,even'],
        ];
    }

    /**
     * The term's sections in the board's scope, each with the meetings its
     * week asks for (Phase 6, step 6): the board lists the ones it does not
     * hold yet, to be dragged onto the week.
     */
    public function requirements(Request $request, ScheduleGenerateService $generator): JsonResponse
    {
        $data = $request->validate([
            'semester_id' => 'required|uuid|exists:semesters,id',
            'faculty_id' => 'nullable|uuid|exists:faculties,id',
            'department_id' => 'nullable|uuid|exists:departments,id',
            'settings_id' => 'nullable|uuid|exists:schedule_settings,id',
        ]);
        $facultyId = $data['faculty_id'] ?? null;
        $departmentId = $data['department_id'] ?? null;
        $user = $request->user();
        $reached = $facultyId === null && $departmentId === null
            ? Reach::isGlobal($user, 'schedules.update')
            : Reach::covers($user, 'schedules.update', $departmentId, $facultyId);
        if (! $reached) {
            throw BusinessRuleException::of('GEN_FORBIDDEN_SCOPE', 403, details: ['permission' => 'schedules.update']);
        }

        $asked = $generator->requirements(
            (string) $data['semester_id'],
            ['faculty_id' => $facultyId, 'department_id' => $departmentId],
            $data['settings_id'] ?? null,
        );

        return response()->json(['sections' => $asked['sections'], 'courses' => (object) $asked['courses'], 'teachers' => (object) $asked['teachers']]);
    }

    private function normalizeTimeString(string $value): string
    {
        $t = trim($value);
        if (strlen($t) === 5 && preg_match('/^\d{2}:\d{2}$/', $t)) {
            return $t.':00';
        }

        return $t;
    }

    /**
     * @return array<string, list<string>>
     */
    /**
     * What stops a week once its students are in it.
     *
     * A teacher below their contracted minimum is not one of these. The hours a
     * teacher has come from the sections they are assigned, not from where the
     * lectures are put, so no timetable can raise them; and a week published
     * department by department leaves anybody who also teaches elsewhere short
     * until the rest is in. Refusing the week for it kept every student without
     * a timetable over a staffing matter. It is reported instead — the publish
     * dialog names them — while a teacher over their maximum still stops it.
     */
    private function postAssignmentValidationErrors(
        string $planId,
        ScheduleSessionStudentAssignmentService $sessionStudentAssignment,
    ): array {
        $errorsByKey = [];

        $studentOverlapErrors = $sessionStudentAssignment->detectStudentOverlapErrorsForPlan($planId);
        if ($studentOverlapErrors !== []) {
            $errorsByKey['student_schedule'] = $studentOverlapErrors;
        }

        $roomCapacityErrors = $sessionStudentAssignment->detectRoomCapacityErrorsForPlan($planId);
        if ($roomCapacityErrors !== []) {
            $errorsByKey['room_capacity'] = $roomCapacityErrors;
        }

        $studentEligibilityErrors = $sessionStudentAssignment->detectStudentEligibilityErrorsForPlan($planId);
        if ($studentEligibilityErrors !== []) {
            $errorsByKey['student_eligibility'] = $studentEligibilityErrors;
        }

        $instructorLoadErrors = $sessionStudentAssignment->detectInstructorWeeklyLoadErrorsForPlan($planId, false);
        if ($instructorLoadErrors !== []) {
            $errorsByKey['instructor_workload'] = $instructorLoadErrors;
        }

        return $errorsByKey;
    }

    /**
     * How many problems of each kind stopped the week — student_schedule,
     * room_capacity, student_eligibility, instructor_workload — so a screen
     * can say which check refused it instead of guessing from English text.
     *
     * @return array<string, int>
     */
    private function problemCounts(ValidationException $e): array
    {
        return array_map(fn (array $messages): int => count($messages), $e->errors());
    }

    /**
     * @return list<string>
     */
    private function flattenValidationErrors(ValidationException $e): array
    {
        $out = [];
        foreach ($e->errors() as $key => $messages) {
            foreach ($messages as $message) {
                $out[] = "{$key}: {$message}";
            }
        }

        return $out === [] ? ['Validation failed.'] : $out;
    }

    private function notifyPlanStakeholders(
        string $planId,
        string $title,
        string $message,
        string $type,
        ?NotificationDispatchService $notificationDispatch = null
    ): void {
        $dispatch = $notificationDispatch ?? app(NotificationDispatchService::class);

        $instructorUserIds = ScheduleSession::query()
            ->where('schedule_plan_id', $planId)
            ->join('course_section_instructors', 'course_section_instructors.id', '=', 'schedule_sessions.section_instructor_id')
            ->join('instructors', 'instructors.id', '=', 'course_section_instructors.instructor_id')
            ->pluck('instructors.user_id')
            ->unique()
            ->values()
            ->all();

        $studentUserIds = Seats::studentsOf([(string) $planId]);

        $dispatch->notifyUsers(
            $instructorUserIds,
            $title,
            $message,
            $type,
            'high',
            [
                'route' => '/instructor/weekly-schedule',
                'link' => '/instructor/weekly-schedule',
                'plan_id' => $planId,
            ]
        );

        $dispatch->notifyUsers(
            $studentUserIds,
            $title,
            $message,
            $type,
            'high',
            [
                'route' => '/student/weekly-schedule',
                'link' => '/student/weekly-schedule',
                'plan_id' => $planId,
            ]
        );
    }
}
