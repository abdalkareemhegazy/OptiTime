<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Phase 3 (organization and calendar), step 6: a semester's time windows and
 * the holidays (plan schema §4: `semester_windows`, `holidays`).
 *
 * A window is a stretch of time in which one kind of work is open for a
 * semester — entering availability, registering, entering marks. Times are
 * stored in UTC, as every timestamp here, in DATETIME columns; the screens
 * show them in the reader's time. The two `*_notified_at` columns remember
 * that the people concerned were told the window opened, and that it is
 * about to close.
 *
 * A holiday is a stretch of days, with what it stops: classes, exams, staff
 * work. It belongs to its dates rather than to a semester (the plan's
 * optional `semester_id` is left out), so a winter break between two terms is
 * one row. Nothing existing is changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('semester_windows', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('semester_id')->constrained('semesters')->cascadeOnDelete();
            $table->string('type', 30);
            // DATETIME, not TIMESTAMP: MariaDB and MySQL with
            // explicit_defaults_for_timestamp off give a second required
            // TIMESTAMP column the invalid default 0000-00-00 and refuse the
            // table (error 1067). The times are UTC either way.
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamp('opened_notified_at')->nullable();
            $table->timestamp('closing_notified_at')->nullable();
            $table->timestamps();
            $table->index(['semester_id', 'type']);
            $table->index(['type', 'starts_at']);
        });

        Schema::create('holidays', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name_ar', 150);
            $table->string('name_en', 150);
            // official (a public holiday) | institutional (the university's own) | break (a pause in teaching)
            $table->string('category', 20)->default('official');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->boolean('affects_classes')->default(true);
            $table->boolean('affects_exams')->default(true);
            $table->boolean('affects_staff')->default(true);
            $table->timestamps();
            $table->index(['starts_on', 'ends_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('semester_windows');
        Schema::dropIfExists('holidays');
    }
};
