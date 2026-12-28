<?php

namespace Tests\Feature\Scheduling;

use App\Support\Scheduling\Seats;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * On MySQL the seats are read in the order the joins are written: from the
 * lectures out, or from the grades out for a whole term's graded seats. Left
 * to choose, MySQL once read every enrollment against every lecture of a
 * version while it counted seats just written as none. A query narrowed to
 * some students leaves the order to MySQL. Only the SQL is made: nothing
 * connects to MySQL.
 */
class SeatsReadOrderTest extends TestCase
{
    public function test_on_mysql_each_table_is_read_after_the_lectures(): void
    {
        $sql = Seats::graded(Seats::join($this->lectures('mysql')))->toSql();

        $this->assertSame(4, substr_count($sql, 'straight_join'), $sql);
        $this->assertStringNotContainsString('inner join', $sql);
    }

    public function test_graded_seats_can_be_read_from_the_grades_out(): void
    {
        $sql = Seats::gradedFrom(DB::connection('mysql')->table('final_grades as grade'))->toSql();

        $this->assertSame(4, substr_count($sql, 'straight_join'), $sql);
        $this->assertStringStartsWith('select * from `final_grades` as `grade` straight_join `enrollments`', $sql);
    }

    public function test_a_query_narrowed_to_students_leaves_the_order_to_mysql(): void
    {
        $sql = Seats::join($this->lectures('mysql'), byStudent: true)->whereIn('seat.student_id', ['s'])->toSql();

        $this->assertSame(3, substr_count($sql, 'inner join'), $sql);
        $this->assertStringNotContainsString('straight_join', $sql);
    }

    public function test_elsewhere_the_joins_are_plain(): void
    {
        $sql = Seats::graded(Seats::join($this->lectures('sqlite')))->toSql();

        $this->assertSame(4, substr_count($sql, 'inner join'), $sql);
    }

    /** Some lectures, on that connection. */
    private function lectures(string $connection): Builder
    {
        return DB::connection($connection)->table('schedule_sessions as lecture')->whereIn('lecture.id', ['l']);
    }
}
