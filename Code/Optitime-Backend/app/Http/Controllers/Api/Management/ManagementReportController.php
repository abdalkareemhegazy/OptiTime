<?php

namespace App\Http\Controllers\Api\Management;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Instructor;
use App\Models\LectureRequest;
use App\Models\Resource;
use App\Models\Room;
use App\Models\ScheduleSession;
use App\Models\ScheduleSessionStudent;
use App\Models\ScheduleSetting;
use App\Models\Semester;
use App\Models\SemesterSchedulePlan;
use App\Models\Student;
use App\Scheduling\DayMapping;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What senior management is shown about the institution's week.
 *
 * The reports here used to answer smaller questions than their names promised.
 * "Classroom occupancy" counted the distinct rooms a plan touched — a room used
 * for one hour and a room used all week counted the same, and the rate had no
 * denominator in time. "Resource utilisation" returned the resources table with
 * no utilisation in it at all and ignored the term it was asked about. "Peak
 * periods" grouped by start time, so a lecture running 09:00-11:00 was invisible
 * at 10:00 — the one thing a peak reading is for. The compliance sweep compared
 * every session with every other one (quadratic, and a fatal on any session
 * whose instructor row had gone), then answered with bare row ids.
 *
 * Every reading below is measured in hours against the teaching week the
 * schedule settings actually define, every row carries both names so an Arabic
 * reader is not handed English, and nothing returns an id as if it were an
 * answer. Each endpoint reports its own `state` so "no timetable published yet"
 * can never be read as "nothing is happening".
 */
class ManagementReportController extends Controller
{
    /** Any one of these lets a reader see the shared overview. */
    private const REPORT_PERMISSIONS = [
        'reports.classroom_occupancy',
        'reports.lab_utilization',
        'reports.study_hours',
        'reports.peak_periods',
        'reports.resource_utilization',
        'reports.compliance',
    ];

    private const DAY_ORDER = [
        'saturday' => 0, 'sunday' => 1, 'monday' => 2, 'tuesday' => 3,
        'wednesday' => 4, 'thursday' => 5, 'friday' => 6,
    ];

    /* ---- Terms ------------------------------------------------------------ */

    /** The terms management can look at, the running one first. */
    public function semesters(): JsonResponse
    {
        $rows = Semester::query()
            ->orderByDesc('is_active')
            ->orderByDesc('start_date')
            ->get()
            ->map(fn (Semester $row) => $this->semesterPayload($row))
            ->values()
            ->all();

        return response()->json($rows);
    }

    /* ---- The whole week, in one reading ----------------------------------- */

    /**
     * Everything the management home screen needs, measured once.
     *
     * The dashboard used to have nothing of its own for this role, so it fell
     * through to a greeting. Six separate report calls to draw one screen would
     * have been six chances to half-load it, so the screen asks once.
     */
    public function overview(Request $request): JsonResponse
    {
        $request->validate(['semester_id' => 'nullable|uuid|exists:semesters,id']);
        $this->requireAnyReportPermission($request);

        $semester = $this->resolveSemester($request->input('semester_id'));
        if (! $semester) {
            return response()->json(
                ['state' => 'no_semester', 'semester' => null, 'plan' => null, 'frame' => $this->frame(), 'catalogue' => null]
                + $this->emptyOverview()
            );
        }

        $plan = $this->publishedPlan((string) $semester->id);
        $frame = $this->frame();
        $base = [
            'semester' => $this->semesterPayload($semester),
            'plan' => $plan ? $this->planPayload($plan) : null,
            'frame' => $frame,
            'catalogue' => $this->catalogue((string) $semester->id),
        ];

        if (! $plan) {
            return response()->json(['state' => 'not_published'] + $base + $this->emptyOverview());
        }

        $sessions = $this->sessions((string) $plan->id);
        $rooms = Room::query()->orderBy('name_ar')->get();
        $roomHours = $this->roomHours($sessions);
        $availablePerRoom = $frame['teaching_hours_per_week'];

        $bookedHours = round($roomHours->sum(), 2);
        $availableHours = round($availablePerRoom * max(1, $rooms->count()), 2);
        $labRooms = $rooms->where('type', 'lab');
        $labHours = round($roomHours->only($labRooms->pluck('id')->all())->sum(), 2);

        $perDay = $this->perDay($sessions, $frame['days']);
        $peak = $this->peakWindows($sessions, $frame, $rooms->count(), 1);
        $violations = $this->sweep($sessions, $frame);
        $grading = $this->grading($sessions);
        $load = $this->instructorLoad($sessions);

        $busiest = $perDay ? collect($perDay)->sortByDesc('hours')->first() : null;
        $quietest = $perDay ? collect($perDay)->sortBy('hours')->first() : null;

        $occupancyRate = $availableHours > 0 ? round($bookedHours / $availableHours, 4) : 0.0;

        $payload = [
            'state' => 'published',
            'totals' => [
                'sessions' => $sessions->count(),
                'weekly_hours' => $bookedHours,
                'rooms' => $rooms->count(),
                'rooms_used' => $roomHours->filter(fn ($h) => $h > 0)->count(),
                'lab_rooms' => $labRooms->count(),
                'instructors' => $load['total'],
                'sections' => $sessions->pluck('sectionInstructor.section_id')->filter()->unique()->count(),
                'seats' => (int) $sessions->sum(fn ($s) => (int) ($s->sectionInstructor?->section?->capacity ?? 0)),
                'students' => $grading['students'],
            ],
            'occupancy' => [
                'booked_hours' => $bookedHours,
                'available_hours' => $availableHours,
                'occupancy_rate' => $occupancyRate,
                'used_rooms' => $roomHours->filter(fn ($h) => $h > 0)->count(),
                'total_rooms' => $rooms->count(),
                'idle_rooms' => max(0, $rooms->count() - $roomHours->filter(fn ($h) => $h > 0)->count()),
            ],
            'labs' => [
                'lab_rooms' => $labRooms->count(),
                'lab_hours' => $labHours,
                'lab_available_hours' => round($availablePerRoom * $labRooms->count(), 2),
                'lab_rate' => $labRooms->count() > 0 && $availablePerRoom > 0
                    ? round($labHours / ($availablePerRoom * $labRooms->count()), 4)
                    : 0.0,
            ],
            'week' => $perDay,
            'busiest_day' => $busiest,
            'quietest_day' => $quietest,
            'peak' => $peak[0] ?? null,
            'compliance' => [
                'ok' => $violations === [],
                'total' => count($violations),
                'by_type' => $this->countByType($violations),
            ],
            'grading' => $grading,
            'instructors' => $load,
            'requests' => $this->requests((string) $plan->id),
        ];

        $payload['alerts'] = $this->alerts($payload);

        return response()->json($payload + $base);
    }

