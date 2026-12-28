<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The seats of a sitting with when a grade was entered on each. A course's
 * teaching assignments are locked once a grade was entered through them, and
 * the course list counts those for every section of the term; with this index
 * the count is read from the index alone, not from each seat's row.
 *
 * The seats' foreign key keeps the unique index it stands on, which begins
 * with the same column, so this one can be dropped on its own.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schedule_session_students', function (Blueprint $table) {
            $table->index(['schedule_session_id', 'grade_entered_at'], 'schedule_session_students_session_graded_index');
        });
    }

    public function down(): void
    {
        Schema::table('schedule_session_students', function (Blueprint $table) {
            $table->dropIndex('schedule_session_students_session_graded_index');
        });
    }
};
