<?php

namespace App\Support\Scheduling;

use App\Support\Database\TableWatch;
use Closure;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Grammars\MySqlGrammar;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * Who sits in a timetable's lectures, and how many.
 *
 * A student takes a subject (`enrollments`) in some of its sections, theory or
 * practical, in each timetable version (`enrollment_sections`), and sits in
 * every lecture of those sections in that version. Everything that asks who
 * is in a lecture, or which lectures are a student's, asks here.
 *
 * A term has a hundred thousand seats, and several screens ask for each count:
 * one is made once, and again only after someone was seated or taken off.
 */
final class Seats
{
    /** A count is kept this many minutes at most. */
    private const KEPT = 720;

    /**
     * The students in each lecture of a query, joined on. `$lecture` names the
     * lectures (`schedule_sessions`) in it; `{$as}.student_id` is then the
     * student, and `{$as}_section.id` one seat.
     *
     * Read from the lectures out, each table after those before it (a straight
     * join, where the database has one). Left to choose, MySQL read every
     * enrollment against every lecture of a version while it still counted
     * seats just written as none: a term's check ran for over twenty minutes.
     * A query narrowed to some students says so (`$byStudent`): their few
     * seats come first.
     */
    public static function join(Builder $query, string $lecture = 'lecture', string $as = 'seat', string $type = 'inner', bool $byStudent = false): Builder
    {
        $type = $type === 'inner' && ! $byStudent ? self::inOrder($query) : $type;

        return $query
            ->join("course_section_instructors as {$as}_teaching", "{$as}_teaching.id", '=', "{$lecture}.section_instructor_id", $type)
            ->join("enrollment_sections as {$as}_section", fn (JoinClause $join) => $join
                ->on("{$as}_section.section_id", '=', "{$as}_teaching.section_id")
                ->on("{$as}_section.schedule_plan_id", '=', "{$lecture}.schedule_plan_id"), null, null, $type)
            ->join("enrollments as {$as}", "{$as}.id", '=', "{$as}_section.enrollment_id", $type);
    }

    /**
     * Narrows seats joined on (join) to those whose student's grade in the
     * subject is complete (`final_grades`), read after the seats.
     */
    public static function graded(Builder $query, string $as = 'seat'): Builder
    {
        return $query
            ->join("final_grades as {$as}_grade", fn (JoinClause $join) => $join
                ->on("{$as}_grade.student_id", '=', "{$as}.student_id")
                ->on("{$as}_grade.course_offering_id", '=', "{$as}.course_offering_id"), null, null, self::inOrder($query))
            ->whereNotNull("{$as}_grade.graded_at");
    }

    /**
     * The seats of complete grades, read from the grades out: `$grades` is a
     * query of `final_grades as grade`, and each complete one is joined to the
     * lectures (`lecture`) its student (`seat`) sits in for the subject. A term
     * holds at most as many grades as seats, and far fewer until it ends, so a
     * count over a whole term starts here.
     */
    public static function gradedFrom(Builder $grades): Builder
    {
        $type = self::inOrder($grades);

        return $grades->whereNotNull('grade.graded_at')
            ->join('enrollments as seat', fn (JoinClause $join) => $join
                ->on('seat.student_id', '=', 'grade.student_id')
                ->on('seat.course_offering_id', '=', 'grade.course_offering_id'), null, null, $type)
            ->join('enrollment_sections as seat_section', 'seat_section.enrollment_id', '=', 'seat.id', $type)
            ->join('course_section_instructors as seat_teaching', 'seat_teaching.section_id', '=', 'seat_section.section_id', $type)
            ->join('schedule_sessions as lecture', fn (JoinClause $join) => $join
                ->on('lecture.section_instructor_id', '=', 'seat_teaching.id')
                ->on('lecture.schedule_plan_id', '=', 'seat_section.schedule_plan_id'), null, null, $type);
    }

    /** A join read after every table before it: MySQL's straight join (MariaDB's too), a plain one elsewhere. */
    private static function inOrder(Builder $query): string
    {
        return $query->getGrammar() instanceof MySqlGrammar ? 'straight_join' : 'inner';
    }

    /**
     * The seats of these lectures as plain rows: `lecture_id`, `student_id`.
     *
     * @param  list<string>|string  $lectureIds
     */
    public static function in(array|string $lectureIds): Builder
    {
        return self::lectures($lectureIds)->select('lecture.id as lecture_id', 'seat.student_id');
    }

    /**
     * Who sits in these lectures, each once.
     *
     * @param  list<string>|string  $lectureIds
     * @return list<string>
     */
    public static function studentsIn(array|string $lectureIds): array
    {
        if ((array) $lectureIds === []) {
            return [];
        }

        return self::lectures($lectureIds)->distinct()->pluck('seat.student_id')->map(fn ($id) => (string) $id)->values()->all();
    }

    /** How many sit in a lecture. */
    public static function countIn(string $lectureId): int
    {
        return self::in($lectureId)->count();
    }

