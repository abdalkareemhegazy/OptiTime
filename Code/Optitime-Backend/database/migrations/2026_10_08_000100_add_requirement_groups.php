<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Phase 4 (curriculum), step 3: a course's requirements in groups.
 *
 * A course listed the courses it required, every one of them needed. The
 * plan's `course_prerequisites` adds:
 * - `type`: a prerequisite is passed before; a co-requisite may be taken in
 *   the same term;
 * - `group_no`: the groups are all needed, and within a group any one course
 *   will do — "Mathematics 1 and (Programming 1 or Computing 1)";
 * - `min_grade`: the letter a prerequisite has to be passed with, where a
 *   pass is not enough.
 *
 * What is there already keeps its meaning: each existing requirement is a
 * prerequisite in a group of its own, so every one of them is still needed,
 * with no minimum grade.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('course_prerequisites', function (Blueprint $table) {
            $table->string('type', 15)->default('prerequisite');
            $table->unsignedSmallInteger('group_no')->default(1);
            $table->string('min_grade', 3)->nullable();
        });

        // One group each, in the order they were added.
        $byCourse = DB::table('course_prerequisites')->orderBy('course_id')->orderBy('created_at')->orderBy('id')->get(['id', 'course_id'])->groupBy('course_id');
        foreach ($byCourse as $rows) {
            foreach ($rows->values() as $index => $row) {
                DB::table('course_prerequisites')->where('id', $row->id)->update(['group_no' => $index + 1]);
            }
        }

        // A course may be both kinds of requirement of another only once each.
        // The new index starts with course_id, so the foreign key keeps an
        // index to lean on while the old one goes.
        Schema::table('course_prerequisites', function (Blueprint $table) {
            $table->unique(['course_id', 'prerequisite_course_id', 'type'], 'course_prerequisites_course_required_type_unique');
        });
        Schema::table('course_prerequisites', function (Blueprint $table) {
            $table->dropUnique('course_prerequisites_course_id_prerequisite_course_id_unique');
        });
    }

    public function down(): void
    {
        // Co-requisites had no place before; they go, so what is left fits the old index.
        DB::table('course_prerequisites')->where('type', 'corequisite')->delete();

        Schema::table('course_prerequisites', function (Blueprint $table) {
            $table->unique(['course_id', 'prerequisite_course_id']);
        });
        Schema::table('course_prerequisites', function (Blueprint $table) {
            $table->dropUnique('course_prerequisites_course_required_type_unique');
        });
        Schema::table('course_prerequisites', function (Blueprint $table) {
            $table->dropColumn(['type', 'group_no', 'min_grade']);
        });
    }
};
