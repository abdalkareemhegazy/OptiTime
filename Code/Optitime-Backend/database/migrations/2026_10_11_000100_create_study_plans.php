<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Phase 4 (curriculum), step 6: study plans.
 *
 * The proposal: "define the study plans of each programme". The plan's
 * `study_plans`, `study_plan_groups` and `study_plan_courses`:
 * - a plan belongs to a programme and applies to the students admitted from
 *   `effective_from_year`; it is a draft, then active once approved, then
 *   archived when a newer version replaces it;
 * - its requirement groups (university, faculty and major; required or
 *   elective; free electives) each ask for a minimum of credit hours;
 * - its courses sit in a group, with the semester (and year) of the plan
 *   they are suggested for.
 *
 * Only one plan of a programme is active for an admission year: a virtual
 * column holds "programme:year" while the plan is active, and nothing
 * otherwise, and is unique (MySQL's stand-in for a partial unique index).
 */
return new class extends Migration
{
    public function up(): void
    {
        $sqlite = Schema::getConnection()->getDriverName() === 'sqlite';
        $slot = $sqlite
            ? "case when status = 'active' then program_id || ':' || effective_from_year end"
            : "case when status = 'active' then concat(program_id, ':', effective_from_year) end";

        Schema::create('study_plans', function (Blueprint $table) use ($slot) {
            $table->uuid('id')->primary();
            $table->foreignUuid('program_id')->constrained('programs')->restrictOnDelete();
            $table->string('code', 30)->unique();
            $table->string('name_ar', 200);
            $table->string('name_en', 200);
            $table->unsignedSmallInteger('effective_from_year');
            $table->unsignedSmallInteger('total_credit_hours');
            $table->string('status', 15)->default('draft');
            $table->text('notes')->nullable();
            // The version it was made from, to show a plan's lineage.
            $table->foreignUuid('cloned_from_id')->nullable()->constrained('study_plans')->nullOnDelete();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->string('active_slot', 60)->nullable()->virtualAs($slot);
            $table->timestamps();

            $table->index(['program_id', 'status'], 'study_plans_program_status_index');
            $table->unique('active_slot', 'study_plans_active_slot_unique');
        });

        Schema::create('study_plan_groups', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('study_plan_id')->constrained('study_plans')->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('name_ar', 150);
            $table->string('name_en', 150);
            $table->unsignedSmallInteger('min_credit_hours')->default(0);
            $table->unsignedSmallInteger('sort')->default(1);
            $table->timestamps();

            $table->index(['study_plan_id', 'sort'], 'study_plan_groups_plan_sort_index');
        });

        Schema::create('study_plan_courses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('study_plan_id')->constrained('study_plans')->cascadeOnDelete();
            $table->foreignUuid('study_plan_group_id')->constrained('study_plan_groups')->cascadeOnDelete();
            // A course in a plan is not deleted from under it.
            $table->foreignUuid('course_id')->constrained('courses')->restrictOnDelete();
            $table->unsignedSmallInteger('recommended_level')->nullable();
            $table->unsignedSmallInteger('recommended_semester')->nullable();
            $table->unsignedSmallInteger('sort')->default(1);
            $table->timestamps();

            $table->unique(['study_plan_id', 'course_id'], 'study_plan_courses_plan_course_unique');
            $table->index('study_plan_group_id', 'study_plan_courses_group_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('study_plan_courses');
        Schema::dropIfExists('study_plan_groups');
        Schema::dropIfExists('study_plans');
    }
};
