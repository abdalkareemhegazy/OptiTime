<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\ScheduleSetting;
use App\Models\TimeSlot;
use App\Scheduling\DayMapping;
use App\Scheduling\TimeUtil;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The shape of each teaching day (API reference §4:
 * `GET/PUT /admin/time-slots`).
 *
 * The plan calls this the period grid. A row here is not a period of fixed
 * length — lectures are as long as they need to be — but an open stretch of a
 * day: Thursday ending at noon, an evening session, an afternoon that belongs
 * to the labs. A day with no stretches is open throughout.
 */
class AdminTimeSlotController extends Controller
{
    /** Past a handful a day the screen stops being readable. */
    private const MAX_PER_DAY = 6;

    public function index(): JsonResponse
    {
        return response()->json($this->payload());
    }

    public function update(Request $request): JsonResponse
    {
        $given = $request->input('slots');
        if (! is_array($given)) {
            throw ValidationException::withMessages([
                'slots' => __('validation.array', ['attribute' => 'slots']),
            ]);
        }

        $settings = ScheduleSetting::query()->orderBy('created_at')->first();
        $dayStart = TimeUtil::toMinutes(substr((string) ($settings?->day_start ?? '08:00'), 0, 5));
        $dayEnd = TimeUtil::toMinutes(substr((string) ($settings?->day_end ?? '16:00'), 0, 5));

        $clean = [];
        $errors = [];
        $perDay = [];

        foreach (array_values($given) as $index => $row) {
            $row = is_array($row) ? $row : [];
            $day = DayMapping::toShort((string) ($row['day_value'] ?? ''));
            $kind = (string) ($row['kind'] ?? 'standard');
            $start = $this->minutes($row['starts_at'] ?? '');
            $end = $this->minutes($row['ends_at'] ?? '');

            if (! in_array($day, ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'], true)) {
                $errors["slots.{$index}.day_value"] = __('validation.in', ['attribute' => 'day_value']);

                continue;
            }
            if (! in_array($kind, TimeSlot::KINDS, true)) {
                $errors["slots.{$index}.kind"] = __('validation.in', ['attribute' => 'kind']);

                continue;
            }
            if ($start === null || $end === null || $end <= $start) {
                $errors["slots.{$index}.ends_at"] = __('validation.after', [
                    'attribute' => 'ends_at',
                    'date' => 'starts_at',
                ]);

                continue;
            }
            // A stretch outside the teaching day would be a promise the grid
            // cannot keep: the day's own hours still bound everything.
            if ($start < $dayStart || $end > $dayEnd) {
                $errors["slots.{$index}.starts_at"] = __('validation.between.numeric', [
                    'attribute' => 'starts_at',
                    'min' => TimeUtil::toHhmm($dayStart),
                    'max' => TimeUtil::toHhmm($dayEnd),
                ]);

                continue;
            }

            $perDay[$day] = ($perDay[$day] ?? 0) + 1;
            if ($perDay[$day] > self::MAX_PER_DAY) {
                $errors["slots.{$index}.day_value"] = __('validation.max.array', [
                    'attribute' => 'day_value',
                    'max' => self::MAX_PER_DAY,
                ]);

                continue;
            }

            // Two open stretches that overlap are one stretch written twice,
            // and reading them back would puzzle anybody.
            foreach ($clean as $other) {
                if ($other['day_value'] !== $day) {
                    continue;
                }
                if ($start < $this->minutes($other['ends_at']) && $this->minutes($other['starts_at']) < $end) {
                    $errors["slots.{$index}.starts_at"] = __('validation.unique', ['attribute' => 'starts_at']);

                    continue 2;
                }
            }

            $clean[] = [
                'id' => isset($row['id']) && is_string($row['id']) && $row['id'] !== '' ? $row['id'] : null,
                'day_value' => $day,
                'starts_at' => TimeUtil::toHhmm($start),
                'ends_at' => TimeUtil::toHhmm($end),
                'kind' => $kind,
                'is_active' => (bool) ($row['is_active'] ?? true),
                'sort' => (int) ($row['sort'] ?? $index),
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($clean, $request): void {
            $kept = [];
            foreach ($clean as $row) {
                $id = $row['id'];
                unset($row['id']);
                $model = $id !== null ? TimeSlot::query()->find($id) : null;
                if ($model !== null) {
                    $model->fill($row)->save();
                } else {
                    $model = TimeSlot::query()->create($row);
                }
                $kept[] = (string) $model->id;
            }

            TimeSlot::query()->whereNotIn('id', $kept === [] ? ['-'] : $kept)->delete();

            AuditLogger::log(
                $request->user(),
                'time_slots.update',
                TimeSlot::class,
                null,
                ['count' => count($kept)],
                $request,
            );
        });

        return response()->json($this->payload());
    }

    /** @return array<string, mixed> */
    private function payload(): array
    {
        $settings = ScheduleSetting::query()->orderBy('created_at')->with('studyDays')->first();

        $slots = TimeSlot::query()
            ->orderBy('day_value')
            ->orderBy('sort')
            ->orderBy('starts_at')
            ->get()
            ->map(fn (TimeSlot $slot) => [
                'id' => (string) $slot->id,
                'day_value' => (string) $slot->day_value,
                'starts_at' => $slot->startHhmm(),
                'ends_at' => $slot->endHhmm(),
                'kind' => (string) $slot->kind,
                'is_active' => (bool) $slot->is_active,
                'sort' => (int) $slot->sort,
            ])
            ->values()
            ->all();

        $studyDays = [];
        foreach ($settings?->studyDays ?? [] as $row) {
            if ($row->enabled) {
                $studyDays[] = (string) $row->day_value;
            }
        }

        return [
            'slots' => $slots,
            'kinds' => TimeSlot::KINDS,
            'study_days' => $studyDays,
            // The bounds every stretch sits inside, so the screen can say so
            // before the server has to.
            'day_start' => substr((string) ($settings?->day_start ?? '08:00'), 0, 5),
            'day_end' => substr((string) ($settings?->day_end ?? '16:00'), 0, 5),
            'max_per_day' => self::MAX_PER_DAY,
        ];
    }

    private function minutes(mixed $value): ?int
    {
        $text = trim((string) $value);

        return preg_match('/^\d{1,2}:\d{2}$/', $text) ? TimeUtil::toMinutes($text) : null;
    }
}
