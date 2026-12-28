<?php

namespace App\Support\Teaching;

use App\Models\InstructorAvailabilityCell;
use App\Models\ScheduleSetting;
use App\Scheduling\DayMapping;

/**
 * The teaching week a teacher marks their availability on, as the scheduling
 * rules make it, and the checks a week is held to before it is saved.
 *
 * A cell is a day, a start and an end, and what the teacher says of it:
 * preferred, or closed (with a reason when they give one). A step of the
 * week with no cell is open. A cell has to fall on a day that is taught,
 * inside the teaching day and outside its breaks, and two cells of one day
 * may not overlap.
 */
final class AvailabilityWeek
{
    public const DAYS = ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'];

    /** More than a whole week of half-hour steps: anything beyond is not a week. */
    public const MAX_CELLS = 400;

    public const MAX_REASON = 150;

    /**
     * The week as the scheduling rules shape it.
     *
     * @return array{day_start: int|null, day_end: int|null, step: int, gap: int, study_days: list<string>, breaks: list<array{0: int, 1: int}>}
     */
    public static function rules(): array
    {
        $settings = ScheduleSetting::query()->orderBy('created_at')->with(['studyDays', 'breakTimes'])->first();
        if ($settings === null) {
            return ['day_start' => null, 'day_end' => null, 'step' => 60, 'gap' => 0, 'study_days' => [], 'breaks' => []];
        }

        $start = self::minutes((string) $settings->day_start);
        $end = self::minutes((string) $settings->day_end);

        return [
            'day_start' => $start,
            'day_end' => $end,
            'step' => max(5, (int) ($settings->step_minutes ?: 30)),
            'gap' => max(0, (int) $settings->gap_minutes),
            'study_days' => $settings->studyDays
                ->filter(fn ($row) => (bool) $row->enabled)
                ->map(fn ($row) => DayMapping::toShort((string) $row->day_value))
                ->filter(fn (string $day) => in_array($day, self::DAYS, true))
                ->values()
                ->all(),
            'breaks' => $settings->breakTimes
                ->filter(fn ($row) => (bool) $row->enabled)
                ->map(fn ($row) => [self::minutes((string) $row->start_time), self::minutes((string) $row->end_time)])
                ->filter(fn (array $span) => $span[0] !== null && $span[1] !== null && $span[1] > $span[0])
                ->values()
                ->all(),
        ];
    }

    /**
     * The steps of one teaching day a cell can cover, breaks left out, as the
     * grid on the screen draws them.
     *
     * @param  array<string, mixed>  $rules
     * @return list<array{0: int, 1: int}>
     */
    public static function slots(array $rules): array
    {
        $slots = [];
        if ($rules['day_start'] === null || $rules['day_end'] === null) {
            return $slots;
        }
        for ($start = $rules['day_start']; $start + $rules['step'] <= $rules['day_end']; $start += $rules['step'] + $rules['gap']) {
            $end = $start + $rules['step'];
            $onBreak = false;
            foreach ($rules['breaks'] as [$from, $to]) {
                if ($start < $to && $end > $from) {
                    $onBreak = true;
                    break;
                }
            }
            if (! $onBreak) {
                $slots[] = [$start, $end];
            }
        }

        return $slots;
    }

    /** Minutes of the week a lecture can be placed in, on the days that are taught. */
    public static function weekMinutes(array $rules): int
    {
        $day = array_sum(array_map(fn (array $slot) => $slot[1] - $slot[0], self::slots($rules)));

        return $day * count($rules['study_days']);
    }

    /**
     * The cells as they will be stored, and what is wrong with each, by its
     * place in what was sent (`cells.N.field` => [code]).
     *
     * @param  list<array<string, mixed>>  $cells  shaped by the request's rules
     * @param  array<string, mixed>|null  $rules
     * @return array{cells: list<array<string, mixed>>, errors: array<string, list<string>>}
     */
    public static function check(array $cells, ?array $rules = null): array
    {
        $rules ??= self::rules();
        $errors = [];
        $clean = [];
        $byDay = [];

        foreach (array_values($cells) as $index => $cell) {
            $at = "cells.{$index}";
            $day = DayMapping::toShort(strtolower(trim((string) ($cell['day'] ?? ''))));
            if (! in_array($day, self::DAYS, true)) {
                $errors["{$at}.day"] = ['day_unknown'];

                continue;
            }
            $status = (string) ($cell['status'] ?? '');
            if (! in_array($status, InstructorAvailabilityCell::STATUSES, true)) {
                $errors["{$at}.status"] = ['status_unknown'];

                continue;
            }
            $start = self::minutes((string) ($cell['start'] ?? ''));
            $end = self::minutes((string) ($cell['end'] ?? ''));
            if ($start === null || $end === null || $end <= $start) {
                $errors["{$at}.end"] = ['time_backwards'];

                continue;
            }
            if ($rules['study_days'] !== [] && ! in_array($day, $rules['study_days'], true)) {
                $errors["{$at}.day"] = ['not_study_day'];

                continue;
            }
            if ($rules['day_start'] !== null && $rules['day_end'] !== null
                && ($start < $rules['day_start'] || $end > $rules['day_end'])) {
                $errors["{$at}.start"] = ['outside_day'];

                continue;
            }
            foreach ($rules['breaks'] as [$from, $to]) {
                if ($start < $to && $end > $from) {
                    $errors["{$at}.start"] = ['on_break'];

                    continue 2;
                }
            }
            foreach ($byDay[$day] ?? [] as [$otherStart, $otherEnd]) {
                if ($start < $otherEnd && $end > $otherStart) {
                    $errors["{$at}.start"] = ['overlaps'];

                    continue 2;
                }
            }
            $code = $cell['reason_code'] ?? null;
            $code = is_string($code) && trim($code) !== '' ? trim($code) : null;
            if ($code !== null && ! in_array($code, InstructorAvailabilityCell::REASONS, true)) {
                $errors["{$at}.reason_code"] = ['reason_unknown'];

                continue;
            }
            $reason = trim((string) ($cell['reason'] ?? ''));

            $byDay[$day][] = [$start, $end];
            // A reason belongs to a closed time; a preferred one says nothing of why.
            $closed = $status === 'unavailable';
            $clean[] = [
                'day_value' => $day,
                'start_time' => self::clock($start),
                'end_time' => self::clock($end),
                'status' => $status,
                'reason_code' => $closed ? $code : null,
                'reason' => $closed && $reason !== '' ? mb_substr($reason, 0, self::MAX_REASON) : null,
            ];
        }

        return ['cells' => $clean, 'errors' => $errors];
    }

    public static function minutes(string $time): ?int
    {
        if (! preg_match('/^(\d{1,2}):(\d{2})/', trim($time), $m)) {
            return null;
        }
        $hours = (int) $m[1];
        $minutes = (int) $m[2];
        if ($hours > 24 || $minutes > 59) {
            return null;
        }

        return $hours * 60 + $minutes;
    }

    public static function clock(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }
}
