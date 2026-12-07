<?php

namespace App\Http\Controllers\Api\Instructor;

use App\Http\Controllers\Controller;
use App\Models\InstructorAvailabilityCell;
use App\Models\InstructorAvailabilityProfile;
use App\Models\ScheduleSetting;
use App\Scheduling\DayMapping;
use App\Services\AuditLogger;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * When an instructor is free to teach.
 *
 * Every cell used to be taken as given: the day was a free string handed to
 * DayMapping, which returns anything it does not recognise unchanged, so
 * "garbage" was stored as a day; an end before its start was accepted; two
 * cells could cover the same hour; and a cell repeating one already saved hit
 * the unique index and came back as a server error rather than a refusal the
 * screen could explain.
 */
class InstructorAvailabilityController extends Controller
{
    /** The only two things a cell can say. */
    private const STATUSES = ['preferred', 'unavailable'];

    private const DAYS = ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'];

    private function instructorId(Request $request): string
    {
        $ins = $request->user()->instructor;
        abort_if(! $ins, 403, 'User is not an instructor.');

        return (string) $ins->id;
    }

    private function profileForInstructor(string $instructorId): InstructorAvailabilityProfile
    {
        return InstructorAvailabilityProfile::query()->firstOrCreate(
            ['instructor_id' => $instructorId],
            ['notes' => null]
        );
    }

    public function index(Request $request): JsonResponse
    {
        $profile = $this->profileForInstructor($this->instructorId($request));

        return response()->json(
            $profile->cells()->orderBy('day_value')->orderBy('start_time')->get()
        );
    }

    public function store(Request $request): JsonResponse
    {
        $profile = $this->profileForInstructor($this->instructorId($request));
        $data = $request->validate([
            'day_of_week' => 'required|string|max:16',
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i',
            'status' => 'sometimes|string|max:20',
        ]);

        $cell = $this->checked($profile, $data);
        $row = $profile->cells()->create($cell);
        AuditLogger::log($request->user(), 'instructor_availability.create', InstructorAvailabilityCell::class, $row->id, $data, $request);

        return response()->json($row, 201);
    }

    public function update(Request $request, string $availability): JsonResponse
    {
        $profile = $this->profileForInstructor($this->instructorId($request));
        $row = InstructorAvailabilityCell::query()
            ->where('availability_profile_id', $profile->id)
            ->findOrFail($availability);

        $data = $request->validate([
            'day_of_week' => 'sometimes|string|max:16',
            'start_time' => 'sometimes|date_format:H:i',
            'end_time' => 'sometimes|date_format:H:i',
            'status' => 'sometimes|string|max:20',
        ]);

        // A change is checked against what the cell would become, not against
        // what was sent, so moving one field cannot leave the cell nonsense.
        $cell = $this->checked($profile, [
            'day_of_week' => $data['day_of_week'] ?? $row->day_value,
            'start_time' => $data['start_time'] ?? substr((string) $row->start_time, 0, 5),
            'end_time' => $data['end_time'] ?? substr((string) $row->end_time, 0, 5),
            'status' => $data['status'] ?? $row->status,
        ], $row->id);

        $row->update($cell);
        AuditLogger::log($request->user(), 'instructor_availability.update', InstructorAvailabilityCell::class, $availability, $data, $request);

        return response()->json($row->fresh());
    }

    public function destroy(Request $request, string $availability): JsonResponse
    {
        $profile = $this->profileForInstructor($this->instructorId($request));
        $row = InstructorAvailabilityCell::query()
            ->where('availability_profile_id', $profile->id)
            ->findOrFail($availability);
        $row->delete();
        AuditLogger::log($request->user(), 'instructor_availability.delete', InstructorAvailabilityCell::class, $availability, null, $request);

        return response()->json(['deleted' => true]);
    }