    /* ---- Rooms ------------------------------------------------------------ */

    /**
     * How hard each room is worked, not merely whether it was touched.
     */
    public function classroomOccupancy(Request $request): JsonResponse
    {
        $request->validate(['semester_id' => 'nullable|uuid|exists:semesters,id']);

        [$semester, $plan, $frame] = $this->context($request);
        if (! $semester) {
            return response()->json($this->emptyReport('no_semester') + ['rooms' => [], 'totals' => $this->emptyRoomTotals()]);
        }
        $rooms = Room::query()->orderBy('name_ar')->get();
        if (! $plan) {
            return response()->json([
                'state' => 'not_published',
                'semester' => $this->semesterPayload($semester),
                'plan' => null,
                'frame' => $frame,
                'rooms' => [],
                'totals' => ['total_rooms' => $rooms->count()] + $this->emptyRoomTotals(),
            ]);
        }

        $sessions = $this->sessions((string) $plan->id);
        $perRoom = $sessions->groupBy('room_id');
        $available = $frame['teaching_hours_per_week'];

        $rows = $rooms->map(function (Room $room) use ($perRoom, $available, $frame) {
            $own = $perRoom->get($room->id, collect());
            $hours = round($own->sum(fn ($s) => $this->lengthHours($s)), 2);
            $byDay = $own->groupBy(fn ($s) => DayMapping::toLong((string) $s->day_value))
                ->map(fn ($rows) => round($rows->sum(fn ($s) => $this->lengthHours($s)), 2));
            $busiest = $byDay->sortDesc()->keys()->first();
            $tight = $own->filter(
                fn ($s) => (int) ($s->sectionInstructor?->section?->capacity ?? 0) > (int) $room->capacity
            )->count();

            return [
                'id' => (string) $room->id,
                'name_ar' => (string) $room->name_ar,
                'name_en' => (string) $room->name_en,
                'name' => $this->pick($room->name_ar, $room->name_en),
                'type' => (string) $room->type,
                'status' => (string) $room->status,
                'capacity' => (int) $room->capacity,
                'sessions' => $own->count(),
                'hours' => $hours,
                'available_hours' => $available,
                'rate' => $available > 0 ? round($hours / $available, 4) : 0.0,
                'busiest_day' => $busiest,
                'days_used' => $byDay->count(),
                'days_open' => count($frame['days']),
                'over_capacity' => $tight,
            ];
        })->values();

        $booked = round($rows->sum('hours'), 2);
        $availableAll = round($available * max(0, $rooms->count()), 2);

        return response()->json([
            'state' => 'published',
            'semester' => $this->semesterPayload($semester),
            'plan' => $this->planPayload($plan),
            'frame' => $frame,
            'rooms' => $rows->sortByDesc('rate')->values()->all(),
            'totals' => [
                'total_rooms' => $rooms->count(),
                'used_rooms' => $rows->where('sessions', '>', 0)->count(),
                'idle_rooms' => $rows->where('sessions', 0)->count(),
                'booked_hours' => $booked,
                'available_hours' => $availableAll,
                'occupancy_rate' => $availableAll > 0 ? round($booked / $availableAll, 4) : 0.0,
                'over_capacity' => (int) $rows->sum('over_capacity'),
            ],
        ]);
    }

    /* ---- Labs ------------------------------------------------------------- */

