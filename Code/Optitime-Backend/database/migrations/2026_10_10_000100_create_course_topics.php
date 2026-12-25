<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Phase 4 (curriculum), step 5: a course's syllabus.
 *
 * The plan's `course_topics`: what a course teaches, week by week, in the
 * order it is taught (`sort` within a week), with titles in both languages
 * and an optional description. The teaching phase will follow each
 * section's progress through these topics (the plan's
 * `section_topic_progress`), so a topic keeps its id when edited.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('course_topics', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('course_id')->constrained('courses')->cascadeOnDelete();
            $table->unsignedSmallInteger('week_no');
            $table->string('title_ar', 255);
            $table->string('title_en', 255)->nullable();
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('sort')->default(1);
            $table->timestamps();

            $table->index(['course_id', 'week_no', 'sort'], 'course_topics_course_week_sort_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_topics');
    }
};
