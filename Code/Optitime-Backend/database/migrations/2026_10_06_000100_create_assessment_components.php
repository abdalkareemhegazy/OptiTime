<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
 * A subject's grade is made of components the university chooses.
 *
 * Every mark was four columns on the student's seat, oral, lab, midterm and
 * final, 25 each. A university that grades theory 20, practical 30,
 * attendance 10 and a final exam 40 could not say so. The proposal: "the
 * teacher defines the assessment components and their weights (summing to
 * 100%)"; the plan: `course_assessment_templates`, `assessment_components`
 * and `component_marks`.
 *
 * - `course_assessment_components`: a course's usual components, which each
 *   new term of it starts from (the plan's templates).
 * - `assessment_components`: the components of a course in one term (its
 *   offering), which every section of it is marked on. The plan hangs them
 *   on a section; every section of a subject is marked alike here, which is
 *   what one entry per subject on the exams screen needs.
 * - `component_marks`: one mark per student seat and component. No mark is
 *   "not entered yet", which is not the same as 0.
 *
 * The marks already entered are moved into four standard components with the
 * old names and 25 each (weighed 25, entered out of 25), so every total and
 * letter stays exactly what it was. A graded seat moves all four marks (a 0
 * there was entered); a seat with no grade yet moves only the parts above 0,
 * since there a 0 only ever meant "not entered". The four old columns are
 * then removed.
 */
return new class extends Migration
{
    /** The old columns, as the components they become: [column, ar, en, type, final exam]. */
    private const STANDARD = [
        ['oral', 'شفهي', 'Oral', 'oral', false],
        ['lab', 'مخبري', 'Lab', 'lab', false],
        ['midterm', 'امتحان منتصف الفصل', 'Midterm exam', 'midterm', false],
        ['final', 'الامتحان النهائي', 'Final exam', 'final', true],
    ];

    public function up(): void
    {
        Schema::create('course_assessment_components', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('course_id')->constrained('courses')->cascadeOnDelete();
            $table->string('name_ar', 100);
            $table->string('name_en', 100);
            $table->string('type', 20);
            // Its share of the total out of 100.
            $table->decimal('weight', 5, 2);
            // What its mark is entered out of.
            $table->decimal('max_mark', 6, 2);
            $table->boolean('is_final_exam')->default(false);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->index(['course_id', 'sort']);
        });

        Schema::create('assessment_components', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('course_offering_id')->constrained('course_offerings')->cascadeOnDelete();
            $table->string('name_ar', 100);
            $table->string('name_en', 100);
            $table->string('type', 20);
            $table->decimal('weight', 5, 2);
            $table->decimal('max_mark', 6, 2);
            $table->boolean('is_final_exam')->default(false);
            $table->unsignedSmallInteger('sort')->default(0);
            // The old column a component was made from, so a rollback can put
            // its marks back there.
            $table->string('legacy_key', 10)->nullable();
            $table->timestamps();
            $table->index(['course_offering_id', 'sort']);
        });

        Schema::create('component_marks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('schedule_session_student_id')->constrained('schedule_session_students')->cascadeOnDelete();
            $table->foreignUuid('assessment_component_id')->constrained('assessment_components')->cascadeOnDelete();
            $table->decimal('mark', 6, 2)->nullable();
            $table->foreignUuid('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('entered_at')->nullable();
            $table->unique(['schedule_session_student_id', 'assessment_component_id'], 'component_marks_seat_component_unique');
            $table->index('assessment_component_id');
        });

        $this->moveMarks();

        Schema::table('schedule_session_students', function (Blueprint $table) {
            $table->dropColumn(['oral', 'lab', 'midterm', 'final']);
        });
    }

    public function down(): void
    {
        Schema::table('schedule_session_students', function (Blueprint $table) {
            $table->decimal('oral', 5, 2)->default(0);
            $table->decimal('lab', 5, 2)->default(0);
            $table->decimal('midterm', 5, 2)->default(0);
            $table->decimal('final', 5, 2)->default(0);
        });

        // Marks of the components made from the old columns go back to them.
        // Components added since have no column to go to and are dropped.
        foreach (self::STANDARD as [$column]) {
            DB::table('component_marks as m')
                ->join('assessment_components as c', 'c.id', '=', 'm.assessment_component_id')
                ->where('c.legacy_key', $column)
                ->whereNotNull('m.mark')
                ->select('m.id', 'm.schedule_session_student_id', 'm.mark')
                ->orderBy('m.id')
                ->chunk(500, function ($rows) use ($column) {
                    foreach ($rows as $row) {
                        DB::table('schedule_session_students')
                            ->where('id', $row->schedule_session_student_id)
                            ->update([$column => min(25, (float) $row->mark)]);
                    }
                });
        }

        Schema::dropIfExists('component_marks');
        Schema::dropIfExists('assessment_components');
        Schema::dropIfExists('course_assessment_components');
    }

    /** Each offering with marks gets the four standard components, and each marked seat its four marks. */
    private function moveMarks(): void
    {
        $now = now();
        $componentsByOffering = [];

        $offerings = DB::table('schedule_session_students as sss')
            ->join('schedule_sessions as ss', 'ss.id', '=', 'sss.schedule_session_id')
            ->where(fn ($q) => $this->holdsMarks($q))
            ->distinct()
            ->pluck('ss.course_offering_id');

        foreach ($offerings as $offeringId) {
            $rows = [];
            foreach (self::STANDARD as $sort => [$column, $nameAr, $nameEn, $type, $final]) {
                $id = (string) Str::uuid();
                $componentsByOffering[(string) $offeringId][$column] = $id;
                $rows[] = [
                    'id' => $id,
                    'course_offering_id' => $offeringId,
                    'name_ar' => $nameAr,
                    'name_en' => $nameEn,
                    'type' => $type,
                    'weight' => 25,
                    'max_mark' => 25,
                    'is_final_exam' => $final,
                    'sort' => $sort,
                    'legacy_key' => $column,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            DB::table('assessment_components')->insert($rows);
        }

        DB::table('schedule_session_students as sss')
            ->join('schedule_sessions as ss', 'ss.id', '=', 'sss.schedule_session_id')
            ->where(fn ($q) => $this->holdsMarks($q))
            ->select('sss.id', 'sss.oral', 'sss.lab', 'sss.midterm', 'sss.final', 'sss.grade_entered_at', 'ss.course_offering_id')
            ->orderBy('sss.id')
            ->chunk(500, function ($seats) use ($componentsByOffering) {
                $marks = [];
                foreach ($seats as $seat) {
                    foreach (self::STANDARD as [$column]) {
                        if ($seat->grade_entered_at === null && (float) $seat->{$column} <= 0) {
                            continue;
                        }
                        $marks[] = [
                            'id' => (string) Str::uuid(),
                            'schedule_session_student_id' => $seat->id,
                            'assessment_component_id' => $componentsByOffering[(string) $seat->course_offering_id][$column],
                            'mark' => (float) $seat->{$column},
                            'entered_by' => null,
                            'entered_at' => $seat->grade_entered_at,
                        ];
                    }
                }
                if ($marks !== []) {
                    DB::table('component_marks')->insert($marks);
                }
            });
    }

    /** A seat with a grade, or with any part above 0. */
    private function holdsMarks($query): void
    {
        $query->whereNotNull('sss.grade_entered_at');
        foreach (self::STANDARD as [$column]) {
            $query->orWhere("sss.$column", '>', 0);
        }
    }
};
