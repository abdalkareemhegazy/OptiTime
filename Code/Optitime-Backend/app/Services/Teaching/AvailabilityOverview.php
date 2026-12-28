<?php

namespace App\Services\Teaching;

use App\Models\InstructorAvailabilityCell;
use App\Models\Semester;
use App\Models\User;
use App\Support\Access\Reach;
use App\Support\Teaching\AvailabilityTerms;
use App\Support\Teaching\AvailabilityTotals;
use App\Support\Teaching\AvailabilityWeek;
use App\Support\Teaching\TeachingLoads;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who has given their availability for a term, among the teachers the reader
 * follows; their weeks measured against what they teach; and when the teachers
 * are free between them.
 */
final class AvailabilityOverview
{
    /** @return array<string, mixed> */
    public function of(Semester $term, User $viewer): array
    {
        $rules = AvailabilityWeek::rules();
        $reach = Reach::departmentIds($viewer, 'instructor_availability.overview');
        $rows = $this->rows($term, $reach, AvailabilityWeek::weekMinutes($rules));
        $having = fn (string $status) => count(array_filter($rows, fn (array $row) => $row['status'] === $status));
        $flagged = fn (string $flag) => count(array_filter($rows, fn (array $row) => in_array($flag, $row['flags'], true)));

        return [
            'term' => AvailabilityTerms::present($term),
            'terms' => AvailabilityTerms::open()->map(fn (Semester $open) => AvailabilityTerms::present($open))->values()->all(),
            'counts' => [
                'teachers' => count($rows),
                'submitted' => $having('submitted'),
                'draft' => $having('draft'),
                'none' => $having('none'),
                'short' => $flagged('short'),
                'tight' => $flagged('tight'),
                'under_min' => $flagged('under_min'),
                'reminded' => count(array_filter($rows, fn (array $row) => $row['reminders']['count'] > 0)),
            ],
            'rows' => $rows,
            // Named once, for the rows to point at.
            'departments' => (object) DB::table('departments')->whereIn('id', array_unique(array_filter(array_column($rows, 'department_id'))))
                ->get(['id', 'name_ar', 'name_en'])->keyBy('id')->all(),
            'heat' => $this->heat($term, $reach, $rules) + ['teachers' => count($rows)],
            'reasons' => InstructorAvailabilityCell::REASONS,
            'can' => ['remind' => $viewer->canPermission('instructor_availability.remind')],
        ];
    }

    /**
     * Each teacher's line: where their week stands, how it measures against
     * what they teach, and what is worth a word.
     *
     * @param  list<string>|null  $departmentIds
     * @return list<array<string, mixed>>
     */
    private function rows(Semester $term, ?array $departmentIds, int $weekMinutes): array
    {
        $weeks = AvailabilityTotals::of($term->id);
        $loads = TeachingLoads::of(null, $term->id);
        $sent = $this->reminders($term);

        return DB::table('instructors as teacher')
            ->join('users as person', 'person.id', '=', 'teacher.user_id')
            ->leftJoin('instructor_availability_profiles as week', fn ($join) => $join->on('week.instructor_id', '=', 'teacher.id')->where('week.semester_id', $term->id))
            ->where('person.is_active', true)
            ->when($departmentIds !== null, fn ($query) => $query->whereIn('person.department_id', $departmentIds))
            ->orderBy('person.full_name')
            ->get([
                'teacher.id', 'person.full_name as name', 'person.name_en', 'person.email', 'person.avatar_url', 'person.employee_number', 'person.department_id',
                'teacher.min_work_hours_per_week', 'teacher.max_work_hours_per_week', 'week.submitted_at', 'week.updated_at', 'week.notes',
            ])
            ->map(function (object $teacher) use ($weeks, $loads, $sent, $weekMinutes) {
                $week = $weeks[$teacher->id] ?? ['status' => 'none', 'preferred' => 0, 'closed' => 0, 'unexplained' => 0, 'reasons' => []];
                $load = $loads[$teacher->id] ?? ['planned_sections' => 0, 'hours' => 0];
                $reminders = $sent[$teacher->id] ?? null;
                $open = max(0, $weekMinutes - $week['closed']);
                $least = (int) $teacher->min_work_hours_per_week;

                return [
                    'id' => $teacher->id,
                    'name' => $teacher->name,
                    'name_en' => $teacher->name_en ?? '',
                    'email' => $teacher->email,
                    'avatar_url' => $teacher->avatar_url,
                    'employee_number' => $teacher->employee_number,
                    'department_id' => $teacher->department_id,
                    'status' => $week['status'],
                    'submitted_at' => self::moment($teacher->submitted_at),
                    'updated_at' => self::moment($teacher->updated_at),
                    'has_notes' => trim($teacher->notes ?? '') !== '',
                    'week' => [
                        'minutes' => $weekMinutes,
                        'open_minutes' => $open,
                        'preferred_minutes' => $week['preferred'],
                        'closed_minutes' => $week['closed'],
                        'unexplained_minutes' => $week['unexplained'],
                    ],
                    'load' => [
                        'sections' => $load['planned_sections'],
                        'hours' => (int) $load['hours'],
                        'min_hours' => $least,
                        'max_hours' => (int) $teacher->max_work_hours_per_week,
                    ],
                    'reasons' => (object) $week['reasons'],
                    'flags' => self::flags($open / 60, (int) $load['hours'], $least, $week['unexplained']),
                    'reminders' => [
                        'count' => (int) ($reminders->count ?? 0),
                        'last_at' => self::moment($reminders->last_at ?? null),
                        'last_automatic' => (bool) ($reminders->last_automatic ?? false),
                    ],
                ];
            })
            ->all();
    }