    /**
     * Lab rooms, and the lab work that did not land in one.
     */
    public function labUtilization(Request $request): JsonResponse
    {
        $request->validate(['semester_id' => 'nullable|uuid|exists:semesters,id']);

        [$semester, $plan, $frame] = $this->context($request);
        $labRooms = Room::query()->where('type', 'lab')->orderBy('name_ar')->get();
        $empty = [
            'rooms' => [],
            'misplaced' => [],
            'totals' => [
                'lab_rooms' => $labRooms->count(),
                'lab_sessions' => 0,
                'lab_hours' => 0.0,
                'available_hours' => 0.0,
                'rate' => 0.0,
                'lab_courses' => 0,
                'misplaced' => 0,
                'outsiders' => 0,
            ],
        ];
        if (! $semester) {
            return response()->json($this->emptyReport('no_semester') + $empty);
        }
        if (! $plan) {
            return response()->json([
                'state' => 'not_published',
                'semester' => $this->semesterPayload($semester),
                'plan' => null,
                'frame' => $frame,
            ] + $empty);
        }

        $sessions = $this->sessions((string) $plan->id);
        $available = $frame['teaching_hours_per_week'];
        $labIds = $labRooms->pluck('id')->all();

        $rows = $labRooms->map(function (Room $room) use ($sessions, $available) {
            $own = $sessions->where('room_id', $room->id);
            $hours = round($own->sum(fn ($s) => $this->lengthHours($s)), 2);

            return [
                'id' => (string) $room->id,
                'name_ar' => (string) $room->name_ar,
                'name_en' => (string) $room->name_en,
                'name' => $this->pick($room->name_ar, $room->name_en),
                'capacity' => (int) $room->capacity,
                'status' => (string) $room->status,
                'sessions' => $own->count(),
                'hours' => $hours,
                'available_hours' => $available,
                'rate' => $available > 0 ? round($hours / $available, 4) : 0.0,
                // A lab holding ordinary teaching is worth saying out loud.
                'non_lab_sessions' => $own->filter(
                    fn ($s) => ! (bool) ($s->sectionInstructor?->section?->course?->has_lab_component)
                )->count(),
            ];
        })->values();

        // Lab courses timetabled into rooms that are not labs.
        $misplaced = $sessions
            ->filter(fn ($s) => (bool) ($s->sectionInstructor?->section?->course?->has_lab_component))
            ->filter(fn ($s) => ! in_array($s->room_id, $labIds, true))
            ->map(fn ($s) => $this->sessionPayload($s))
            ->values();

        $labHours = round($rows->sum('hours'), 2);
        $availableAll = round($available * $labRooms->count(), 2);

        return response()->json([
            'state' => 'published',
            'semester' => $this->semesterPayload($semester),
            'plan' => $this->planPayload($plan),
            'frame' => $frame,
            'rooms' => $rows->sortByDesc('rate')->values()->all(),
            'misplaced' => $misplaced->all(),
            'totals' => [
                'lab_rooms' => $labRooms->count(),
                'lab_sessions' => (int) $rows->sum('sessions'),
                'lab_hours' => $labHours,
                'available_hours' => $availableAll,
                'rate' => $availableAll > 0 ? round($labHours / $availableAll, 4) : 0.0,
                'lab_courses' => $sessions
                    ->filter(fn ($s) => (bool) ($s->sectionInstructor?->section?->course?->has_lab_component))
                    ->pluck('sectionInstructor.section.course_id')->filter()->unique()->count(),
                'misplaced' => $misplaced->count(),
                'outsiders' => (int) $rows->sum('non_lab_sessions'),
            ],
        ]);
    }

    /* ---- The shape of the week -------------------------------------------- */

    /**
     * Teaching by day and by hour of day, in hours as well as head count.
     *
     * The day used to come back as the raw `day_value` column and was sorted as
     * a number, which "sunday" is not; every reading sat in its stored order
     * with a raw word in the label.
     */
    public function studyHoursDistribution(Request $request): JsonResponse
    {
        $request->validate(['semester_id' => 'nullable|uuid|exists:semesters,id']);

        [$semester, $plan, $frame] = $this->context($request);
        $empty = ['days' => [], 'hours' => [], 'totals' => ['sessions' => 0, 'hours' => 0.0, 'busiest_day' => null]];
        if (! $semester) {
            return response()->json($this->emptyReport('no_semester') + $empty);
        }
        if (! $plan) {
            return response()->json([
                'state' => 'not_published',
                'semester' => $this->semesterPayload($semester),
                'plan' => null,
                'frame' => $frame,
            ] + $empty);
        }

        $sessions = $this->sessions((string) $plan->id);
        $days = $this->perDay($sessions, $frame['days']);
        $totalHours = round(array_sum(array_column($days, 'hours')), 2);

        // The hour-of-day profile: how much teaching is live in each hour.
        $hours = [];
        for ($m = $frame['day_start_minutes']; $m < $frame['day_end_minutes']; $m += 60) {
            $end = min($m + 60, $frame['day_end_minutes']);
            $live = $sessions->filter(
                fn ($s) => $this->overlaps($this->minutes($s->start_time), $this->minutes($s->end_time), $m, $end)
            );
            $hours[] = [
                'start' => $this->clock($m),
                'end' => $this->clock($end),
                'sessions' => $live->count(),
                'rooms' => $live->pluck('room_id')->unique()->count(),
            ];
        }

        return response()->json([
            'state' => 'published',
            'semester' => $this->semesterPayload($semester),
            'plan' => $this->planPayload($plan),
            'frame' => $frame,
            'days' => $days,
            'hours' => $hours,
            'totals' => [
                'sessions' => $sessions->count(),
                'hours' => $totalHours,
                'busiest_day' => $days ? collect($days)->sortByDesc('hours')->first()['day'] : null,
            ],
        ]);
    }

    /* ---- Peaks ------------------------------------------------------------ */

    /**
     * The busiest windows of the week, by what is actually running in them.
     *
     * Grouping by start time answered a different question: a lecture that ran
     * from 09:00 to 11:00 did not count towards 10:00, which is exactly when a
     * peak reading matters. Each window counts everything overlapping it.
     */
    public function peakPeriods(Request $request): JsonResponse
    {
        $request->validate(['semester_id' => 'nullable|uuid|exists:semesters,id']);

        [$semester, $plan, $frame] = $this->context($request);
        $empty = ['windows' => [], 'totals' => ['rooms' => Room::query()->count(), 'busiest' => null]];
        if (! $semester) {
            return response()->json($this->emptyReport('no_semester') + $empty);
        }
        if (! $plan) {
            return response()->json([
                'state' => 'not_published',
                'semester' => $this->semesterPayload($semester),
                'plan' => null,
                'frame' => $frame,
            ] + $empty);
        }

        $sessions = $this->sessions((string) $plan->id);
        $roomCount = Room::query()->count();
        $windows = $this->peakWindows($sessions, $frame, $roomCount, 10);

        return response()->json([
            'state' => 'published',
            'semester' => $this->semesterPayload($semester),
            'plan' => $this->planPayload($plan),
            'frame' => $frame,
            'windows' => $windows,
            'totals' => [
                'rooms' => $roomCount,
                'busiest' => $windows[0] ?? null,
            ],
        ]);
    }

