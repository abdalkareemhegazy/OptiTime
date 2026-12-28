<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
 * Phase 6 (scheduling), step 1: the teaching staff's profile.
 *
 * Each teacher gains an academic rank and highest degree, the specialization
 * in their own words beside the managed list, whether they work part-time and
 * whether they proctor exams, where their office is, and their office hours.
 * The weekly hour limits they already had stay where they are.
 *
 * `instructor_qualified_courses` says which courses each can teach, which
 * parts of them (theory, lab), and how much they would like to (1 to 5, the
 * teacher's own say). It starts from what is already true: every course a
 * teacher holds a section of counts as one they can teach, for the parts those
 * sections are, at the middle preference.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('instructors', function (Blueprint $table) {
            $table->string('academic_rank', 30)->nullable()->after('specialization_id');
            $table->string('highest_degree', 20)->nullable()->after('academic_rank');
            $table->string('specialization_ar', 200)->nullable()->after('highest_degree');
            $table->string('specialization_en', 200)->nullable()->after('specialization_ar');
            $table->boolean('is_part_time')->default(false)->after('max_work_hours_per_week');
            $table->boolean('can_proctor')->default(true)->after('is_part_time');
            $table->string('office_location', 150)->nullable()->after('can_proctor');
            $table->json('office_hours')->nullable()->after('office_location');
            $table->index('academic_rank');
        });

        Schema::create('instructor_qualified_courses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('instructor_id')->constrained('instructors')->cascadeOnDelete();
            $table->foreignUuid('course_id')->constrained('courses')->cascadeOnDelete();
            // The parts of the course they can give: theory, lab, or both.
            $table->json('components');
            // How much they would like to teach it, 1 to 5; theirs to say.
            $table->unsignedTinyInteger('preference')->default(3);
            // assigned: found among the sections they held when this began; set: chosen since.
            $table->string('source', 20)->default('set');
            $table->foreignUuid('set_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['instructor_id', 'course_id']);
            $table->index('course_id');
        });

        $now = now();
        $held = DB::table('course_section_instructors as csi')
            ->join('course_sections as cs', 'cs.id', '=', 'csi.section_id')
            ->select('csi.instructor_id', 'cs.course_id', 'cs.section_type')
            ->get()
            ->groupBy(fn ($row) => $row->instructor_id.'|'.$row->course_id);
        $rows = [];
        foreach ($held as $key => $sections) {
            [$instructorId, $courseId] = explode('|', (string) $key);
            $components = $sections->map(fn ($row) => $row->section_type === 'lab' ? 'lab' : 'theory')->unique()->sort()->values()->all();
            $rows[] = [
                'id' => (string) Str::uuid(),
                'instructor_id' => $instructorId,
                'course_id' => $courseId,
                'components' => json_encode(array_values(array_intersect(['theory', 'lab'], $components))),
                'preference' => 3,
                'source' => 'assigned',
                'set_by' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('instructor_qualified_courses')->insert($chunk);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('instructor_qualified_courses');
        Schema::table('instructors', function (Blueprint $table) {
            $table->dropIndex(['academic_rank']);
            $table->dropColumn([
                'academic_rank', 'highest_degree', 'specialization_ar', 'specialization_en',
                'is_part_time', 'can_proctor', 'office_location', 'office_hours',
            ]);
        });
    }
};
