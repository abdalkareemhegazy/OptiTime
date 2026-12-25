<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Phase 4 (curriculum), step 2: what a course is, beyond its code and names.
 *
 * The plan's `courses` carries credit hours apart from the weekly contact
 * hours, a category (theoretical, practical, mixed), the year of study it is
 * suggested for, descriptions, a grading mode (letters, or pass/fail), whether
 * it may be repeated, and whether it is still in use. Here a course had only
 * weekly hours ("required_hours", with the classroom and lab hours beside it),
 * and the credit a student earns was nowhere.
 *
 * On an existing database:
 * - credit hours start equal to the weekly hours, which is what the course
 *   carried until now; each course's should be checked;
 * - the category follows the sections a course has: classroom and lab →
 *   mixed, lab only → practical, anything else → theoretical;
 * - the suggested year is the lowest year the course is open to where one is
 *   set, else the year its code gives (SW301 → 3), else none;
 * - every course is letter-graded, not repeatable, and in use.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            // Counted towards a student's total; 0 for a course that earns none.
            $table->unsignedTinyInteger('credit_hours')->nullable();
            $table->string('category', 15)->default('theoretical');
            // The year of study the course is meant for (the study plan says the term).
            $table->unsignedTinyInteger('level')->nullable();
            $table->text('description_ar')->nullable();
            $table->text('description_en')->nullable();
            $table->string('grading_mode', 15)->default('letter');
            $table->boolean('is_repeatable')->default(false);
            // An archived course keeps its history and is offered no more.
            $table->boolean('is_active')->default(true);
            $table->index(['is_active', 'level'], 'courses_active_level_index');
        });

        DB::table('courses')->update(['credit_hours' => DB::raw('required_hours')]);

        $withLab = DB::table('course_sections')->where('section_type', 'lab')->distinct()->pluck('course_id')->map(fn ($id) => (string) $id)->flip();
        $withRoom = DB::table('course_sections')->where('section_type', '!=', 'lab')->distinct()->pluck('course_id')->map(fn ($id) => (string) $id)->flip();
        $lowest = DB::table('course_constraints')->whereNotNull('min_student_year_level')->pluck('min_student_year_level', 'course_id');

        // Read whole first: SQLite will not write a table it is still reading.
        foreach (DB::table('courses')->select('id', 'code')->orderBy('id')->get() as $course) {
            $id = (string) $course->id;
            $category = isset($withLab[$id])
                ? (isset($withRoom[$id]) ? 'mixed' : 'practical')
                : 'theoretical';

            $level = isset($lowest[$id]) ? (int) $lowest[$id] : null;
            if ($level === null && preg_match('/(\d)\d{2}$/', (string) $course->code, $match) && (int) $match[1] >= 1) {
                $level = (int) $match[1];
            }

            DB::table('courses')->where('id', $id)->update([
                'category' => $category,
                'level' => $level !== null ? max(1, min(10, $level)) : null,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->dropIndex('courses_active_level_index');
            $table->dropColumn([
                'credit_hours', 'category', 'level', 'description_ar', 'description_en',
                'grading_mode', 'is_repeatable', 'is_active',
            ]);
        });
    }
};