    /**
     * How many sit in each of these lectures; one nobody sits in is not there.
     *
     * @param  list<string>  $lectureIds
     * @return array<string, int>
     */
    public static function countEach(array $lectureIds): array
    {
        if ($lectureIds === []) {
            return [];
        }

        return self::lectures($lectureIds)->groupBy('lecture.id')
            ->selectRaw('lecture.id as id, count(*) as total')->pluck('total', 'id')
            ->map(fn ($total) => (int) $total)->all();
    }

    /**
     * These lectures with their seats joined on, nothing chosen yet.
     *
     * @param  list<string>|string  $lectureIds
     */
    private static function lectures(array|string $lectureIds): Builder
    {
        return self::join(DB::table('schedule_sessions as lecture')->whereIn('lecture.id', (array) $lectureIds));
    }

    /**
     * Everyone seated in these versions, each once.
     *
     * @param  list<string>  $planIds
     * @return list<string>
     */
    public static function studentsOf(array $planIds): array
    {
        if ($planIds === []) {
            return [];
        }

        return DB::table('enrollment_sections as taken')
            ->join('enrollments as enrollment', 'enrollment.id', '=', 'taken.enrollment_id')
            ->whereIn('taken.schedule_plan_id', $planIds)
            ->distinct()->pluck('enrollment.student_id')->map(fn ($id) => (string) $id)->values()->all();
    }

    /**
     * The versions a student is seated in, as a query of their ids.
     */
    public static function plansOf(string $studentId): Builder
    {
        return DB::table('enrollment_sections as taken')
            ->join('enrollments as enrollment', 'enrollment.id', '=', 'taken.enrollment_id')
            ->where('enrollment.student_id', $studentId)
            ->select('taken.schedule_plan_id');
    }

    /**
     * Narrows a query of lectures to those the student sits in. `$lecture` is
     * how the query names `schedule_sessions`.
     */
    public static function whereSits(Builder|EloquentBuilder $lectures, string $studentId, string $lecture = 'schedule_sessions'): Builder|EloquentBuilder
    {
        return $lectures->whereExists(fn (Builder $seat) => $seat->selectRaw('1')
            ->from('course_section_instructors as sits_teaching')
            ->join('enrollment_sections as sits_section', 'sits_section.section_id', '=', 'sits_teaching.section_id')
            ->join('enrollments as sits', 'sits.id', '=', 'sits_section.enrollment_id')
            ->whereColumn('sits_teaching.id', "{$lecture}.section_instructor_id")
            ->whereColumn('sits_section.schedule_plan_id', "{$lecture}.schedule_plan_id")
            ->where('sits.student_id', $studentId));
    }

    /**
     * Narrows a query of lectures to those somebody sits in.
     */
    public static function whereTaken(Builder|EloquentBuilder $lectures, string $lecture = 'schedule_sessions'): Builder|EloquentBuilder
    {
        return $lectures->whereExists(fn (Builder $seat) => $seat->selectRaw('1')
            ->from('course_section_instructors as taken_teaching')
            ->join('enrollment_sections as taken_section', 'taken_section.section_id', '=', 'taken_teaching.section_id')
            ->whereColumn('taken_teaching.id', "{$lecture}.section_instructor_id")
            ->whereColumn('taken_section.schedule_plan_id', "{$lecture}.schedule_plan_id"));
    }

    /**
     * @param  list<string>  $planIds  the versions read together
     * @return array<string, int> by lecture
     */
    public static function perLecture(array $planIds): array
    {
        return self::counted('lecture', $planIds, fn (Builder $seats) => $seats
            ->groupBy('lecture.id')->selectRaw('lecture.id as id, count(*) as total')
            ->pluck('total', 'id')->all());
    }

    /**
     * Each student once, whatever sections of the subject they sit in.
     *
     * @param  list<string>  $planIds
     * @return array<string, int> by the subject's offering
     */
    public static function perSubject(array $planIds): array
    {
        return self::counted('subject', $planIds, fn (Builder $seats) => $seats
            ->groupBy('lecture.course_offering_id')->selectRaw('lecture.course_offering_id as id, count(distinct seat.student_id) as total')
            ->pluck('total', 'id')->all());
    }

    /**
     * Everyone seated, each once.
     *
     * @param  list<string>  $planIds
     */
    public static function students(array $planIds): int
    {
        return self::counted('student', $planIds, fn (Builder $seats) => $seats->distinct()->count('seat.student_id'));
    }

    /**
     * @template T of array<string, int>|int
     *
     * @param  list<string>  $planIds
     * @param  Closure(Builder): T  $count
     * @return T
     */
    private static function counted(string $by, array $planIds, Closure $count): array|int
    {
        sort($planIds);

        return app(TableWatch::class)->kept("seats.{$by}.".md5(implode(',', $planIds)), self::KEPT, fn () => $count(
            self::join(DB::table('schedule_sessions as lecture')->whereIn('lecture.schedule_plan_id', $planIds)),
        ), counting: true);
    }
}
