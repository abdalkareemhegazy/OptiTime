<?php

namespace App\Services;

use App\Models\ScheduleSetting;
use App\Models\ScheduleSettingBreakTime;
use App\Models\ScheduleSettingConstraint;
use App\Models\ScheduleSettingLoadRange;
use App\Models\ScheduleSettingStudyDay;
use App\Models\TimeSlot;
use App\Scheduling\ConstraintCatalogue;
use Illuminate\Support\Str;

final class ScheduleSettingAdminSerializer
{
    private static function formatTime(mixed $value): string
    {
        $s = (string) $value;

        return strlen($s) >= 5 ? substr($s, 0, 5) : $s;
    }

    /**
     * @return array<string, mixed>
     */
    public static function toAdminArray(ScheduleSetting $root): array
    {
        $root->load(['constraints', 'roomConstraints', 'studyDays', 'breakTimes', 'loadRanges']);

        // Every rule in the catalogue is reported, whether or not this settings
        // row has heard of it: a rule the screens cannot see is a rule nobody can
        // fix, and a missing one still has an effect through its default.
        $storedHard = [];
        $storedSoft = [];
        foreach ($root->constraints as $c) {
            $key = (string) $c->constraint_key;
            if ($c->category === 'hard') {
                $storedHard[$key] = (bool) $c->enabled;
            } elseif ($c->category === 'soft') {
                $storedSoft[ConstraintCatalogue::canonicalSoftKey($key)] = [
                    'enabled' => (bool) $c->enabled,
                    'weight' => $c->weight !== null ? (float) $c->weight : 1.0,
                ];
            }
        }

        $hard = [];
        foreach (ConstraintCatalogue::hardKeys() as $key) {
            $hard[] = [
                'key' => $key,
                'enabled' => $storedHard[$key] ?? ConstraintCatalogue::hardDefault($key),
                // Said out loud, so the screens can mark a rule that is running
                // on its default rather than on a stored choice.
                'stored' => array_key_exists($key, $storedHard),
            ];
        }

        $soft = [];
        foreach (ConstraintCatalogue::softKeys() as $key) {
            $row = $storedSoft[$key] ?? null;
            $soft[] = [
                'key' => $key,
                'enabled' => $row['enabled'] ?? false,
                'weight' => $row['weight'] ?? ConstraintCatalogue::softDefaultWeight($key),
                'stored' => $row !== null,
            ];
        }

        $room = [];
        foreach ($root->roomConstraints as $rc) {
            $room[] = [
                'key' => (string) $rc->constraint_key,
                'enabled' => (bool) $rc->enabled,
            ];
        }

        $studyDays = [];
        foreach ($root->studyDays as $sd) {
            $studyDays[] = [
                'value' => (string) $sd->day_value,
                'enabled' => (bool) $sd->enabled,
            ];
        }

        $breaks = [];
        foreach ($root->breakTimes as $bt) {
            $breaks[] = [
                'key' => (string) $bt->break_key,
                'start' => self::formatTime($bt->start_time),
                'end' => self::formatTime($bt->end_time),
                'enabled' => (bool) $bt->enabled,
            ];
        }

        $loads = [];
        foreach ($root->loadRanges as $lr) {
            $loads[] = [
                'key' => (string) $lr->load_key,
                'min' => (int) $lr->min_value,
                'max' => (int) $lr->max_value,
            ];
        }

        return [
            'id' => $root->id,
            'capacity_threshold' => (int) $root->capacity_threshold,
            'day_start' => self::formatTime($root->day_start),
            'day_end' => self::formatTime($root->day_end),
            'step_minutes' => (int) ($root->step_minutes ?: 30),
            'gap_minutes' => (int) $root->gap_minutes,
            'max_daily_lectures' => (int) $root->max_daily_lectures,
            'hard_constraints' => $hard,
            'soft_constraints' => $soft,
            'study_days' => $studyDays,
            'break_times' => $breaks,
            'room_constraints' => $room,
            'load_settings' => $loads,
        ] + (['quality_minimum' => $root->quality_minimum === null ? null : (int) $root->quality_minimum]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function syncFromAdminArray(ScheduleSetting $root, array $data): void
    {
        $root->update([
            'day_start' => $data['day_start'],
            'day_end' => $data['day_end'],
            'step_minutes' => $data['step_minutes'] ?? 30,
            'gap_minutes' => $data['gap_minutes'],
            'max_daily_lectures' => $data['max_daily_lectures'],
            'capacity_threshold' => $data['capacity_threshold'],
        ] + (array_key_exists('quality_minimum', $data)
            ? ['quality_minimum' => $data['quality_minimum'] === null ? null : (int) $data['quality_minimum']]
            : []));

        $sid = $root->id;

        // The hard, soft and room rules together.
        ScheduleSettingConstraint::query()->where('schedule_setting_id', $sid)->delete();
        ScheduleSettingStudyDay::query()->where('schedule_setting_id', $sid)->delete();
        ScheduleSettingBreakTime::query()->where('schedule_setting_id', $sid)->delete();
        ScheduleSettingLoadRange::query()->where('schedule_setting_id', $sid)->delete();

        foreach ($data['hard_constraints'] ?? [] as $row) {
            $key = (string) ($row['key'] ?? '');
            // A key outside the catalogue is a rule no solver reads; storing it
            // would only put a dead switch back on the screen.
            if ($key === '' || ! ConstraintCatalogue::isHardKey($key)) {
                continue;
            }
            ScheduleSettingConstraint::query()->create([
                'id' => (string) Str::uuid(),
                'schedule_setting_id' => $sid,
                'category' => 'hard',
                'constraint_key' => $key,
                'enabled' => (bool) ($row['enabled'] ?? true),
                'weight' => 1,
            ]);
        }

        foreach ($data['soft_constraints'] ?? [] as $row) {
            $uiKey = (string) ($row['key'] ?? '');
            if ($uiKey === '') {
                continue;
            }
            $dbKey = ConstraintCatalogue::canonicalSoftKey($uiKey);
            if (! ConstraintCatalogue::isSoftKey($dbKey)) {
                continue;
            }
            ScheduleSettingConstraint::query()->create([
                'id' => (string) Str::uuid(),
                'schedule_setting_id' => $sid,
                'category' => 'soft',
                'constraint_key' => $dbKey,
                'enabled' => (bool) ($row['enabled'] ?? true),
                'weight' => isset($row['weight']) ? (float) $row['weight'] : 1.0,
            ]);
        }

        foreach ($data['room_constraints'] ?? [] as $row) {
            $key = (string) ($row['key'] ?? '');
            if ($key === '') {
                continue;
            }
            ScheduleSettingConstraint::query()->create([
                'id' => (string) Str::uuid(),
                'schedule_setting_id' => $sid,
                'category' => 'room',
                'constraint_key' => $key,
                'enabled' => (bool) ($row['enabled'] ?? true),
                'weight' => null,
            ]);
        }

        foreach ($data['study_days'] ?? [] as $row) {
            $day = (string) ($row['value'] ?? '');
            if ($day === '') {
                continue;
            }
            ScheduleSettingStudyDay::query()->create([
                'id' => (string) Str::uuid(),
                'schedule_setting_id' => $sid,
                'day_value' => $day,
                'enabled' => (bool) ($row['enabled'] ?? true),
            ]);
        }

        foreach ($data['break_times'] ?? [] as $row) {
            $bk = (string) ($row['key'] ?? '');
            if ($bk === '') {
                continue;
            }
            ScheduleSettingBreakTime::query()->create([
                'id' => (string) Str::uuid(),
                'schedule_setting_id' => $sid,
                'break_key' => $bk,
                'start_time' => $row['start'],
                'end_time' => $row['end'],
                'enabled' => (bool) ($row['enabled'] ?? true),
            ]);
        }

        foreach ($data['load_settings'] ?? [] as $row) {
            $lk = (string) ($row['key'] ?? '');
            if ($lk === '') {
                continue;
            }
            ScheduleSettingLoadRange::query()->create([
                'id' => (string) Str::uuid(),
                'schedule_setting_id' => $sid,
                'load_key' => $lk,
                'min_value' => (int) ($row['min'] ?? 0),
                'max_value' => (int) ($row['max'] ?? 0),
            ]);
        }
    }

    /**
     * Minimal schedule fields for instructor availability UI (no admin-only data).
     *
     * @return array<string, mixed>
     */
    public static function toInstructorAvailabilityGridContext(ScheduleSetting $root): array
    {
        $root->load(['studyDays', 'breakTimes']);

        $studyDays = [];
        foreach ($root->studyDays as $sd) {
            $studyDays[] = [
                'value' => (string) $sd->day_value,
                'enabled' => (bool) $sd->enabled,
            ];
        }

        $breaks = [];
        foreach ($root->breakTimes as $bt) {
            $breaks[] = [
                'key' => (string) $bt->break_key,
                'start' => self::formatTime($bt->start_time),
                'end' => self::formatTime($bt->end_time),
                'enabled' => (bool) $bt->enabled,
            ];
        }

        // When each day is open. Empty for a day nobody has shaped, which
        // means the whole teaching day.
        $windows = [];
        foreach (TimeSlot::query()->where('is_active', true)->orderBy('sort')->orderBy('starts_at')->get() as $slot) {
            $windows[] = [
                'day' => (string) $slot->day_value,
                'start' => $slot->startHhmm(),
                'end' => $slot->endHhmm(),
                'kind' => (string) $slot->kind,
            ];
        }

        return [
            'day_start' => self::formatTime($root->day_start),
            'day_end' => self::formatTime($root->day_end),
            'day_windows' => $windows,
            'step_minutes' => (int) ($root->step_minutes ?: 30),
            'gap_minutes' => (int) $root->gap_minutes,
            'max_daily_lectures' => (int) $root->max_daily_lectures,
            'study_days' => $studyDays,
            'break_times' => $breaks,
        ];
    }

    /**
     * Read-only weekly board + settings row id for generation (no admin constraint payloads).
     * Safe for instructor/student/coordinator schedule UIs without schedule_settings.view.
     *
     * @return array<string, mixed>
     */
    public static function toWeeklyBoardContext(): array
    {
        $row = ScheduleSetting::query()->orderBy('created_at')->first();
        if ($row === null) {
            return [
                'settings_id' => null,
                'day_start' => '08:00',
                'day_end' => '16:00',
                'step_minutes' => 30,
                'gap_minutes' => 0,
                'max_daily_lectures' => 0,
                'study_days' => [],
                'break_times' => [],
            ];
        }

        return array_merge(
            ['settings_id' => $row->id],
            self::toInstructorAvailabilityGridContext($row)
        );
    }
}
