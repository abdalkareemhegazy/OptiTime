<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Phase 6 (scheduling), step 3: a term's offerings and their demand.
 *
 * An offering keeps the plan's figures beside v1's switch: the students
 * expected (`expected_students`, from the study plans and the earlier
 * failures times a repeat factor, App\Services\Scheduling\OfferingDemand),
 * the forecast a model may put beside it later (`forecast_demand`), the
 * sections that takes (`planned_theory_sections`, `planned_lab_sections`),
 * where the figures come from (`demand`, kept to explain them), and its
 * status: a draft the coordinator works on, confirmed by academic affairs,
 * or cancelled. `is_active` stays in step with the status (cancelled is off),
 * so the generator and every screen that reads it are unchanged.
 *
 * Offerings already there keep running: an active one is confirmed, an
 * inactive one cancelled. None has been estimated yet (`demand` is empty),
 * so the first estimate fills them whatever their status.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('course_offerings', function (Blueprint $table) {
            $table->string('status', 15)->default('draft');
            $table->unsignedInteger('expected_students')->default(0);
            $table->unsignedInteger('forecast_demand')->nullable();
            $table->unsignedSmallInteger('planned_theory_sections')->default(0);
            $table->unsignedSmallInteger('planned_lab_sections')->default(0);
            $table->string('source', 15)->default('manual');
            $table->json('demand')->nullable();
            $table->boolean('adjusted')->default(false);
            $table->text('notes')->nullable();
            $table->timestamp('estimated_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->foreignUuid('confirmed_by')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['semester_id', 'status'], 'course_offerings_term_status_index');
        });

        DB::table('course_offerings')->where('is_active', true)->update([
            'status' => 'confirmed',
            'confirmed_at' => DB::raw('COALESCE(updated_at, created_at)'),
        ]);
        DB::table('course_offerings')->where('is_active', false)->update(['status' => 'cancelled']);
    }

    public function down(): void
    {
        Schema::table('course_offerings', function (Blueprint $table) {
            $table->dropForeign(['confirmed_by']);
        });
        // MariaDB and MySQL drop the index a foreign key made for itself once
        // another index can serve it, as the term-and-status one does for the
        // term's key: that key gets an index of its own again before it goes.
        if (! Schema::hasIndex('course_offerings', ['semester_id'])) {
            Schema::table('course_offerings', function (Blueprint $table) {
                $table->index('semester_id', 'course_offerings_semester_id_foreign');
            });
        }
        Schema::table('course_offerings', function (Blueprint $table) {
            $table->dropIndex('course_offerings_term_status_index');
        });
        Schema::table('course_offerings', function (Blueprint $table) {
            $table->dropColumn([
                'status', 'expected_students', 'forecast_demand', 'planned_theory_sections', 'planned_lab_sections',
                'source', 'demand', 'adjusted', 'notes', 'estimated_at', 'confirmed_at', 'confirmed_by',
            ]);
        });
    }
};
