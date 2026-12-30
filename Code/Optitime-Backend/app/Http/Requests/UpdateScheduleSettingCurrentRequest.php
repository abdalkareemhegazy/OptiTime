<?php

namespace App\Http\Requests;

use App\Scheduling\ConstraintCatalogue;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateScheduleSettingCurrentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'capacity_threshold' => 'required|integer|min:0|max:100',
            // The lowest quality score a version may be submitted with (Phase 6, step 8); none when empty.
            'quality_minimum' => 'sometimes|nullable|integer|min:0|max:100',
            'day_start' => 'required|date_format:H:i',
            'day_end' => 'required|date_format:H:i',
            // The grain of the day: the times a lecture may start at. How long
            // it then runs is the section's business, not a setting.
            'step_minutes' => 'required|integer|in:15,30,60',
            'gap_minutes' => 'required|integer|min:0|max:120',
            'max_daily_lectures' => 'required|integer|min:1|max:12',
            'hard_constraints' => 'present|array',
            'hard_constraints.*.key' => 'required|string|max:100',
            'hard_constraints.*.enabled' => 'required|boolean',
            'soft_constraints' => 'present|array',
            'soft_constraints.*.key' => 'required|string|max:100',
            'soft_constraints.*.enabled' => 'required|boolean',
            'soft_constraints.*.weight' => 'nullable|numeric|min:0|max:999',
            'study_days' => 'present|array',
            'study_days.*.value' => 'required|string|max:10',
            'study_days.*.enabled' => 'required|boolean',
            'break_times' => 'present|array',
            'break_times.*.key' => 'required|string|max:100',
            'break_times.*.start' => 'required|date_format:H:i',
            'break_times.*.end' => 'required|date_format:H:i',
            'break_times.*.enabled' => 'required|boolean',
            // Neither of these reaches the solver: room flags cannot name a room,
            // and load ranges are read from each instructor's own limits. They are
            // still accepted so an older client's save is not rejected.
            'room_constraints' => 'sometimes|array',
            'room_constraints.*.key' => 'required|string|max:100',
            'room_constraints.*.enabled' => 'required|boolean',
            'load_settings' => 'sometimes|array',
            'load_settings.*.key' => 'required|string|max:100',
            'load_settings.*.min' => 'required|integer|min:0',
            'load_settings.*.max' => 'required|integer|min:0',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            $data = $v->getData();
            $start = $data['day_start'] ?? '';
            $end = $data['day_end'] ?? '';
            if (is_string($start) && is_string($end) && $start !== '' && $end !== '' && $start >= $end) {
                $v->errors()->add('day_end', 'The day end must be after day start.');
            }

            $minutes = static function (mixed $value): ?int {
                if (! is_string($value) || ! preg_match('/^(\d{2}):(\d{2})$/', $value, $m)) {
                    return null;
                }

                return ((int) $m[1] * 60) + (int) $m[2];
            };
            $dayFrom = $minutes($start);
            $dayTo = $minutes($end);

            // A day with no room for a single start time holds nothing at all.
            $step = $data['step_minutes'] ?? null;
            if ($dayFrom !== null && $dayTo !== null && is_numeric($step) && $dayTo - $dayFrom < (int) $step) {
                $v->errors()->add('day_end', 'The teaching day is shorter than one step of the grid.');
            }

            $breaks = $data['break_times'] ?? [];
            $spans = [];
            if (is_array($breaks)) {
                foreach ($breaks as $i => $bt) {
                    if (! is_array($bt)) {
                        continue;
                    }
                    $s = $bt['start'] ?? '';
                    $e = $bt['end'] ?? '';
                    if (is_string($s) && is_string($e) && $s !== '' && $e !== '' && $s >= $e) {
                        $v->errors()->add("break_times.$i.end", 'Break end must be after start.');

                        continue;
                    }
                    if (empty($bt['enabled'])) {
                        continue;
                    }
                    $from = $minutes($s);
                    $to = $minutes($e);
                    if ($from === null || $to === null) {
                        continue;
                    }
                    // A break outside teaching hours blocks nothing, and one that
                    // overlaps another is two names for the same closed slot.
                    if ($dayFrom !== null && $dayTo !== null && ($from < $dayFrom || $to > $dayTo)) {
                        $v->errors()->add("break_times.$i.start", 'The break falls outside the teaching day.');

                        continue;
                    }
                    foreach ($spans as [$otherFrom, $otherTo]) {
                        if ($from < $otherTo && $to > $otherFrom) {
                            $v->errors()->add("break_times.$i.start", 'Two breaks cover the same time.');

                            continue 2;
                        }
                    }
                    $spans[] = [$from, $to];
                }
            }

            // Without a study day the generator has nowhere to place anything.
            $days = $data['study_days'] ?? [];
            if (is_array($days) && $days !== []) {
                $on = array_filter($days, static fn ($row) => is_array($row) && ! empty($row['enabled']));
                if ($on === []) {
                    $v->errors()->add('study_days', 'At least one study day has to be switched on.');
                }
            }

            foreach (['hard_constraints' => true, 'soft_constraints' => false] as $field => $isHard) {
                foreach ((array) ($data[$field] ?? []) as $i => $row) {
                    $key = is_array($row) ? (string) ($row['key'] ?? '') : '';
                    if ($key === '') {
                        continue;
                    }
                    $known = $isHard
                        ? ConstraintCatalogue::isHardKey($key)
                        : ConstraintCatalogue::isSoftKey($key);
                    if (! $known) {
                        $v->errors()->add("$field.$i.key", 'This is not a rule the generator knows.');
                    }
                }
            }

            $loads = $data['load_settings'] ?? [];
            if (is_array($loads)) {
                foreach ($loads as $i => $lr) {
                    if (! is_array($lr)) {
                        continue;
                    }
                    $min = $lr['min'] ?? null;
                    $max = $lr['max'] ?? null;
                    if (is_numeric($min) && is_numeric($max) && (int) $min > (int) $max) {
                        $v->errors()->add("load_settings.$i.max", 'Load max must be >= min.');
                    }
                }
            }
        });
    }
}
