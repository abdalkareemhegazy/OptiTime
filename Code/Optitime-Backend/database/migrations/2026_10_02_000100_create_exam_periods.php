<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
 * A term's exam periods (plan schema §13: `exam_periods`, brought forward from
 * the exams phase).
 *
 * A semester had one stretch of exam days, its finals. Most terms have more:
 * the midterms, practical exams for the courses that have a practical part,
 * the finals, and sometimes make-ups. Each is a period of its own now, of one
 * of four kinds, and may pause teaching while it runs (a midterm week with no
 * lectures) or not (practicals held in the lab sessions themselves).
 *
 * The exam days a semester already had become its final exams, named «الامتحانات
 * النهائية» / "Final exams"; the two columns that held them go. The plan's
 * `rules` and `status` columns belong to exam scheduling and arrive with it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_periods', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('semester_id')->constrained('semesters')->cascadeOnDelete();
            // midterm | practical | final | makeup
            $table->string('type', 12);
            $table->string('name_ar', 150);
            $table->string('name_en', 150);
            $table->date('starts_on');
            $table->date('ends_on');
            // No lectures while it runs (a midterm week), or lectures go on.
            $table->boolean('suspends_classes')->default(false);
            $table->timestamps();
            $table->index(['semester_id', 'starts_on']);
        });

        $now = now();
        $rows = DB::table('semesters')->whereNotNull('exams_start_date')->whereNotNull('exams_end_date')->get();
        foreach ($rows as $row) {
            DB::table('exam_periods')->insert([
                'id' => (string) Str::uuid(),
                'semester_id' => $row->id,
                'type' => 'final',
                'name_ar' => 'الامتحانات النهائية',
                'name_en' => 'Final exams',
                'starts_on' => substr((string) $row->exams_start_date, 0, 10),
                'ends_on' => substr((string) $row->exams_end_date, 0, 10),
                // No lectures during the finals: after the teaching weeks that
                // changes nothing, and inside them it is what finals mean.
                'suspends_classes' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        Schema::table('semesters', function (Blueprint $table) {
            $table->dropColumn(['exams_start_date', 'exams_end_date']);
        });
    }

    public function down(): void
    {
        Schema::table('semesters', function (Blueprint $table) {
            $table->date('exams_start_date')->nullable()->after('classes_end_date');
            $table->date('exams_end_date')->nullable()->after('exams_start_date');
        });

        // The finals go back into the two columns: the earliest start and the latest end.
        $finals = DB::table('exam_periods')
            ->where('type', 'final')
            ->selectRaw('semester_id, MIN(starts_on) as starts_on, MAX(ends_on) as ends_on')
            ->groupBy('semester_id')
            ->get();
        foreach ($finals as $row) {
            DB::table('semesters')->where('id', $row->semester_id)->update([
                'exams_start_date' => substr((string) $row->starts_on, 0, 10),
                'exams_end_date' => substr((string) $row->ends_on, 0, 10),
            ]);
        }

        Schema::dropIfExists('exam_periods');
    }
};
