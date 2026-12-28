<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
 * The database follows the ERD (asked on 7 December 2026): who takes a
 * subject, and in which of its sections, is the ERD's `enrollments` and
 * `enrollment_sections`.
 *
 * It was `schedule_session_students`, a seat for each student in each lecture
 * of a timetable version. A student sits in every lecture of the sections
 * they are in, so a seat was a section said again for each of its lectures.
 * Now a student's subject is one enrollment (the student and the subject's
 * offering, with its credit hours and whether it counts in the GPA), and each
 * section of it, theory or practical, one row of `enrollment_sections`. Two
 * columns there are beyond the ERD: the timetable version that seats them
 * (`schedule_plan_id`: each version seats its own students, and a draft may
 * seat them otherwise than the one in force) and whether the seating gave it
 * or somebody did by hand (`source`).
 *
 * The seat's copy of the subject's grade (total, letter, when it was
 * complete) goes: the grade is `final_grades`. So does `component_marks`,
 * whose marks went to `grade_marks` on 31 October and which nothing writes.
 *
 * Rolled back, each section's row is a seat in each of its lectures again,
 * with the grade copied onto it as before.
 */
return new class extends Migration
{
    private const BATCH = 1000;

    public function up(): void
    {
        Schema::create('enrollments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('student_id')->constrained('students', 'user_id')->cascadeOnDelete();
            $table->foreignUuid('course_offering_id')->constrained('course_offerings')->cascadeOnDelete();
            // Registration's basket, not built yet.
            $table->uuid('cart_id')->nullable();
            // enrolled | dropped | withdrawn
            $table->string('status', 15)->default('enrolled');
            // auto (the timetable's seating) | manual
            $table->string('source', 20)->default('auto');
            $table->boolean('is_repeat')->default(false);
            $table->uuid('repeats_enrollment_id')->nullable();
            $table->unsignedSmallInteger('credit_hours')->nullable();
            $table->boolean('counts_in_gpa')->default(true);
            $table->timestamp('enrolled_at')->useCurrent();
            $table->timestamp('dropped_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->text('status_reason')->nullable();
            $table->unique(['student_id', 'course_offering_id']);
        });

        Schema::create('enrollment_sections', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('enrollment_id')->constrained('enrollments')->cascadeOnDelete();
            $table->foreignUuid('section_id')->constrained('course_sections')->cascadeOnDelete();
            // theory | lab | tutorial
            $table->string('component', 10);
            $table->string('status', 15)->default('active');
            $table->timestamp('added_at')->useCurrent();
            $table->timestamp('released_at')->nullable();
            // Beyond the ERD: the timetable version that seats them, and how.
            $table->foreignUuid('schedule_plan_id')->constrained('semester_schedule_plans')->cascadeOnDelete();
            $table->string('source', 20)->default('auto');
            $table->unique(['schedule_plan_id', 'section_id', 'enrollment_id'], 'enrollment_sections_plan_section_unique');
        });

        $this->seatsToSections();
        $this->counted();

        Schema::dropIfExists('component_marks');
        Schema::dropIfExists('schedule_session_students');
    }

    public function down(): void
    {
        Schema::create('schedule_session_students', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('schedule_session_id')->constrained('schedule_sessions')->cascadeOnDelete();
            $table->foreignUuid('student_id')->constrained('students', 'user_id')->cascadeOnDelete();
            $table->string('assignment_source', 20)->default('auto');
            $table->decimal('total', 5, 2)->default(0);
            $table->string('letter_grade', 5)->default('F');
            $table->timestamp('grade_entered_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['schedule_session_id', 'student_id']);
            $table->index(['schedule_session_id', 'grade_entered_at'], 'schedule_session_students_session_graded_index');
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

        $this->sectionsToSeats();

        Schema::dropIfExists('enrollment_sections');
        Schema::dropIfExists('enrollments');
    }

    /** Each student's seats in a version's lectures, as their enrollment in the subject and its sections. */
    private function seatsToSections(): void
    {
        $courses = DB::table('course_offerings as offering')
            ->join('courses as course', 'course.id', '=', 'offering.course_id')
            ->get(['offering.id', 'course.credit_hours', 'course.grading_mode'])
            ->keyBy('id');
        // One row for each section a student sits in, in each version.
        $taken = DB::table('schedule_session_students as seat')
            ->join('schedule_sessions as lecture', 'lecture.id', '=', 'seat.schedule_session_id')
            ->join('course_section_instructors as teaching', 'teaching.id', '=', 'lecture.section_instructor_id')
            ->join('course_sections as section', 'section.id', '=', 'teaching.section_id')
            ->groupBy('lecture.schedule_plan_id', 'section.id', 'seat.student_id', 'lecture.course_offering_id', 'section.component', 'section.section_type')
            ->selectRaw('lecture.schedule_plan_id as plan_id, section.id as section_id, seat.student_id, lecture.course_offering_id as offering_id')
            ->selectRaw('section.component, section.section_type, min(seat.created_at) as added_at')
            ->selectRaw("max(case when seat.assignment_source = 'auto' then 0 else 1 end) as by_hand")
            ->orderBy('lecture.schedule_plan_id')->orderBy('section.id')->orderBy('seat.student_id');

        $enrollments = [];
        $newEnrollments = [];
        $sections = [];
        $flush = function () use (&$newEnrollments, &$sections) {
            foreach (array_chunk($newEnrollments, self::BATCH) as $chunk) {
                DB::table('enrollments')->insert($chunk);
            }
            foreach (array_chunk($sections, self::BATCH) as $chunk) {
                DB::table('enrollment_sections')->insert($chunk);
            }
            $newEnrollments = [];
            $sections = [];
        };
        foreach ($taken->cursor() as $row) {
            $key = $row->student_id.'|'.$row->offering_id;
            $source = (int) $row->by_hand === 1 ? 'manual' : 'auto';
            if (! isset($enrollments[$key])) {
                $course = $courses->get($row->offering_id);
                $enrollments[$key] = (string) Str::uuid7();
                $newEnrollments[] = [
                    'id' => $enrollments[$key],
                    'student_id' => $row->student_id,
                    'course_offering_id' => $row->offering_id,
                    'status' => 'enrolled',
                    'source' => $source,
                    'is_repeat' => false,
                    'credit_hours' => $course?->credit_hours,
                    'counts_in_gpa' => ($course?->grading_mode ?? 'letter') !== 'pass_fail',
                    'enrolled_at' => $row->added_at,
                ];
            }
            $sections[] = [
                'id' => (string) Str::uuid7(),
                'enrollment_id' => $enrollments[$key],
                'section_id' => $row->section_id,
                'component' => $row->component ?? ($row->section_type === 'lab' ? 'lab' : 'theory'),
                'status' => 'active',
                'added_at' => $row->added_at,
                'schedule_plan_id' => $row->plan_id,
                'source' => $source,
            ];
            if (count($sections) >= self::BATCH * 5) {
                $flush();
            }
        }
        $flush();
    }

    /**
     * Two tables filled at once are taken by MySQL to be as they were made,
     * empty, until it counts them again in its own time; meanwhile, asked who
     * sits in four lectures, it reads every enrollment (1.5 s on a term of
     * two versions, not 50 ms). Counted now, the first screens are quick.
     */
    private function counted(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::select('analyze table enrollments, enrollment_sections');
        }
    }

    /** Each section's row, as a seat in each of its lectures in that version, the subject's grade copied on. */
    private function sectionsToSeats(): void
    {
        $seats = DB::table('enrollment_sections as taken')
            ->join('enrollments as enrollment', 'enrollment.id', '=', 'taken.enrollment_id')
            ->join('course_section_instructors as teaching', 'teaching.section_id', '=', 'taken.section_id')
            ->join('schedule_sessions as lecture', fn ($join) => $join
                ->on('lecture.section_instructor_id', '=', 'teaching.id')
                ->on('lecture.schedule_plan_id', '=', 'taken.schedule_plan_id'))
            ->leftJoin('final_grades as grade', fn ($join) => $join
                ->on('grade.course_offering_id', '=', 'enrollment.course_offering_id')
                ->on('grade.student_id', '=', 'enrollment.student_id'))
            ->select('lecture.id as lecture_id', 'enrollment.student_id', 'taken.source', 'taken.added_at', 'grade.total', 'grade.letter', 'grade.graded_at')
            ->orderBy('lecture.id')->orderBy('enrollment.student_id');

        $rows = [];
        foreach ($seats->cursor() as $seat) {
            $rows[] = [
                'id' => (string) Str::uuid7(),
                'schedule_session_id' => $seat->lecture_id,
                'student_id' => $seat->student_id,
                'assignment_source' => $seat->source,
                'total' => $seat->total ?? 0,
                'letter_grade' => $seat->letter ?? 'F',
                'grade_entered_at' => $seat->graded_at,
                'created_at' => $seat->added_at,
            ];
            if (count($rows) >= self::BATCH) {
                DB::table('schedule_session_students')->insertOrIgnore($rows);
                $rows = [];
            }
        }
        if ($rows !== []) {
            DB::table('schedule_session_students')->insertOrIgnore($rows);
        }
    }
};
