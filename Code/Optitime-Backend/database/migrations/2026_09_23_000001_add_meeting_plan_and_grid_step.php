<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Lectures of any length, back to back.
 *
 * The week used to be a row of equal blocks: a lecture as long as the block,
 * and whatever was left over wasted. A section now says how often it meets and
 * for how long each time (a three-hour theory session and an hour and a half
 * of lab can belong to the same three-credit course), and the day is measured
 * in steps — the grain a lecture may start and end on.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('course_sections', function (Blueprint $table) {
            // Null means "work it out from the course's weekly hours".
            $table->unsignedTinyInteger('meetings_per_week')->nullable()->after('capacity');
            $table->unsignedSmallInteger('meeting_minutes')->nullable()->after('meetings_per_week');
        });

        Schema::table('schedule_settings', function (Blueprint $table) {
            $table->unsignedSmallInteger('step_minutes')->default(30)->after('slot_minutes');
        });

        // An installation that ran on whole hours keeps whole hours until
        // somebody chooses otherwise; anything finer gets the 30-minute grain.
        foreach (DB::table('schedule_settings')->select(['id', 'slot_minutes'])->cursor() as $row) {
            $slot = max(1, (int) $row->slot_minutes);
            $step = $slot % 60 === 0 ? 60 : ($slot % 30 === 0 ? 30 : 15);
            DB::table('schedule_settings')->where('id', $row->id)->update(['step_minutes' => $step]);
        }
    }

    public function down(): void
    {
        Schema::table('schedule_settings', function (Blueprint $table) {
            $table->dropColumn('step_minutes');
        });
        Schema::table('course_sections', function (Blueprint $table) {
            $table->dropColumn(['meetings_per_week', 'meeting_minutes']);
        });
    }
};
