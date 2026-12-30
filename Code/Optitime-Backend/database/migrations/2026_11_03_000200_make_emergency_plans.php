<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Phase 6 (scheduling), step 9, part 4: the emergency mode's plans.
 *
 * - `emergency_plans`: a closure prepared for a building or for some rooms,
 *   between two dates, all day or between two times each day; saved as a
 *   draft with the decision for each lecture, then applied once (what it
 *   moved, called off and could not do kept with it), or discarded.
 *
 * Checked first, so it can be run again. Rolled back, the table goes; the
 * lectures a plan moved stay moved, each change being in its history.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('emergency_plans')) {
            return;
        }
        Schema::create('emergency_plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 160)->nullable();
            // building | rooms
            $table->string('scope_type', 20);
            $table->uuid('building_id')->nullable()->index();
            $table->json('room_ids')->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            // A window each day; none for the whole day.
            $table->time('from_time')->nullable();
            $table->time('to_time')->nullable();
            $table->text('reason')->nullable();
            // draft | applied
            $table->string('status', 20)->default('draft');
            // The decision for each lecture: {session_id: {action, date, start, end, room_id}}.
            $table->json('choices')->nullable();
            $table->json('summary')->nullable();
            $table->json('results')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->uuid('applied_by')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->index(['status', 'starts_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('emergency_plans');
    }
};
