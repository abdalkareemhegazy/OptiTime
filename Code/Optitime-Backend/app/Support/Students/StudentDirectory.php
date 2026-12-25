<?php

namespace App\Support\Students;

use App\Models\Student;
use App\Support\Database\ListPage;
use App\Support\Database\TableWatch;
use App\Support\Database\WordSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The student body, a page at a time, filtered, ordered and counted by the
 * database.
 *
 * Two numbers decide most of it. Whether a student can be placed on a
 * timetable: only a regular student with an open account, in a department and
 * inside the years of their degree. And how far through the degree they are:
 * their completed hours against their programme's, or their faculty's when
 * they are in none yet.
 */
final class StudentDirectory
{
    public const PLACEMENTS = ['all', 'ready', 'blocked', 'graduating', 'finished'];

    public const STANDINGS = ['all', 'regular', 'suspended', 'graduated', 'inactive'];

    public const RECORDS = ['all', 'local', 'international', 'incomplete'];

    public const SORTS = ['name', 'progress', 'behind', 'year', 'hours', 'number'];

    /** Asked for as a faculty: the students who are in none. */
    public const NO_FACULTY = 'none';

    /** Minutes the figures stand while nothing they count changes. */
    private const FIGURES_KEPT = 60;

    /** A student this far through the degree is about to finish it. */
    private const GRADUATING = 0.9;