    /**
     * short: fewer open hours than the hours they teach this term, so the
     * timetable cannot hold them; tight: less than half again as many;
     * under_min: fewer open hours than their agreed minimum.
     *
     * @return list<string>
     */
    private static function flags(float $openHours, int $teaches, int $least, int $unexplained): array
    {
        return array_keys(array_filter([
            'short' => $teaches > 0 && $openHours < $teaches,
            'tight' => $teaches > 0 && $openHours >= $teaches && $openHours < $teaches * 1.5,
            'under_min' => $least > 0 && $openHours < $least,
            'unexplained' => $unexplained > 0,
        ]));
    }

    /** @return Collection<string, object> how many reminders each teacher was sent, and the last of them */
    private function reminders(Semester $term): Collection
    {
        return DB::table('instructor_availability_reminders')->where('semester_id', $term->id)->orderBy('created_at')->get(['instructor_id', 'created_at', 'automatic'])
            ->groupBy('instructor_id')
            ->map(fn (Collection $sent) => (object) ['count' => $sent->count(), 'last_at' => $sent->last()->created_at, 'last_automatic' => $sent->last()->automatic]);
    }

    /**
     * For each step of the teaching week, how many closed it and how many prefer it.
     *
     * @param  list<string>|null  $departmentIds
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    private function heat(Semester $term, ?array $departmentIds, array $rules): array
    {
        $slots = AvailabilityWeek::slots($rules);
        $cells = [];
        foreach ($rules['study_days'] as $day) {
            foreach ($slots as [$from]) {
                $cells[$day][$from] = ['day' => $day, 'start' => AvailabilityWeek::clock($from), 'closed' => 0, 'preferred' => 0];
            }
        }
        foreach (AvailabilityTotals::spans($term->id, $departmentIds) as $span) {
            [$start, $end] = [AvailabilityWeek::minutes($span->start), AvailabilityWeek::minutes($span->end)];
            foreach (isset($cells[$span->day]) ? $slots : [] as [$from, $to]) {
                if ($start < $to && $end > $from) {
                    $cells[$span->day][$from][$span->mark === InstructorAvailabilityCell::UNAVAILABLE ? 'closed' : 'preferred'] += (int) $span->teachers;
                }
            }
        }

        return [
            'days' => $rules['study_days'],
            'slots' => array_map(fn (array $slot) => ['start' => AvailabilityWeek::clock($slot[0]), 'end' => AvailabilityWeek::clock($slot[1])], $slots),
            'cells' => array_merge(...array_map(array_values(...), array_values($cells))),
        ];
    }

    private static function moment(?string $at): ?string
    {
        return $at === null ? null : Carbon::parse($at)->toIso8601String();
    }
}