    /* ---- Resources -------------------------------------------------------- */

    /**
     * What each resource reaches, and how much teaching depends on it.
     *
     * This endpoint used to return the resources table unchanged — no term, no
     * usage, ordered by the English name in an Arabic-first product. A resource
     * is reachable through the rooms that hold it, so its use is the teaching
     * that runs in those rooms.
     */
    public function resourceUtilization(Request $request): JsonResponse
    {
        $request->validate(['semester_id' => 'nullable|uuid|exists:semesters,id']);

        [$semester, $plan, $frame] = $this->context($request);
        $resources = Resource::query()->orderBy('name_ar')->get();
        $links = DB::table('room_resources')->get()->groupBy('resource_id');
        $roomsTotal = Room::query()->count();
        $roomsWithAny = DB::table('room_resources')->distinct()->count('room_id');

        $sessions = $plan ? $this->sessions((string) $plan->id) : collect();
        $hoursByRoom = $this->roomHours($sessions);

        $rows = $resources->map(function (Resource $row) use ($links, $hoursByRoom) {
            $roomIds = collect($links->get($row->id, collect()))->pluck('room_id')->all();
            $hours = round(collect($roomIds)->sum(fn ($id) => $hoursByRoom->get($id, 0)), 2);

            return [
                'id' => (string) $row->id,
                'name_ar' => (string) $row->name_ar,
                'name_en' => (string) $row->name_en,
                'name' => $this->pick($row->name_ar, $row->name_en),
                'type' => (string) $row->type,
                'status' => (string) $row->status,
                'quantity' => (int) $row->quantity,
                'location_ar' => $row->location_ar,
                'location_en' => $row->location_en,
                'location' => $this->pick($row->location_ar, $row->location_en),
                'rooms' => count($roomIds),
                'hours' => $hours,
            ];
        })->values();

        $totalHours = round($hoursByRoom->sum(), 2);
        $rows = $rows->map(function (array $row) use ($totalHours) {
            $row['share'] = $totalHours > 0 ? round($row['hours'] / $totalHours, 4) : 0.0;

            return $row;
        });

        return response()->json([
            'state' => $semester ? ($plan ? 'published' : 'not_published') : 'no_semester',
            'semester' => $semester ? $this->semesterPayload($semester) : null,
            'plan' => $plan ? $this->planPayload($plan) : null,
            'frame' => $frame,
            'resources' => $rows->sortByDesc('hours')->values()->all(),
            'totals' => [
                'resources' => $resources->count(),
                'quantity' => (int) $resources->sum('quantity'),
                'unavailable' => $resources->where('status', '!=', 'available')->count(),
                'rooms_total' => $roomsTotal,
                'rooms_equipped' => $roomsWithAny,
                'rooms_bare' => max(0, $roomsTotal - $roomsWithAny),
                'unused' => $rows->where('rooms', 0)->count(),
            ],
        ]);
    }

    /* ---- Compliance ------------------------------------------------------- */

    /**
     * Where the published week breaks its own rules.
     *
     * The old sweep compared every session with every other one and read
     * `$a->sectionInstructor->instructor_id` without checking that the row was
     * still there — a fatal on the first orphan. It then answered with pairs of
     * row ids, which tell a reader nothing. This groups by day and by subject,
     * reads only neighbours, and names what clashes.
     */
    public function complianceRestrictions(Request $request): JsonResponse
    {
        $request->validate(['semester_id' => 'nullable|uuid|exists:semesters,id']);

        [$semester, $plan, $frame] = $this->context($request);
        $empty = ['ok' => true, 'violations' => [], 'totals' => ['checked' => 0, 'violations' => 0, 'by_type' => []]];
        if (! $semester) {
            return response()->json($this->emptyReport('no_semester') + $empty);
        }
        if (! $plan) {
            return response()->json([
                'state' => 'not_published',
                'semester' => $this->semesterPayload($semester),
                'plan' => null,
                'frame' => $frame,
            ] + $empty);
        }

        $sessions = $this->sessions((string) $plan->id);
        $violations = $this->sweep($sessions, $frame);

        return response()->json([
            'state' => 'published',
            'semester' => $this->semesterPayload($semester),
            'plan' => $this->planPayload($plan),
            'frame' => $frame,
            'ok' => $violations === [],
            'violations' => $violations,
            'totals' => [
                'checked' => $sessions->count(),
                'violations' => count($violations),
                'by_type' => $this->countByType($violations),
            ],
        ]);
    }

    /* ---- Reading the week ------------------------------------------------- */

    /** @return array{0: ?Semester, 1: ?SemesterSchedulePlan, 2: array<string, mixed>} */
    private function context(Request $request): array
    {
        $semester = $this->resolveSemester($request->input('semester_id'));
        $plan = $semester ? $this->publishedPlan((string) $semester->id) : null;

        return [$semester, $plan, $this->frame()];
    }

    /**
     * The term asked for, else the running one, else the most recent.
     *
     * The page used to send whichever term the store happened to list first,
     * which is not the same thing as the term in progress.
     */
    private function resolveSemester(mixed $id): ?Semester
    {
        $wanted = is_string($id) ? trim($id) : '';
        if ($wanted !== '') {
            $row = Semester::query()->find($wanted);
            if ($row) {
                return $row;
            }
        }

        return Semester::query()
            ->orderByDesc('is_active')
            ->orderByDesc('start_date')
            ->first();
    }

