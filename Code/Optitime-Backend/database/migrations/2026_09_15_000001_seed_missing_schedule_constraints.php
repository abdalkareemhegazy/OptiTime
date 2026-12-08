<?php

use App\Scheduling\ConstraintCatalogue;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Writes down every rule the generator reads.
 *
 * A settings row only carried the rules that existed when it was created, and
 * the constraints screen only ever showed five of them, so rules like "no two
 * lectures for one section at once", "the room is in service" and "the
 * instructor is available" were live and invisible: enforced or not according
 * to a row nobody could see. Each missing rule is written out with the state it
 * was already running under, so the screen and the solver now agree.
 */
return new class extends Migration
{
    public function up(): void
    {
        $settings = DB::table('schedule_settings')->pluck('id');
        $now = now();

        foreach ($settings as $settingId) {
            $existing = DB::table('schedule_setting_constraints')
                ->where('schedule_setting_id', $settingId)
                ->get(['category', 'constraint_key']);

            $haveHard = $existing->where('category', 'hard')->pluck('constraint_key')->all();
            $haveSoft = $existing->where('category', 'soft')->pluck('constraint_key')->all();

            $rows = [];
            foreach (ConstraintCatalogue::hardDefaults() as $key => $enabled) {
                if (in_array($key, $haveHard, true)) {
                    continue;
                }
                $rows[] = [
                    'id' => (string) Str::uuid(),
                    'schedule_setting_id' => $settingId,
                    'category' => 'hard',
                    'constraint_key' => $key,
                    // Exactly what the solver was already doing for a missing row.
                    'enabled' => $enabled,
                    'weight' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (ConstraintCatalogue::softDefaults() as $key => $weight) {
                if (in_array($key, $haveSoft, true)) {
                    continue;
                }
                $rows[] = [
                    'id' => (string) Str::uuid(),
                    'schedule_setting_id' => $settingId,
                    'category' => 'soft',
                    'constraint_key' => $key,
                    // A soft rule that was never stored was never being scored.
                    'enabled' => false,
                    'weight' => $weight,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($rows !== []) {
                DB::table('schedule_setting_constraints')->insert($rows);
            }
        }
    }

    public function down(): void
    {
        // The rows carry the states the solver was already using; removing them
        // would put the screen back to hiding live rules.
    }
};