    private const SEARCHED = [
        'account.full_name', 'account.name_en', 'account.email', 'students.university_number',
        'department.name_ar', 'department.name_en', 'faculty.name_ar', 'faculty.name_en',
    ];

    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return ListPage::rules() + [
            'q' => 'sometimes|nullable|string|max:100',
            'faculty' => 'sometimes|nullable|string|max:36',
            'department' => 'sometimes|nullable|uuid',
            'year' => 'sometimes|nullable|integer|min:1|max:20',
            'placement' => ['sometimes', Rule::in(self::PLACEMENTS)],
            'status' => ['sometimes', Rule::in(self::STANDINGS)],
            'record' => ['sometimes', Rule::in(self::RECORDS)],
            'sort' => ['sometimes', Rule::in(self::SORTS)],
        ];
    }

    /**
     * @param  array<string, mixed>  $ask  by the rules above
     * @param  callable(Collection): iterable<array<string, mixed>>  $present  the page's students, each with its account and programme
     * @return array<string, mixed>
     */
    public static function page(array $ask, callable $present): array
    {
        $faculty = $ask['faculty'] ?? null;
        $query = self::inFaculty(self::students(), $faculty);
        foreach (['placement', 'status', 'record'] as $filter) {
            $condition = self::conditions()[$ask[$filter] ?? 'all'] ?? null;
            if ($condition !== null) {
                $query->whereRaw('('.$condition.')');
            }
        }
        $query->when($ask['department'] ?? null, fn (Builder $q, string $id) => $q->where('account.department_id', $id));
        $query->when($ask['year'] ?? null, fn (Builder $q, int|string $year) => $q->where('students.year_level', (int) $year));
        WordSearch::in($query, $ask['q'] ?? null, self::SEARCHED);
        self::inOrder($query, $ask['sort'] ?? 'name');
        $query->select('students.*')->with(['user', 'program']);

        return ListPage::of($query, $ask, $present)
            + app(TableWatch::class)->kept("students.figures.{$faculty}", self::FIGURES_KEPT, fn () => self::figures($faculty));
    }

    /**
     * What the filters offer and the page says of itself, whatever page of it
     * is being read.
     *
     * @return array<string, mixed>
     */
    private static function figures(?string $faculty): array
    {
        $departments = self::departments();

        return [
            'totals' => self::totals($faculty),
            'years' => Student::query()->where('year_level', '>', 0)->distinct()->orderBy('year_level')->pluck('year_level')->all(),
            'departments' => $departments
                ->whereNotNull('id')
                ->when(filled($faculty), fn (Collection $held) => $held->where('faculty_id', $faculty))
                ->values()
                ->all(),
            'faculties' => $departments->groupBy('faculty_id')->map(fn (Collection $held, string $id) => [
                'id' => $id ?: null,
                'count' => $held->sum('count'),
                'inactive' => $held->sum('inactive'),
            ])->values()->all(),
        ];
    }

    private static function students(): Builder
    {
        return Student::query()
            ->join('users as account', 'account.id', '=', 'students.user_id')
            ->leftJoin('departments as department', 'department.id', '=', 'account.department_id')
            ->leftJoin('faculties as faculty', 'faculty.id', '=', 'department.faculty_id')
            ->leftJoin('programs as program', 'program.id', '=', 'students.program_id');
    }

    private static function inFaculty(Builder $query, ?string $faculty): Builder
    {
        return match (true) {
            blank($faculty) => $query,
            $faculty === self::NO_FACULTY => $query->whereNull('department.faculty_id'),
            default => $query->where('department.faculty_id', $faculty),
        };
    }

    private static function inOrder(Builder $query, string $sort): void
    {
        match ($sort) {
            'progress' => $query->orderByRaw(self::progress().' desc'),
            'behind' => $query->orderByRaw(self::progress().' asc'),
            'year' => $query->orderByDesc('students.year_level'),
            'hours' => $query->orderByDesc('students.completed_hours'),
            'number' => $query->orderByRaw('length(students.university_number)')->orderBy('students.university_number'),
            default => null,
        };
        // Both from the account, which is indexed by name: a page reads its own rows only.
        $query->orderBy('account.full_name')->orderBy('account.id');
    }

    /** The hours that graduate a student; 0 when nothing says. */
    private static function hours(): string
    {
        return '(case when program.id is null then coalesce(faculty.graduation_hours, 0) else coalesce(program.total_credit_hours, 0) end)';
    }

    /** The years of a student's degree; 0 when nothing says. */
    private static function years(): string
    {
        $length = DB::connection()->getDriverName() === 'sqlite' ? 'json_array_length' : 'json_length';

        return "(case when program.id is null then coalesce(faculty.studying_level, 0)
            else coalesce(nullif({$length}(program.level_thresholds), 0), (program.duration_semesters + program.duration_semesters % 2) / 2, 0) end)";
    }

    /** How far through the degree, from 0 to 1; 0 when the degree has no hours to measure against. */
    private static function progress(): string
    {
        $hours = self::hours();

        return "(case when {$hours} <= 0 then 0 when students.completed_hours >= {$hours} then 1 else students.completed_hours * 1.0 / {$hours} end)";
    }

    /**
     * What each filter means, as the database reads it.
     *
     * @return array<string, string>
     */
    private static function conditions(): array
    {
        $hours = self::hours();
        $years = self::years();
        $studying = "students.study_status = 'regular' and account.is_active = 1";
        $past = "({$years} > 0 and students.year_level > {$years})";
        $essential = array_map(
            fn (string $field) => ($field === 'phone' ? 'account.' : 'students.').$field,
            StudentDetails::ESSENTIAL,
        );

        return [
            'ready' => "{$studying} and account.department_id is not null and not {$past}",
            'blocked' => "{$studying} and (account.department_id is null or {$past})",
            'graduating' => "students.study_status = 'regular' and {$hours} > 0 and students.completed_hours >= ".self::GRADUATING." * {$hours}",
            'finished' => "students.study_status <> 'graduated' and {$hours} > 0 and students.completed_hours >= {$hours}",
            'regular' => "students.study_status = 'regular'",
            'suspended' => "students.study_status = 'suspended'",
            'graduated' => "students.study_status = 'graduated'",
            'inactive' => 'account.is_active = 0',
            'local' => "students.residency = 'local'",
            'international' => "students.residency = 'international'",
            'incomplete' => implode(' or ', array_map(fn (string $column) => "{$column} is null or {$column} = ''", $essential)),
        ];
    }

    /**
     * A faculty's students in figures, or the whole body's.
     *
     * @return array<string, int>
     */
    private static function totals(?string $faculty): array
    {
        $counted = array_intersect_key(self::conditions(), array_flip([
            'regular', 'ready', 'blocked', 'graduating', 'finished', 'local', 'international', 'incomplete',
        ]));
        $hours = self::hours();
        $row = self::inFaculty(self::students(), $faculty)->toBase()->selectRaw(implode(', ', [
            'count(*) as everyone',
            'avg(case when '.$hours.' > 0 then '.self::progress().' end) as progress',
            ...array_map(fn (string $name, string $condition) => "sum(case when {$condition} then 1 else 0 end) as {$name}", array_keys($counted), $counted),
        ]))->first();

        return [
            'all' => (int) $row->everyone,
            'average_progress' => (int) round(100 * (float) $row->progress),
        ] + array_map(fn (string $name) => (int) $row->{$name}, array_combine(array_keys($counted), array_keys($counted)));
    }

    /**
     * The departments students are in, the fullest first, and beside them the
     * students who are in none.
     *
     * @return Collection<int, array{id: ?string, faculty_id: ?string, count: int, inactive: int}>
     */
    private static function departments(): Collection
    {
        return self::students()
            ->toBase()
            ->groupBy('account.department_id', 'department.faculty_id')
            ->orderByDesc('held')
            ->get([
                'account.department_id as id', 'department.faculty_id',
                DB::raw('count(*) as held'), DB::raw('sum(case when account.is_active = 0 then 1 else 0 end) as inactive'),
            ])
            ->map(fn (object $row) => [
                'id' => $row->id,
                'faculty_id' => $row->faculty_id,
                'count' => (int) $row->held,
                'inactive' => (int) $row->inactive,
            ]);
    }
}
