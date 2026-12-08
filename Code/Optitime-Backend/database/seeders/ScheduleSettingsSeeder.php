<?php

namespace Database\Seeders;

use App\Models\ScheduleSetting;
use App\Models\ScheduleSettingBreakTime;
use App\Models\ScheduleSettingConstraint;
use App\Models\ScheduleSettingStudyDay;
use App\Scheduling\ConstraintCatalogue;
use Illuminate\Database\Seeder;

/**
 * The teaching week and the rules a timetable is generated under.
 *
 * `schedule_settings` is a singleton the whole application reads: the scheduling
 * rules screen fetches it with `firstOrFail`, the weekly boards take their day
 * window from it, and the generator reads its constraints. Nothing creates it on
 * demand, so a database without one has a scheduling rules page that answers 404
 * and renders blank — which is exactly what a clean install produced once the
 * demo data stopped being seeded by default.
 *
 * It is configuration, not sample data, so it belongs in `DatabaseSeeder` beside
 * the roles. The defaults are deliberately plain — a 08:00-16:00 day, Sunday to
 * Thursday, an hour of lunch — for an administrator to change on the screen
 * rather than a pretence at knowing the institution's timetable.
 */
class ScheduleSettingsSeeder extends Seeder
{
    public function run(): void
    {
        if (ScheduleSetting::query()->exists()) {
            $this->command?->info('Scheduling rules already exist; left as they are.');

            return;
        }

        $settings = ScheduleSetting::query()->create([
            'day_start' => '08:00',
            'day_end' => '16:00',
            'gap_minutes' => 0,
            'max_daily_lectures' => 4,
            'capacity_threshold' => 90,
        ]);

        foreach (['sun', 'mon', 'tue', 'wed', 'thu'] as $day) {
            ScheduleSettingStudyDay::query()->create([
                'schedule_setting_id' => $settings->id,
                'day_value' => $day,
                'enabled' => true,
            ]);
        }

        ScheduleSettingBreakTime::query()->create([
            'schedule_setting_id' => $settings->id,
            'break_key' => 'lunch_break',
            'start_time' => '12:00',
            'end_time' => '13:00',
            'enabled' => true,
        ]);

        // Every rule the generator knows about, at its own default. A rule with
        // no row is a rule the screen cannot show and nobody can turn off.
        foreach (ConstraintCatalogue::hardDefaults() as $key => $enabled) {
            ScheduleSettingConstraint::query()->create([
                'schedule_setting_id' => $settings->id,
                'category' => 'hard',
                'constraint_key' => $key,
                'enabled' => $enabled,
                'weight' => 1,
            ]);
        }

        foreach (ConstraintCatalogue::softDefaults() as $key => $weight) {
            ScheduleSettingConstraint::query()->create([
                'schedule_setting_id' => $settings->id,
                'category' => 'soft',
                'constraint_key' => $key,
                'enabled' => true,
                'weight' => $weight,
            ]);
        }

        $this->command?->info(sprintf(
            'Scheduling rules created: 08:00-16:00, five study days, %d hard and %d soft rules.',
            count(ConstraintCatalogue::hardDefaults()),
            count(ConstraintCatalogue::softDefaults()),
        ));
    }
}