    /**
     * The cell as it will be stored, or a refusal saying which rule stopped it.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    private function checked(InstructorAvailabilityProfile $profile, array $data, ?string $ignoreId = null): array
    {
        $day = DayMapping::toShort((string) $data['day_of_week']);
        if (! in_array($day, self::DAYS, true)) {
            $this->refuse('day_unknown', 'That is not a day of the week.', ['day' => $data['day_of_week']]);
        }

        $status = (string) ($data['status'] ?? 'preferred');
        if (! in_array($status, self::STATUSES, true)) {
            $this->refuse('status_unknown', 'A slot is either preferred or unavailable.', ['status' => $status]);
        }

        $start = substr((string) $data['start_time'], 0, 5);
        $end = substr((string) $data['end_time'], 0, 5);
        if ($this->minutes($end) <= $this->minutes($start)) {
            $this->refuse('time_backwards', 'The slot ends before it starts.');
        }

        $this->checkAgainstTeachingWeek($day, $start, $end);
        $this->checkAgainstOwnCells($profile, $day, $start, $end, $ignoreId);

        return [
            'day_value' => $day,
            'start_time' => $start,
            'end_time' => $end,
            'status' => $status,
        ];
    }

    /**
     * A slot outside the teaching day, or on a day nobody teaches, can never be
     * used by the generator, so saying so is better than storing it.
     */
    private function checkAgainstTeachingWeek(string $day, string $start, string $end): void
    {
        $settings = ScheduleSetting::query()->orderBy('created_at')->with('studyDays')->first();
        if ($settings === null) {
            return;
        }

        $dayStart = substr((string) $settings->day_start, 0, 5);
        $dayEnd = substr((string) $settings->day_end, 0, 5);
        if ($dayStart !== '' && $dayEnd !== '') {
            if ($this->minutes($start) < $this->minutes($dayStart) || $this->minutes($end) > $this->minutes($dayEnd)) {
                $this->refuse('outside_day', 'That is outside the teaching day.', [
                    'day_start' => $dayStart,
                    'day_end' => $dayEnd,
                ]);
            }
        }

        $studyDays = $settings->studyDays;
        if ($studyDays->isEmpty()) {
            return;
        }
        $enabled = $studyDays->filter(fn ($row) => (bool) $row->enabled)
            ->map(fn ($row) => (string) $row->day_value)
            ->all();
        if ($enabled !== [] && ! in_array($day, $enabled, true)) {
            $this->refuse('not_study_day', 'Nobody teaches on that day.', ['day' => $day]);
        }
    }

    /** Two cells cannot cover the same hour, and none can repeat another. */
    private function checkAgainstOwnCells(
        InstructorAvailabilityProfile $profile,
        string $day,
        string $start,
        string $end,
        ?string $ignoreId,
    ): void {
        $existing = $profile->cells()
            ->where('day_value', $day)
            ->when($ignoreId !== null, fn ($q) => $q->whereKeyNot($ignoreId))
            ->get();

        foreach ($existing as $cell) {
            $otherStart = substr((string) $cell->start_time, 0, 5);
            $otherEnd = substr((string) $cell->end_time, 0, 5);

            if ($otherStart === $start && $otherEnd === $end) {
                // The table has a unique index on this, which used to surface
                // as a server error instead of something the screen could say.
                $this->refuse('duplicate', 'That slot is already saved.', ['id' => (string) $cell->id]);
            }
            if ($this->minutes($start) < $this->minutes($otherEnd) && $this->minutes($end) > $this->minutes($otherStart)) {
                $this->refuse('overlaps', 'That overlaps a slot you already saved.', [
                    'start' => $otherStart,
                    'end' => $otherEnd,
                ]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $detail
     */
    private function refuse(string $code, string $message, array $detail = []): never
    {
        throw new HttpResponseException(response()->json([
            'message' => $message,
            'code' => $code,
        ] + $detail, 422));
    }

    private function minutes(string $time): int
    {
        [$hours, $minutes] = array_pad(explode(':', $time), 2, '0');

        return ((int) $hours) * 60 + (int) $minutes;
    }
}
