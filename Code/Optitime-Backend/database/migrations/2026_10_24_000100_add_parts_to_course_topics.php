<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * A syllabus in two parts: what the lectures teach and what the lab does,
 * week by week each (the theory sections will follow the one, the lab
 * groups the other, when the teaching phase records progress).
 *
 * Every topic so far is a lecture's, except on a practical course, which
 * has no lectures: its topics become the lab's.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('course_topics', function (Blueprint $table) {
            $table->string('component', 10)->default('theory')->after('course_id');
        });

        DB::table('course_topics')
            ->whereIn('course_id', DB::table('courses')->select('id')->where('category', 'practical'))
            ->update(['component' => 'lab']);
    }

    public function down(): void
    {
        Schema::table('course_topics', function (Blueprint $table) {
            $table->dropColumn('component');
        });
    }
};
