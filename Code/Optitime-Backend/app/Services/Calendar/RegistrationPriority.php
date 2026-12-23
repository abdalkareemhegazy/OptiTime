<?php

namespace App\Services\Calendar;

use App\Enums\WindowType;
use App\Models\RegistrationPriorityGroup;
use App\Models\Semester;
use App\Models\SemesterWindow;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who registers when (plan: `PriorityGroupRule`, "your group's turn has not
 * come").
 *
 * A term's registration window is divided into groups, each with the moment
 * it opens. A student belongs to the first group, in order, whose conditions
 * they all meet:
 *
 *  - `expected_graduation` — the hours left in their programme are no more
 *    than `max_remaining_hours` (a term's load, 18 unless set otherwise);
 *  - `levels` — their year of study is one of these;
 *  - `min_completed_hours` — they have completed at least this many hours.
 *
 * A group with no conditions takes everyone still left. A student who fits no
 * group registers with the last one, so no one is shut out of the window by a
 * gap in the groups. Only students who register at all are counted: those in
 * regular study whose account is active.
 */
final class RegistrationPriority
{
    /** A term's load: a student this close to the end is expected to graduate. */
    public const DEFAULT_REMAINING_HOURS = 18;

    public const MAX_GROUPS = 20;

    /**
     * The conditions as they are kept: only the ones that say something.
     *
     * @param  array<string, mixed>  $criteria
     * @return array<string, mixed>
     */
    public static function normalize(array $criteria): array
    {
        $kept = [];
        if (! empty($criteria['expected_graduation'])) {
            $kept['expected_graduation'] = true;
            $kept['max_remaining_hours'] = (int) ($criteria['max_remaining_hours'] ?? self::DEFAULT_REMAINING_HOURS);
        }
        $levels = array_values(array_unique(array_map('intval', (array) ($criteria['levels'] ?? []))));
        sort($levels);
        if ($levels !== []) {
            $kept['levels'] = $levels;
        }
        if (isset($criteria['min_completed_hours']) && $criteria['min_completed_hours'] !== '' && (int) $criteria['min_completed_hours'] > 0) {
            $kept['min_completed_hours'] = (int) $criteria['min_completed_hours'];
        }

        return $kept;
    }

    /**
     * Every student who registers: their year, their hours and what their
     * programme asks for.
     *
     * @return Collection<int, object{user_id: string, year_level: int, completed_hours: int, total_hours: int|null}>
     */
    public function students(): Collection
    {
        return DB::table('students')
            ->join('users', 'users.id', '=', 'students.user_id')
            ->leftJoin('programs', 'programs.id', '=', 'students.program_id')
            ->where('students.study_status', 'regular')
            ->where('users.is_active', true)
            ->get([
                'students.user_id',
                'students.year_level',
                'students.completed_hours',
                'programs.total_credit_hours as total_hours',
            ])
            ->map(fn ($row) => (object) [
                'user_id' => (string) $row->user_id,
                'year_level' => (int) $row->year_level,
                'completed_hours' => (int) $row->completed_hours,
                'total_hours' => $row->total_hours !== null ? (int) $row->total_hours : null,
            ]);
    }

    /** @param  array<string, mixed>  $criteria */
    public static function matches(array $criteria, object $student): bool
    {
        if (! empty($criteria['expected_graduation'])) {
            $left = $student->total_hours === null ? null : $student->total_hours - $student->completed_hours;
            if ($left === null || $left > (int) ($criteria['max_remaining_hours'] ?? self::DEFAULT_REMAINING_HOURS)) {
                return false;
            }
        }
        if (! empty($criteria['levels']) && ! in_array($student->year_level, array_map('intval', $criteria['levels']), true)) {
            return false;
        }
        if (! empty($criteria['min_completed_hours']) && $student->completed_hours < (int) $criteria['min_completed_hours']) {
            return false;
        }

        return true;
    }

    /**
     * The index of the group a student belongs to, or null when none fits.
     *
     * @param  list<array<string, mixed>>  $criteria  each group's, in order
     */
    public static function place(array $criteria, object $student): ?int
    {
        foreach ($criteria as $i => $conditions) {
            if (self::matches($conditions, $student)) {
                return $i;
            }
        }

        return null;
    }

    /**
     * How many students fall in each group, how many in none, and how the
     * students spread over the years of study.
     *
     * @param  list<array<string, mixed>>  $criteria  each group's, in order
     * @return array{counts: list<int>, unmatched: int, eligible: int, levels: array<int, int>, graduating: int, max_level: int}
     */
    public function tally(array $criteria): array
    {
        $students = $this->students();
        $counts = array_fill(0, count($criteria), 0);
        $unmatched = 0;
        $levels = [];
        $graduating = 0;
        foreach ($students as $student) {
            $i = self::place($criteria, $student);
            $i === null ? $unmatched++ : $counts[$i]++;
            $levels[$student->year_level] = ($levels[$student->year_level] ?? 0) + 1;
            if (self::matches(['expected_graduation' => true], $student)) {
                $graduating++;
            }
        }
        ksort($levels);

        // The longest programme's years, so the groups can be offered for each.
        $maxLevel = (int) DB::table('programs')->where('is_active', true)->pluck('level_thresholds')
            ->map(fn ($thresholds) => count((array) json_decode((string) $thresholds, true)))
            ->max();

        return [
            'counts' => $counts,
            'unmatched' => $unmatched,
            'eligible' => $students->count(),
            'levels' => $levels,
            'graduating' => $graduating,
            'max_level' => max($maxLevel, $levels === [] ? 0 : max(array_keys($levels))),
        ];
    }

    /**
     * The term's registration windows that open anything, earliest first.
     *
     * @return Collection<int, SemesterWindow>
     */
    public function windows(Semester $semester): Collection
    {
        return SemesterWindow::query()
            ->where('semester_id', $semester->id)
            ->where('type', WindowType::Registration->value)
            ->where('is_active', true)
            ->orderBy('starts_at')
            ->get();
    }

    /**
     * When one student may begin registering in a term: their group's moment,
     * the last group's when none fits them, or the window's opening when the
     * term has no groups.
     *
     * @return array{group: RegistrationPriorityGroup|null, opens_at: CarbonInterface|null, window: SemesterWindow|null, staggered: bool}
     */
    public function turnOf(string $userId, Semester $semester, ?SemesterWindow $window = null): array
    {
        $window ??= $this->windows($semester)->first(fn (SemesterWindow $w) => $w->ends_at > now()) ?? $this->windows($semester)->last();
        $groups = RegistrationPriorityGroup::query()->where('semester_id', $semester->id)->orderBy('priority')->get();
        if ($groups->isEmpty()) {
            return ['group' => null, 'opens_at' => $window?->starts_at, 'window' => $window, 'staggered' => false];
        }

        $student = $this->students()->firstWhere('user_id', $userId);
        $i = $student ? self::place($groups->map(fn ($g) => (array) $g->criteria)->all(), $student) : null;
        $group = $i === null ? null : $groups[$i];

        return [
            'group' => $group,
            'opens_at' => ($group ?? $groups->last())->opens_at,
            'window' => $window,
            'staggered' => true,
        ];
    }
}
