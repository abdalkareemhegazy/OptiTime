<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Phase 6 (scheduling), step 8: a version's conflicts, each on its own (the
 * plan's `schedule_conflicts`), and the quality a version must reach before
 * it is submitted.
 *
 * - `schedule_conflicts`: a conflict of a version as its last check found
 *   it — its type, hard or soft, the lectures it is about and what a message
 *   about it needs — and what became of it: open, set aside with a reason
 *   (a soft one only), or resolved once a check no longer finds it.
 * - `semester_schedule_plans.conflicts_checked_at`: when that list was last
 *   made, so a page knows when the version has changed since;
 *   `quality_breakdown`: the quality score's eight rules as that check
 *   measured them (the score itself has its column since step 5).
 * - `schedule_settings.quality_minimum`: the lowest quality score, out of
 *   100, a version may be submitted with; none by default.
 *
 * Everything is new and empty until a check fills it; each part is checked
 * first, so the migration can be run again.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('schedule_conflicts')) {
            Schema::create('schedule_conflicts', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('schedule_plan_id')->constrained('semester_schedule_plans')->cascadeOnDelete();
                $table->string('conflict_key', 32);
                $table->string('type', 40);
                $table->string('severity', 5);
                $table->string('rule', 120)->nullable();
                $table->json('session_ids');
                $table->json('details');
                $table->string('status', 10)->default('open');
                $table->text('note')->nullable();
                $table->foreignUuid('ignored_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('ignored_at')->nullable();
                $table->timestamp('resolved_at')->nullable();
                $table->timestamps();
                $table->unique(['schedule_plan_id', 'conflict_key']);
                $table->index(['schedule_plan_id', 'status', 'severity']);
            });
        }

        if (! Schema::hasColumn('semester_schedule_plans', 'conflicts_checked_at')) {
            Schema::table('semester_schedule_plans', function (Blueprint $table) {
                $table->timestamp('conflicts_checked_at')->nullable()->after('checked_at');
            });
        }
        if (! Schema::hasColumn('semester_schedule_plans', 'quality_breakdown')) {
            Schema::table('semester_schedule_plans', function (Blueprint $table) {
                $table->json('quality_breakdown')->nullable()->after('quality_score');
            });
        }

        if (! Schema::hasColumn('schedule_settings', 'quality_minimum')) {
            Schema::table('schedule_settings', function (Blueprint $table) {
                $table->unsignedTinyInteger('quality_minimum')->nullable()->after('capacity_threshold');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('schedule_settings', 'quality_minimum')) {
            Schema::table('schedule_settings', function (Blueprint $table) {
                $table->dropColumn('quality_minimum');
            });
        }
        foreach (['quality_breakdown', 'conflicts_checked_at'] as $column) {
            if (Schema::hasColumn('semester_schedule_plans', $column)) {
                Schema::table('semester_schedule_plans', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
        Schema::dropIfExists('schedule_conflicts');
    }
};
