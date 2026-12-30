<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The database follows the ERD (asked on 7 December 2026): the timetable
 * settings' room rules join their other rules.
 *
 * The ERD keeps every rule of a settings row in `schedule_setting_constraints`,
 * told apart by its category. The room rules (a room allowed, a room allowed
 * for a course) had a table of their own; they are rows of category `room`
 * now, with no weight. A key is already unique within its category
 * (`ssc_setting_cat_key_uniq`), so a room rule may share a hard or soft
 * rule's name.
 *
 * Rolled back, the room rules go back to their own table.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('schedule_setting_room_constraints')->orderBy('id')->chunkById(500, function ($rules) {
            DB::table('schedule_setting_constraints')->insert($rules->map(fn (object $rule) => [
                'id' => $rule->id,
                'schedule_setting_id' => $rule->schedule_setting_id,
                'category' => 'room',
                'constraint_key' => $rule->constraint_key,
                'enabled' => $rule->enabled,
                'weight' => null,
                'created_at' => $rule->created_at,
                'updated_at' => $rule->updated_at,
            ])->all());
        });

        Schema::dropIfExists('schedule_setting_room_constraints');
    }

    public function down(): void
    {
        Schema::create('schedule_setting_room_constraints', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('schedule_setting_id')->constrained('schedule_settings')->cascadeOnDelete();
            $table->string('constraint_key', 100);
            $table->boolean('enabled')->default(true);
            $table->timestamps();
            $table->unique(['schedule_setting_id', 'constraint_key'], 'ssrc_setting_key_uniq');
        });

        DB::table('schedule_setting_constraints')->where('category', 'room')->orderBy('id')->chunkById(500, function ($rules) {
            DB::table('schedule_setting_room_constraints')->insert($rules->map(fn (object $rule) => [
                'id' => $rule->id,
                'schedule_setting_id' => $rule->schedule_setting_id,
                'constraint_key' => $rule->constraint_key,
                'enabled' => $rule->enabled,
                'created_at' => $rule->created_at,
                'updated_at' => $rule->updated_at,
            ])->all());
        });
        DB::table('schedule_setting_constraints')->where('category', 'room')->delete();
    }
};