    private function publishedPlan(string $semesterId): ?SemesterSchedulePlan
    {
        return SemesterSchedulePlan::query()
            ->where('semester_id', $semesterId)
            ->where('status', 'published')
            ->orderByDesc('created_at')
            ->first();
    }

    /** @return Collection<int, ScheduleSession> */
    private function sessions(string $planId): Collection
    {
        return ScheduleSession::query()
            ->where('schedule_plan_id', $planId)
            ->with([
                'room',
                'sectionInstructor',
                'sectionInstructor.section',
                'sectionInstructor.section.course',
                'sectionInstructor.instructor',
                'sectionInstructor.instructor.user',
            ])
            ->orderBy('day_value')
            ->orderBy('start_time')
            ->get();
    }

    /**
     * The teaching week the settings define: which days, how long, less breaks.
     */
    private function frame(): array
    {
        $settings = ScheduleSetting::query()
            ->orderBy('created_at')
            ->with(['studyDays', 'breakTimes'])
            ->first();

        $start = $settings ? $this->minutes($settings->day_start) : 8 * 60;
        $end = $settings ? $this->minutes($settings->day_end) : 16 * 60;
        if ($end <= $start) {
            $start = 8 * 60;
            $end = 16 * 60;
        }

        $days = $settings
            ? $settings->studyDays
                ->filter(fn ($row) => (bool) $row->enabled)
                ->map(fn ($row) => DayMapping::toLong((string) $row->day_value))
                ->unique()
                ->values()
                ->all()
            : [];
        if (! $days) {
            $days = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday'];
        }
        usort($days, fn ($a, $b) => (self::DAY_ORDER[$a] ?? 9) <=> (self::DAY_ORDER[$b] ?? 9));

        // Breaks can be written overlapping, so they are merged before counting.
        $breaks = [];
        foreach ($settings?->breakTimes ?? [] as $row) {
            if (! $row->enabled) {
                continue;
            }
            $bStart = max($start, $this->minutes($row->start_time));
            $bEnd = min($end, $this->minutes($row->end_time));
            if ($bEnd > $bStart) {
                $breaks[] = [$bStart, $bEnd];
            }
        }
        usort($breaks, fn ($a, $b) => $a[0] <=> $b[0]);
        $breakMinutes = 0;
        $cursor = null;
        foreach ($breaks as [$bStart, $bEnd]) {
            if ($cursor === null || $bStart > $cursor) {
                $breakMinutes += $bEnd - max($bStart, $cursor ?? $bStart);
                $cursor = $bEnd;

                continue;
            }
            if ($bEnd > $cursor) {
                $breakMinutes += $bEnd - $cursor;
                $cursor = $bEnd;
            }
        }

        $perDay = max(0, ($end - $start) - $breakMinutes);

        return [
            'days' => $days,
            'day_start' => $this->clock($start),
            'day_end' => $this->clock($end),
            'day_start_minutes' => $start,
            'day_end_minutes' => $end,
            'break_minutes' => $breakMinutes,
            'teaching_hours_per_day' => round($perDay / 60, 2),
            'teaching_hours_per_week' => round(($perDay * count($days)) / 60, 2),
        ];
    }

    /** Hours of teaching per room id. */
    private function roomHours(Collection $sessions): Collection
    {
        return $sessions
            ->groupBy('room_id')
            ->map(fn ($rows) => round($rows->sum(fn ($s) => $this->lengthHours($s)), 2));
    }

