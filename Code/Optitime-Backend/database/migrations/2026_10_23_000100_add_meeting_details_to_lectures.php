<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Phase 6 (scheduling), step 6: a lecture of a timetable version becomes a
 * meeting as the plan has it (`section_meetings`): its own day, start and
 * end — its own length — and now which weeks it is held in, every week or
 * every other (the odd weeks or the even ones), and whether it is locked, so
 * that a new generation keeps it where it is.
 *
 * v1's `schedule_sessions` stays the table every reader hangs off; the plan's
 * room, teacher and meeting type are already there (the room, the teacher
 * carrying the section, the section's component). Every lecture already
 * saved is held every week and unlocked, which is what it was.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schedule_sessions', function (Blueprint $table) {
            if (! Schema::hasColumn('schedule_sessions', 'week_pattern')) {
                $table->string('week_pattern', 5)->default('every')->after('end_time');
            }
            if (! Schema::hasColumn('schedule_sessions', 'is_locked')) {
                $table->boolean('is_locked')->default(false)->after('week_pattern');
            }
            if (! Schema::hasColumn('schedule_sessions', 'locked_by')) {
                $table->foreignUuid('locked_by')->nullable()->after('is_locked')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('schedule_sessions', 'locked_at')) {
                $table->timestamp('locked_at')->nullable()->after('locked_by');
            }
        });
    }

    public function down(): void
    {
        // Each step is checked first, so a rollback stopped half way can be run again.
        $keyed = collect(Schema::getForeignKeys('schedule_sessions'))->flatMap(fn (array $key) => $key['columns'])->all();
        if (in_array('locked_by', $keyed, true)) {
            Schema::table('schedule_sessions', function (Blueprint $table) {
                $table->dropForeign(['locked_by']);
            });
        }
        $columns = array_values(array_filter(
            ['week_pattern', 'is_locked', 'locked_by', 'locked_at'],
            fn (string $column) => Schema::hasColumn('schedule_sessions', $column),
        ));
        if ($columns !== []) {
            Schema::table('schedule_sessions', function (Blueprint $table) use ($columns) {
                $table->dropColumn($columns);
            });
        }
    }
};
