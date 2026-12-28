<?php

namespace App\Support\Teaching;

use App\Models\InstructorAvailabilityCell;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What the teachers' weeks for a term come to, added up by the database: a
 * term holds tens of thousands of marked steps, and the lists need only their
 * sums.
 */
final class AvailabilityTotals
{
    /**
     * Each teacher's week: whether it is handed in, and the minutes preferred,
     * closed, closed without a reason, and closed for each reason.
     *
     * @return array<string, array{status: string, preferred: int, closed: int, unexplained: int, reasons: array<string, int>}> by instructor id
     */
    public static function of(string $termId, ?string $instructorId = null): array
    {
        $totals = [];
        foreach (self::marked($termId)
            ->when($instructorId !== null, fn (Builder $query) => $query->where('week.instructor_id', $instructorId))
            ->groupBy('week.instructor_id', 'week.status', 'cell.status', 'cell.reason_code', 'unexplained')
            ->selectRaw("week.instructor_id, week.status, cell.status as mark, cell.reason_code, case when cell.reason_code is null and trim(coalesce(cell.reason, '')) = '' then 1 else 0 end as unexplained")
            ->selectRaw('sum((substr(cell.end_time, 1, 2) - substr(cell.start_time, 1, 2)) * 60 + substr(cell.end_time, 4, 2) - substr(cell.start_time, 4, 2)) as minutes')
            ->get() as $row) {
            $total = &$totals[$row->instructor_id];
            $total ??= ['status' => $row->status, 'preferred' => 0, 'closed' => 0, 'unexplained' => 0, 'reasons' => []];
            $minutes = (int) $row->minutes;
            if ($row->mark === InstructorAvailabilityCell::UNAVAILABLE) {
                $reason = $row->reason_code ?? 'none';
                $total['closed'] += $minutes;
                $total['unexplained'] += $row->unexplained ? $minutes : 0;
                $total['reasons'][$reason] = ($total['reasons'][$reason] ?? 0) + $minutes;
            } elseif ($row->mark !== null) {
                $total['preferred'] += $minutes;
            }
            unset($total);
        }

        return $totals;
    }

    /**
     * How many of some teachers marked each span of the week.
     *
     * @param  list<string>|null  $departmentIds  the teachers' departments; null for every one
     * @return list<object{day: string, start: string, end: string, mark: string, teachers: int}>
     */
    public static function spans(string $termId, ?array $departmentIds): array
    {
        return self::marked($termId)
            ->join('instructors as teacher', 'teacher.id', '=', 'week.instructor_id')
            ->join('users as person', 'person.id', '=', 'teacher.user_id')
            ->where('person.is_active', true)
            ->when($departmentIds !== null, fn (Builder $query) => $query->whereIn('person.department_id', $departmentIds))
            ->whereNotNull('cell.status')
            ->groupBy('cell.day_value', 'cell.start_time', 'cell.end_time', 'cell.status')
            ->selectRaw('cell.day_value as day, cell.start_time as start, cell.end_time as end, cell.status as mark, count(*) as teachers')
            ->get()->all();
    }

    private static function marked(string $termId): Builder
    {
        return DB::table('instructor_availability_profiles as week')
            ->leftJoin('instructor_availability_cells as cell', 'cell.availability_profile_id', '=', 'week.id')
            ->where('week.semester_id', $termId);
    }
}