    /** @return array<int, array<string, mixed>> */
    private function perDay(Collection $sessions, array $days): array
    {
        $byDay = $sessions->groupBy(fn ($s) => DayMapping::toLong((string) $s->day_value));
        $names = collect($days)->merge($byDay->keys())->unique()->values();
        $total = max(0.01, $sessions->sum(fn ($s) => $this->lengthHours($s)));

        return $names
            ->sort(fn ($a, $b) => (self::DAY_ORDER[$a] ?? 9) <=> (self::DAY_ORDER[$b] ?? 9))
            ->map(function ($day) use ($byDay, $days, $total) {
                $rows = $byDay->get($day, collect());
                $hours = round($rows->sum(fn ($s) => $this->lengthHours($s)), 2);

                return [
                    'day' => $day,
                    'scheduled' => in_array($day, $days, true),
                    'sessions' => $rows->count(),
                    'hours' => $hours,
                    'rooms' => $rows->pluck('room_id')->unique()->count(),
                    'instructors' => $rows->pluck('sectionInstructor.instructor_id')->filter()->unique()->count(),
                    'share' => round($hours / $total, 4),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * The busiest windows of the week, counted by what is running in them.
     *
     * @return array<int, array<string, mixed>>
     */
    private function peakWindows(Collection $sessions, array $frame, int $roomCount, int $limit): array
    {
        $windows = [];
        $byDay = $sessions->groupBy(fn ($s) => DayMapping::toLong((string) $s->day_value));

        foreach ($byDay as $day => $onDay) {
            // The windows are cut where something starts or ends, so each one
            // holds a constant set of lectures and no reading is an average of
            // two different pictures.
            $edges = $onDay
                ->flatMap(fn ($s) => [$this->minutes($s->start_time), $this->minutes($s->end_time)])
                ->unique()
                ->sort()
                ->values()
                ->all();

            for ($i = 0; $i + 1 < count($edges); $i++) {
                [$start, $end] = [$edges[$i], $edges[$i + 1]];
                $live = $onDay->filter(
                    fn ($s) => $this->overlaps($this->minutes($s->start_time), $this->minutes($s->end_time), $start, $end)
                );
                if ($live->isEmpty()) {
                    continue;
                }
                $rooms = $live->pluck('room_id')->unique()->count();
                $windows[] = [
                    'day' => $day,
                    'start' => $this->clock($start),
                    'end' => $this->clock($end),
                    'minutes' => $end - $start,
                    'concurrent' => $live->count(),
                    'rooms_used' => $rooms,
                    'rooms_total' => $roomCount,
                    'instructors' => $live->pluck('sectionInstructor.instructor_id')->filter()->unique()->count(),
                    'seats' => (int) $live->sum(fn ($s) => (int) ($s->sectionInstructor?->section?->capacity ?? 0)),
                    'load_rate' => $roomCount > 0 ? round($rooms / $roomCount, 4) : 0.0,
                ];
            }
        }

        usort($windows, function ($a, $b) {
            if ($a['concurrent'] !== $b['concurrent']) {
                return $b['concurrent'] <=> $a['concurrent'];
            }
            if ($a['minutes'] !== $b['minutes']) {
                return $b['minutes'] <=> $a['minutes'];
            }
            if ($a['day'] !== $b['day']) {
                return (self::DAY_ORDER[$a['day']] ?? 9) <=> (self::DAY_ORDER[$b['day']] ?? 9);
            }

            return strcmp($a['start'], $b['start']);
        });

        return array_slice($windows, 0, $limit);
    }

    /**
     * Every way the published week contradicts itself, named rather than numbered.
     *
     * @return array<int, array<string, mixed>>
     */
    private function sweep(Collection $sessions, array $frame): array
    {
        $violations = [];

        foreach (['room' => 'room_overlap', 'instructor' => 'instructor_overlap'] as $kind => $type) {
            $groups = $sessions->groupBy(function ($s) use ($kind) {
                $key = $kind === 'room'
                    ? $s->room_id
                    : ($s->sectionInstructor?->instructor_id);

                return $key ? DayMapping::toLong((string) $s->day_value).'|'.$key : null;
            })->filter(fn ($rows, $key) => $key !== '' && $key !== null);

            foreach ($groups as $rows) {
                $ordered = $rows->sortBy(fn ($s) => $this->minutes($s->start_time))->values();
                for ($i = 0; $i < $ordered->count(); $i++) {
                    for ($j = $i + 1; $j < $ordered->count(); $j++) {
                        $a = $ordered[$i];
                        $b = $ordered[$j];
                        // Sorted by start, so once one starts after this one ends
                        // nothing later in the group can overlap it either.
                        if ($this->minutes($b->start_time) >= $this->minutes($a->end_time)) {
                            break;
                        }
                        $violations[] = [
                            'type' => $type,
                            'day' => DayMapping::toLong((string) $a->day_value),
                            'start' => $this->clockText($a->start_time),
                            'end' => $this->clockText($a->end_time),
                            'subject' => $kind === 'room'
                                ? [
                                    'kind' => 'room',
                                    'name_ar' => (string) ($a->room?->name_ar ?? ''),
                                    'name_en' => (string) ($a->room?->name_en ?? ''),
                                    'name' => $this->pick($a->room?->name_ar, $a->room?->name_en),
                                ]
                                : [
                                    'kind' => 'instructor',
                                    'name_ar' => (string) ($a->sectionInstructor?->instructor?->user?->full_name ?? ''),
                                    'name_en' => (string) ($a->sectionInstructor?->instructor?->user?->full_name ?? ''),
                                    'name' => (string) ($a->sectionInstructor?->instructor?->user?->full_name ?? ''),
                                ],
                            'sessions' => [$this->sessionPayload($a), $this->sessionPayload($b)],
                        ];
                    }
                }
            }
        }

        foreach ($sessions as $session) {
            $day = DayMapping::toLong((string) $session->day_value);
            $start = $this->minutes($session->start_time);
            $end = $this->minutes($session->end_time);

            if (! in_array($day, $frame['days'], true)
                || $start < $frame['day_start_minutes']
                || $end > $frame['day_end_minutes']) {
                $violations[] = [
                    'type' => 'off_frame',
                    'day' => $day,
                    'start' => $this->clockText($session->start_time),
                    'end' => $this->clockText($session->end_time),
                    'subject' => [
                        'kind' => 'frame',
                        'name_ar' => $frame['day_start'].'-'.$frame['day_end'],
                        'name_en' => $frame['day_start'].'-'.$frame['day_end'],
                        'name' => $frame['day_start'].'-'.$frame['day_end'],
                    ],
                    'sessions' => [$this->sessionPayload($session)],
                ];
            }

            $seats = (int) ($session->sectionInstructor?->section?->capacity ?? 0);
            $room = (int) ($session->room?->capacity ?? 0);
            if ($seats > 0 && $room > 0 && $seats > $room) {
                $violations[] = [
                    'type' => 'over_capacity',
                    'day' => $day,
                    'start' => $this->clockText($session->start_time),
                    'end' => $this->clockText($session->end_time),
                    'subject' => [
                        'kind' => 'capacity',
                        'name_ar' => $seats.'/'.$room,
                        'name_en' => $seats.'/'.$room,
                        'name' => $seats.'/'.$room,
                        'needed' => $seats,
                        'available' => $room,
                    ],
                    'sessions' => [$this->sessionPayload($session)],
                ];
            }

            // The generator recorded this and nothing ever showed it to anyone.
            if ((string) $session->conflict_state !== 'none' && (string) $session->conflict_state !== '') {
                $violations[] = [
                    'type' => 'flagged',
                    'day' => $day,
                    'start' => $this->clockText($session->start_time),
                    'end' => $this->clockText($session->end_time),
                    'subject' => [
                        'kind' => 'flag',
                        'name_ar' => (string) $session->conflict_state,
                        'name_en' => (string) $session->conflict_state,
                        'name' => (string) $session->conflict_state,
                    ],
                    'sessions' => [$this->sessionPayload($session)],
                ];
            }
        }

        usort($violations, function ($a, $b) {
            if ($a['type'] !== $b['type']) {
                return strcmp($a['type'], $b['type']);
            }
            if ($a['day'] !== $b['day']) {
                return (self::DAY_ORDER[$a['day']] ?? 9) <=> (self::DAY_ORDER[$b['day']] ?? 9);
            }

            return strcmp($a['start'], $b['start']);
        });

        return $violations;
    }

    /** How much of the term's marking is done. */
    private function grading(Collection $sessions): array
    {
        $ids = $sessions->pluck('id')->all();
        if (! $ids) {
            return ['students' => 0, 'seats' => 0, 'graded' => 0, 'remaining' => 0, 'progress' => 0.0, 'closed' => 0, 'open' => 0];
        }
        $seats = ScheduleSessionStudent::query()->whereIn('schedule_session_id', $ids)->count();
        $graded = ScheduleSessionStudent::query()
            ->whereIn('schedule_session_id', $ids)
            ->whereNotNull('grade_entered_at')
            ->count();
        $closed = $sessions->where('grades_entry_status', 'closed')->count();

        return [
            'students' => ScheduleSessionStudent::query()
                ->whereIn('schedule_session_id', $ids)
                ->distinct()
                ->count('student_id'),
            'seats' => $seats,
            'graded' => $graded,
            'remaining' => max(0, $seats - $graded),
            'progress' => $seats > 0 ? round($graded / $seats, 4) : 0.0,
            'closed' => $closed,
            'open' => max(0, $sessions->count() - $closed),
        ];
    }

    /** Teaching load against the hours each instructor is contracted for. */
    private function instructorLoad(Collection $sessions): array
    {
        $byInstructor = $sessions
            ->filter(fn ($s) => (bool) $s->sectionInstructor?->instructor_id)
            ->groupBy(fn ($s) => (string) $s->sectionInstructor->instructor_id);

        $over = 0;
        $under = 0;
        $rows = [];
        foreach ($byInstructor as $instructorId => $own) {
            $instructor = $own->first()->sectionInstructor?->instructor;
            $hours = round($own->sum(fn ($s) => $this->lengthHours($s)), 2);
            $min = (int) ($instructor?->min_work_hours_per_week ?? 0);
            $max = (int) ($instructor?->max_work_hours_per_week ?? 0);
            $state = 'ok';
            if ($max > 0 && $hours > $max) {
                $state = 'over';
                $over++;
            } elseif ($min > 0 && $hours < $min) {
                $state = 'under';
                $under++;
            }
            $rows[] = [
                'id' => (string) $instructorId,
                'name' => (string) ($instructor?->user?->full_name ?? ''),
                'hours' => $hours,
                'min' => $min,
                'max' => $max,
                'sessions' => $own->count(),
                'state' => $state,
            ];
        }

        usort($rows, fn ($a, $b) => $b['hours'] <=> $a['hours']);
        $teaching = count($rows);

        return [
            'total' => Instructor::query()->count(),
            'teaching' => $teaching,
            'idle' => max(0, Instructor::query()->count() - $teaching),
            'over' => $over,
            'under' => $under,
            'ok' => max(0, $teaching - $over - $under),
            'average_hours' => $teaching > 0 ? round(array_sum(array_column($rows, 'hours')) / $teaching, 2) : 0.0,
            'busiest' => array_slice($rows, 0, 5),
        ];
    }

    /** Lecture requests raised against this plan's sessions. */
    private function requests(string $planId): array
    {
        $counts = LectureRequest::query()
            ->whereIn('schedule_session_id', ScheduleSession::query()->where('schedule_plan_id', $planId)->select('id'))
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return [
            'pending' => (int) ($counts['pending'] ?? 0),
            'approved' => (int) ($counts['approved'] ?? 0),
            'rejected' => (int) ($counts['rejected'] ?? 0),
            'total' => (int) $counts->sum(),
        ];
    }

    /** What the catalogue holds for this term, plan or no plan. */
    private function catalogue(string $semesterId): array
    {
        return [
            'courses' => Course::query()->count(),
            'offerings' => CourseOffering::query()->where('semester_id', $semesterId)->where('is_active', true)->count(),
            'rooms' => Room::query()->count(),
            'labs' => Room::query()->where('type', 'lab')->count(),
            'resources' => Resource::query()->count(),
            'instructors' => Instructor::query()->count(),
            'students' => Student::query()->count(),
        ];
    }

    /**
     * The facts worth acting on, as machine keys the reader's language resolves.
     *
     * @return array<int, array{code: string, count: int}>
     */
    private function alerts(array $payload): array
    {
        $alerts = [];
        $add = function (string $code, int $count) use (&$alerts) {
            if ($count > 0) {
                $alerts[] = ['code' => $code, 'count' => $count];
            }
        };

        $add('conflicts', (int) $payload['compliance']['total']);
        $add('idle_rooms', (int) $payload['occupancy']['idle_rooms']);
        $add('overloaded', (int) $payload['instructors']['over']);
        $add('underloaded', (int) $payload['instructors']['under']);
        $add('idle_instructors', (int) $payload['instructors']['idle']);
        $add('pending_requests', (int) $payload['requests']['pending']);
        $add('ungraded', (int) ($payload['grading']['remaining'] ?? 0));

        return $alerts;
    }

    /* ---- Small shared pieces ---------------------------------------------- */

    private function requireAnyReportPermission(Request $request): void
    {
        $user = $request->user();
        foreach (self::REPORT_PERMISSIONS as $permission) {
            if ($user && $user->canPermission($permission)) {
                return;
            }
        }
        abort(403, 'Forbidden.');
    }

    private function sessionPayload(ScheduleSession $session): array
    {
        $section = $session->sectionInstructor?->section;
        $course = $section?->course;

        return [
            'id' => (string) $session->id,
            'code' => (string) ($course?->code ?? ''),
            'course_ar' => (string) ($course?->name_ar ?? ''),
            'course_en' => (string) ($course?->name_en ?? ''),
            'course' => $this->pick($course?->name_ar, $course?->name_en),
            'section' => (string) ($section?->section_name ?? ''),
            'room_ar' => (string) ($session->room?->name_ar ?? ''),
            'room_en' => (string) ($session->room?->name_en ?? ''),
            'room' => $this->pick($session->room?->name_ar, $session->room?->name_en),
            'instructor' => (string) ($session->sectionInstructor?->instructor?->user?->full_name ?? ''),
            'day' => DayMapping::toLong((string) $session->day_value),
            'start' => $this->clockText($session->start_time),
            'end' => $this->clockText($session->end_time),
        ];
    }

    private function semesterPayload(Semester $row): array
    {
        return [
            'id' => (string) $row->id,
            'name' => (string) $row->name,
            'code' => (string) $row->code,
            'academic_year' => (string) $row->academic_year,
            'start_date' => $row->start_date?->format('Y-m-d'),
            'end_date' => $row->end_date?->format('Y-m-d'),
            'is_active' => (bool) $row->is_active,
        ];
    }

    private function planPayload(SemesterSchedulePlan $plan): array
    {
        return [
            'id' => (string) $plan->id,
            'status' => (string) $plan->status,
            'algorithm' => $plan->selected_algorithm ? (string) $plan->selected_algorithm : null,
            'generated_at' => $plan->generated_at?->toIso8601String(),
        ];
    }

    /** @param array<int, array<string, mixed>> $violations */
    private function countByType(array $violations): array
    {
        $counts = [];
        foreach ($violations as $row) {
            $counts[$row['type']] = ($counts[$row['type']] ?? 0) + 1;
        }
        arsort($counts);

        return $counts;
    }

    private function emptyOverview(): array
    {
        return [
            'totals' => [
                'sessions' => 0, 'weekly_hours' => 0.0, 'rooms' => Room::query()->count(),
                'rooms_used' => 0, 'lab_rooms' => Room::query()->where('type', 'lab')->count(),
                'instructors' => Instructor::query()->count(), 'sections' => 0, 'seats' => 0, 'students' => 0,
            ],
            'occupancy' => [
                'booked_hours' => 0.0, 'available_hours' => 0.0, 'occupancy_rate' => 0.0,
                'used_rooms' => 0, 'total_rooms' => Room::query()->count(), 'idle_rooms' => Room::query()->count(),
            ],
            'labs' => ['lab_rooms' => 0, 'lab_hours' => 0.0, 'lab_available_hours' => 0.0, 'lab_rate' => 0.0],
            'week' => [],
            'busiest_day' => null,
            'quietest_day' => null,
            'peak' => null,
            'compliance' => ['ok' => true, 'total' => 0, 'by_type' => []],
            'grading' => ['students' => 0, 'seats' => 0, 'graded' => 0, 'remaining' => 0, 'progress' => 0.0, 'closed' => 0, 'open' => 0],
            'instructors' => [
                'total' => Instructor::query()->count(), 'teaching' => 0, 'idle' => Instructor::query()->count(),
                'over' => 0, 'under' => 0, 'ok' => 0, 'average_hours' => 0.0, 'busiest' => [],
            ],
            'requests' => ['pending' => 0, 'approved' => 0, 'rejected' => 0, 'total' => 0],
            'alerts' => [],
        ];
    }

    private function emptyReport(string $state): array
    {
        return [
            'state' => $state,
            'semester' => null,
            'plan' => null,
            'frame' => $this->frame(),
        ];
    }

    private function emptyRoomTotals(): array
    {
        return [
            'total_rooms' => 0, 'used_rooms' => 0, 'idle_rooms' => 0,
            'booked_hours' => 0.0, 'available_hours' => 0.0, 'occupancy_rate' => 0.0, 'over_capacity' => 0,
        ];
    }

    /** Arabic first; English only when there is no Arabic to show. */
    private function pick(?string $arabic, ?string $english): string
    {
        $ar = trim((string) $arabic);

        return $ar !== '' ? $ar : trim((string) $english);
    }

    private function lengthHours(ScheduleSession $session): float
    {
        $minutes = max(0, $this->minutes($session->end_time) - $this->minutes($session->start_time));

        return round($minutes / 60, 4);
    }

    private function overlaps(int $aStart, int $aEnd, int $bStart, int $bEnd): bool
    {
        return $aStart < $bEnd && $bStart < $aEnd;
    }

    private function minutes(mixed $time): int
    {
        $text = trim((string) $time);
        if ($text === '') {
            return 0;
        }
        // Times arrive as "HH:MM:SS", sometimes with a date in front of them.
        if (preg_match('/(\d{1,2}):(\d{2})/', $text, $match)) {
            return ((int) $match[1]) * 60 + (int) $match[2];
        }

        return 0;
    }

    private function clock(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60) % 24, $minutes % 60);
    }

    private function clockText(mixed $time): string
    {
        return $this->clock($this->minutes($time));
    }
}
