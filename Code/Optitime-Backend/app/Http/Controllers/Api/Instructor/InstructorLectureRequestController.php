<?php

namespace App\Http\Controllers\Api\Instructor;

use App\Http\Controllers\Controller;
use App\Models\LectureRequest;
use App\Models\Room;
use App\Models\ScheduleSession;
use App\Models\ScheduleSetting;
use App\Models\User;
use App\Scheduling\DayMapping;
use App\Scheduling\TimeGrid;
use App\Scheduling\TimeUtil;
use App\Services\ScheduleSettingsLoader;
use App\Services\AuditLogger;
use App\Services\NotificationDispatchService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InstructorLectureRequestController extends Controller
{
    /** Sunday first, matching Carbon's dayOfWeek and the rest of the system. */
    private const DAY_VALUES = ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'];

    private function instructorId(Request $request): string
    {
        $ins = $request->user()->instructor;
        abort_if(! $ins, 403);

        return (string) $ins->id;
    }

    public function index(Request $request): JsonResponse
    {
        $id = $this->instructorId($request);

        return response()->json(
            LectureRequest::query()
                ->where('instructor_id', $id)
                ->with([
                    'scheduleSession.courseOffering.course',
                    'scheduleSession.sectionInstructor.section',
                    // Which lecture this is about: the session carries its day and
                    // hours already, but without the room a teacher reading their
                    // own requests cannot tell two sittings of a course apart.
                    'scheduleSession.room',
                    'requestedRoom',
                ])
                ->orderByDesc('created_at')
                ->get()
        );
    }

    public function store(Request $request, NotificationDispatchService $notificationDispatch): JsonResponse
    {
        $id = $this->instructorId($request);
        $data = $request->validate([
            'schedule_session_id' => 'required|uuid|exists:schedule_sessions,id',
            'request_type' => 'required|in:apology,makeup',
            'requested_date' => 'required|date',
            // A make-up says when it would be held, not only on which day.
            'requested_start' => 'required_if:request_type,makeup|nullable|date_format:H:i',
            'requested_end' => 'required_if:request_type,makeup|nullable|date_format:H:i|after:requested_start',
            'requested_room_id' => 'nullable|uuid|exists:rooms,id',
            'reason_code' => 'nullable|string|in:'.implode(',', LectureRequest::REASONS),
            'note' => 'nullable|string|max:2000',
        ]);
        $session = ScheduleSession::query()
            ->where('id', $data['schedule_session_id'])
            ->whereHas('sectionInstructor', fn ($q) => $q->where('instructor_id', $id))
            ->with('plan.semester')
            ->firstOrFail();

        $refusal = $this->refuseBadTiming(
            $session,
            $id,
            (string) $data['requested_date'],
            (string) $data['request_type'],
        );
        if ($refusal) {
            return $refusal;
        }

        $isMakeup = $data['request_type'] === 'makeup';
        if ($isMakeup) {
            $refusal = $this->refuseUnworkableMakeup(
                $session,
                $id,
                (string) $data['requested_date'],
                (string) $data['requested_start'],
                (string) $data['requested_end'],
                $data['requested_room_id'] ?? null,
            );
            if ($refusal) {
                return $refusal;
            }
        }

        $row = LectureRequest::query()->create([
            'schedule_session_id' => $data['schedule_session_id'],
            'instructor_id' => $id,
            'request_type' => $data['request_type'],
            'requested_date' => $data['requested_date'],
            // Only a make-up proposes a time and a room; an apology is for the
            // lecture's own sitting, which already has both.
            'requested_start' => $isMakeup ? $data['requested_start'] : null,
            'requested_end' => $isMakeup ? $data['requested_end'] : null,
            'requested_room_id' => $isMakeup ? ($data['requested_room_id'] ?? null) : null,
            'reason_code' => $data['reason_code'] ?? null,
            'note' => $data['note'] ?? null,
            'status' => 'pending',
        ]);

        $coordinatorIds = User::query()
            ->whereHas('role', fn ($q) => $q->where('code', 'coordinator'))
            ->pluck('id')
            ->all();
        $notificationDispatch->notifyUsers(
            $coordinatorIds,
            'New lecture request',
            'An instructor submitted a lecture request that needs your review.',
            'lecture_request_submitted',
            'high',
            [
                'route' => '/coordinator/lecture-requests',
                'link' => '/coordinator/lecture-requests',
                'lecture_request_id' => (string) $row->id,
            ]
        );

        AuditLogger::log($request->user(), 'instructor.requests.create', LectureRequest::class, $row->id, $data, $request);

        return response()->json($row->load([
            'scheduleSession.courseOffering.course',
            'scheduleSession.sectionInstructor.section',
            'scheduleSession.room',
            'requestedRoom',
        ]), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $instructorId = $this->instructorId($request);
        $row = LectureRequest::query()
            ->where('id', $id)
            ->where('instructor_id', $instructorId)
            ->with('scheduleSession.plan.semester')
            ->firstOrFail();

        if ((string) $row->status !== 'pending') {
            return response()->json([
                'message' => 'Only pending lecture requests can be edited.',
                'code' => 'not_pending',
                'status' => (string) $row->status,
            ], 422);
        }

        $data = $request->validate([
            'requested_date' => 'required|date',
            'requested_start' => 'nullable|date_format:H:i',
            'requested_end' => 'nullable|date_format:H:i|after:requested_start',
            'requested_room_id' => 'nullable|uuid|exists:rooms,id',
            'reason_code' => 'nullable|string|in:'.implode(',', LectureRequest::REASONS),
            'note' => 'nullable|string|max:2000',
        ]);

        // Moving a waiting request to a new date has to clear the same bar that
        // creating one does, or every rule below could be walked around by
        // asking for a valid date first and then editing it.
        if ($row->scheduleSession) {
            $refusal = $this->refuseBadTiming(
                $row->scheduleSession,
                $instructorId,
                (string) $data['requested_date'],
                (string) $row->request_type,
                (string) $row->id,
            );
            if ($refusal) {
                return $refusal;
            }
        }

        // A make-up moved to another date keeps its hours unless new ones are
        // given, and whatever it ends up proposing has to be workable there.
        $changes = [
            'requested_date' => $data['requested_date'],
            'note' => $data['note'] ?? null,
        ];
        if (array_key_exists('reason_code', $data)) {
            $changes['reason_code'] = $data['reason_code'];
        }
        if ((string) $row->request_type === 'makeup') {
            $start = $data['requested_start'] ?? ($row->requested_start ? substr((string) $row->requested_start, 0, 5) : null);
            $end = $data['requested_end'] ?? ($row->requested_end ? substr((string) $row->requested_end, 0, 5) : null);
            $room = array_key_exists('requested_room_id', $data) ? $data['requested_room_id'] : $row->requested_room_id;
            if ($start && $end && $row->scheduleSession) {
                $refusal = $this->refuseUnworkableMakeup(
                    $row->scheduleSession,
                    $instructorId,
                    (string) $data['requested_date'],
                    $start,
                    $end,
                    $room,
                );
                if ($refusal) {
                    return $refusal;
                }
            }
            $changes['requested_start'] = $start;
            $changes['requested_end'] = $end;
            $changes['requested_room_id'] = $room;
        }

        $row->update($changes);

        AuditLogger::log($request->user(), 'instructor.requests.update', LectureRequest::class, $row->id, $data, $request);

        return response()->json($row->fresh()->load([
            'scheduleSession.courseOffering.course',
            'scheduleSession.sectionInstructor.section',
            'scheduleSession.room',
            'requestedRoom',
        ]));
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $instructorId = $this->instructorId($request);
        $row = LectureRequest::query()
            ->where('id', $id)
            ->where('instructor_id', $instructorId)
            ->firstOrFail();

        if ((string) $row->status !== 'pending') {
            return response()->json([
                'message' => 'Only pending lecture requests can be deleted.',
                'code' => 'not_pending',
                'status' => (string) $row->status,
            ], 422);
        }

        $row->delete();
        AuditLogger::log($request->user(), 'instructor.requests.delete', LectureRequest::class, $id, null, $request);

        return response()->json(['deleted' => true]);
    }

    /**
     * Everything that makes a requested date meaningful.
     *
     * All of this lived in the dialog and nowhere else, so a request that did
     * not come through that form — another client, a stale tab, a direct call —
     * could be stored for a date in the past, on a weekday the lecture is not
     * taught, outside the term entirely, or twice over.
     *
     * @return JsonResponse|null the refusal, or null when the date is sound
     */
    private function refuseBadTiming(
        ScheduleSession $session,
        string $instructorId,
        string $requestedDate,
        string $requestType,
        string $ignoreRequestId = '',
    ): ?JsonResponse {
        $date = CarbonImmutable::parse($requestedDate)->startOfDay();

        if ($date->lessThanOrEqualTo(CarbonImmutable::now()->startOfDay())) {
            return $this->refuse('requested_date_not_future', 'The requested date must be in the future.');
        }

        $semester = $session->plan?->semester;
        if ($semester?->start_date && $semester?->end_date) {
            $from = CarbonImmutable::parse($semester->start_date)->startOfDay();
            $to = CarbonImmutable::parse($semester->end_date)->startOfDay();
            if ($date->lessThan($from) || $date->greaterThan($to)) {
                return $this->refuse('outside_semester', 'The requested date falls outside the semester.', [
                    'start_date' => $from->toDateString(),
                    'end_date' => $to->toDateString(),
                ]);
            }
        }

        // A makeup is deliberately held on some other day; an apology is for a
        // particular sitting of the lecture, so it has to land on its weekday.
        $lectureDay = DayMapping::toShort((string) $session->day_value);
        if ($requestType === 'apology' && (self::DAY_VALUES[$date->dayOfWeek] ?? '') !== $lectureDay) {
            return $this->refuse('day_mismatch', 'An apology must fall on the day the lecture is taught.', [
                'day' => $lectureDay,
            ]);
        }

        $duplicate = LectureRequest::query()
            ->where('schedule_session_id', (string) $session->id)
            ->where('instructor_id', $instructorId)
            ->where('request_type', $requestType)
            ->where('status', 'pending')
            ->whereDate('requested_date', $date->toDateString())
            ->when($ignoreRequestId !== '', fn ($q) => $q->where('id', '!=', $ignoreRequestId))
            ->exists();
        if ($duplicate) {
            return $this->refuse('duplicate', 'A request for this lecture and date is already waiting.');
        }

        return null;
    }

    /**
     * Whether a proposed make-up could actually be held.
     *
     * A proposal the coordinator cannot use is worse than none: it has to be at
     * a time the teaching day allows on that weekday, not on top of another of
     * the teacher's own lectures, and not in a room already taken then. The
     * lecture being made up is left out of the teacher's clashes — the make-up
     * stands in for a sitting of it that is not happening.
     *
     * @return JsonResponse|null the refusal, or null when it could be held
     */
    private function refuseUnworkableMakeup(
        ScheduleSession $session,
        string $instructorId,
        string $requestedDate,
        string $start,
        string $end,
        ?string $roomId,
    ): ?JsonResponse {
        $date = CarbonImmutable::parse($requestedDate)->startOfDay();
        $day = self::DAY_VALUES[$date->dayOfWeek] ?? '';
        $from = TimeUtil::toMinutes($start);
        $to = TimeUtil::toMinutes($end);

        $root = ScheduleSetting::query()->with(['studyDays', 'breakTimes'])->orderBy('created_at')->first();
        if ($root) {
            $grid = TimeGrid::for(ScheduleSettingsLoader::toScheduleSettings($root));
            if (! $grid->isLegal(DayMapping::toLong($day), $from, $to)) {
                return $this->refuse('makeup_not_teachable', 'The make-up falls outside the teaching day.', [
                    'day' => $day,
                ]);
            }
        }

        $sameDay = ScheduleSession::query()
            ->where('schedule_plan_id', (string) $session->schedule_plan_id)
            ->where('day_value', $day)
            ->where('id', '!=', (string) $session->id)
            ->where('start_time', '<', $end.':00')
            ->where('end_time', '>', $start.':00');

        $own = (clone $sameDay)
            ->whereHas('sectionInstructor', fn ($q) => $q->where('instructor_id', $instructorId))
            ->with('courseOffering.course')
            ->first();
        if ($own) {
            $course = $own->courseOffering?->course;

            return $this->refuse('makeup_clashes_own_lecture', 'The make-up clashes with another of your lectures.', [
                'course' => (string) ($course?->name_ar ?: $course?->code ?? ''),
                'start' => substr((string) $own->start_time, 0, 5),
                'end' => substr((string) $own->end_time, 0, 5),
            ]);
        }

        if ($roomId) {
            $room = Room::query()->find($roomId);
            if (! $room || strtolower((string) $room->status) !== 'available') {
                return $this->refuse('makeup_room_unavailable', 'That room is out of service.');
            }
            $busy = (clone $sameDay)->where('room_id', $roomId)->first();
            if ($busy) {
                return $this->refuse('makeup_room_busy', 'That room is taken at that time.', [
                    'start' => substr((string) $busy->start_time, 0, 5),
                    'end' => substr((string) $busy->end_time, 0, 5),
                ]);
            }
        }

        return null;
    }

    /**
     * A code as well as a sentence, so the page can say why in its own words
     * rather than showing the server's English back to the reader.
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
}
