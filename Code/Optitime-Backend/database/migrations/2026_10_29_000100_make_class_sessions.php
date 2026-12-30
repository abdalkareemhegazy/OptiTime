<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Phase 6 (scheduling), step 9, part 1: the term lived through, date by date
 * (the plan's `class_sessions`).
 *
 * - `class_sessions`: each lecture of the published timetable on each date it
 *   is held — its weekday, in its own weeks, not on a day classes are off or
 *   an exam period pauses teaching — and each approved make-up. A sitting
 *   keeps the room it is held in and the one its lecture has, and what
 *   changed it (an approved apology, a problem with its room, a resource
 *   request). Sittings already past stay as they were when a version is
 *   published again: they are the term's history.
 * - `class_session_builds`: for each term, when its sittings were last laid
 *   and from which date, and the date from which they need laying again
 *   (a version published, a holiday added).
 *
 * Both are new and fill from the timetable in force; each part is checked
 * first, so the migration can be run again.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('class_sessions')) {
            Schema::create('class_sessions', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('semester_id')->constrained('semesters')->cascadeOnDelete();
                // The weekly lecture it comes from, its section, who gives it and where.
                $table->foreignUuid('schedule_session_id')->nullable()->constrained('schedule_sessions')->nullOnDelete();
                $table->foreignUuid('section_id')->nullable()->constrained('course_sections')->nullOnDelete();
                $table->foreignUuid('instructor_id')->nullable()->constrained('instructors')->nullOnDelete();
                $table->foreignUuid('room_id')->nullable()->constrained('rooms')->nullOnDelete();
                // Copied from its lecture to read and filter by, without keys: a
                // term's sittings are tens of thousands of rows, and every key is
                // one more index written with each of them.
                $table->uuid('schedule_plan_id')->nullable();
                $table->uuid('course_offering_id')->nullable();
                $table->uuid('section_instructor_id')->nullable();
                $table->uuid('department_id')->nullable();
                $table->uuid('planned_room_id')->nullable();
                $table->date('date');
                $table->time('start_time');
                $table->time('end_time');
                $table->unsignedSmallInteger('week_no');
                // Its place among its section's sittings held, in order; none when called off.
                $table->unsignedSmallInteger('sitting_no')->nullable();
                $table->string('kind', 10)->default('regular');
                $table->string('status', 12)->default('scheduled');
                // What changed it: apology | room_problem | resource_request | makeup.
                $table->string('change_source', 20)->nullable();
                $table->uuid('change_ref')->nullable();
                $table->foreignUuid('original_session_id')->nullable()->constrained('class_sessions')->nullOnDelete();
                $table->string('topic', 255)->nullable();
                // A weekly lecture is held once on a date: "lecture id|date" for a
                // regular sitting, null for a make-up (the plan's partial unique index).
                $table->string('regular_key', 50)->nullable()->unique();
                $table->timestamps();

                $table->index(['semester_id', 'date']);
                $table->index(['section_id', 'date']);
                $table->index(['date', 'room_id']);
                $table->index(['instructor_id', 'date']);
                $table->index(['schedule_session_id', 'date']);
            });
        }

        if (! Schema::hasTable('class_session_builds')) {
            Schema::create('class_session_builds', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('semester_id')->unique()->constrained('semesters')->cascadeOnDelete();
                // The sittings from this date on need laying again; null when they are up to date.
                $table->date('stale_from')->nullable();
                $table->timestamp('built_at')->nullable();
                $table->date('built_from')->nullable();
                $table->json('counts')->nullable();
                $table->unsignedInteger('took_ms')->nullable();
                $table->timestamp('failed_at')->nullable();
                $table->text('error')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('class_session_builds');
        Schema::dropIfExists('class_sessions');
    }
};
