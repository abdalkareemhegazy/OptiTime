<?php

namespace App\Services\Scheduling;

use App\Models\ClassSession;
use App\Models\Department;
use App\Models\Instructor;
use App\Models\InstructorAvailabilityCell;
use App\Models\InstructorAvailabilityProfile;
use App\Models\InstructorQualifiedCourse;
use App\Models\LeaveRequest;
use App\Models\LectureRequest;
use App\Models\Substitution;
use App\Support\Scheduling\WeekPattern;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The teachers who could stand in for a lecture on its date (the plan's
 * `SubstituteFinder`, Phase 6, step 9, part 3), best first.
 *
 * A teacher teaching another lecture then, away that day (on leave, or excused
 * from one of their own lectures by an apology), or who said they cannot
 * teach then (their week for the term) is left out and counted.
 * Everyone else is scored out of 100, with the reasons behind the score:
 *
 * - fit (35): can teach the course, and this part of it (theory, lab), and
 *   how much they like to (their preference, 1 to 5);
 * - their week (20): a time they prefer, one they gave as free, or no week given;
 * - place (15): the course's department, else its faculty;
 * - the day (15): already teaching that day, next to this lecture, in its building;
 * - load (10): the week's teaching with this lecture still within their limit;
 * - fairness (5): how few lectures they have stood in for this term.
 *
 * The colleague the teacher on leave suggested gets ten more.
 */
final class SubstituteFinder
{
    /** Minutes between two lectures for them to count as next to each other. */
    private const NEXT_TO = 60;

    /** How many of the best are marked as the ones to look at first. */
    private const BEST = 5;

    /**
     * @return array{candidates: list<array<string, mixed>>, left_out: array{busy: int, on_leave: int, unavailable: int}, total: int}
     */
    public function candidates(ClassSession $sitting, int $limit = 15, ?string $suggestedId = null): array
    {
        $context = $this->context($sitting);
        $pool = Instructor::query()
            ->join('users', 'users.id', '=', 'instructors.user_id')
            ->where('users.is_active', true)
            ->whereNotIn('instructors.id', array_values(array_filter([$context['planned'], $context['current']])))
            ->get(['instructors.id', 'instructors.user_id', 'instructors.max_work_hours_per_week', 'users.full_name', 'users.name_en', 'users.department_id']);
        if ($pool->isEmpty()) {
            return ['candidates' => [], 'left_out' => ['busy' => 0, 'on_leave' => 0, 'unavailable' => 0], 'total' => 0];
        }
        $ids = $pool->pluck('id')->map(fn ($id) => (string) $id)->all();

        $busy = $this->busy($ids, $context, (string) $sitting->id);
        $onLeave = $this->onLeave($ids, $context['date']);
        $week = $this->weeks($ids, $context);
        $leftOut = ['busy' => 0, 'on_leave' => 0, 'unavailable' => 0];
        $open = [];
        foreach ($ids as $id) {
            if (isset($busy[$id])) {
                $leftOut['busy']++;
            } elseif (isset($onLeave[$id])) {
                $leftOut['on_leave']++;
            } elseif (($week[$id] ?? null) === 'unavailable') {
                $leftOut['unavailable']++;
            } else {
                $open[] = $id;
            }
        }

        $fit = $this->fit($open, $context);
        $day = $this->day($open, $context);
        $load = $this->load($open, $context);
        $stoodIn = $this->stoodIn($open, $context);
        $proposedElsewhere = $this->proposedElsewhere($open, $context, (string) $sitting->id);
        $faculties = $this->facultiesOf($pool->pluck('department_id')->filter()->unique()->values()->all());

        $out = [];
        foreach ($pool->whereIn('id', $open) as $teacher) {
            $id = (string) $teacher->id;
            $reasons = [];
            $warnings = [];
            $points = ['fit' => 0, 'week' => 0, 'place' => 0, 'day' => 0, 'load' => 0, 'fair' => 0, 'suggested' => 0];

            $qualified = $fit[$id] ?? null;
            if ($qualified !== null && $qualified['component']) {
                $points['fit'] = 25 + 2 * max(0, min(5, (int) $qualified['preference']));
                $reasons[] = ['code' => 'qualified', 'preference' => $qualified['preference']];
            } elseif ($qualified !== null) {
                $points['fit'] = 15;
                $reasons[] = ['code' => 'qualified_other_part'];
            } else {
                $warnings[] = ['code' => 'not_qualified'];
            }

            $state = $week[$id] ?? 'unknown';
            $points['week'] = match ($state) {
                'preferred' => 20,
                'available' => 15,
                default => 8,
            };
            $reasons[] = ['code' => match ($state) {
                'preferred' => 'prefers_time',
                'available' => 'free_time',
                default => 'no_week_given',
            }];

            $department = $teacher->department_id === null ? null : (string) $teacher->department_id;
            if ($department !== null && $department === $context['department']) {
                $points['place'] = 15;
                $reasons[] = ['code' => 'same_department'];
            } elseif ($department !== null && $context['faculty'] !== null && ($faculties[$department] ?? null) === $context['faculty']) {
                $points['place'] = 8;
                $reasons[] = ['code' => 'same_faculty'];
            }

            $theirs = $day[$id] ?? null;
            if ($theirs !== null) {
                $points['day'] = 8;
                $reasons[] = ['code' => 'teaches_that_day', 'count' => $theirs['count']];
                if ($theirs['next_to']) {
                    $points['day'] += 4;
                    $reasons[] = ['code' => 'next_to'];
                }
                if ($theirs['same_building']) {
                    $points['day'] += 3;
                    $reasons[] = ['code' => 'same_building'];
                }
            }

            $minutes = ($load[$id] ?? 0) + $context['minutes'];
            $max = (int) ($teacher->max_work_hours_per_week ?? 0);
            $hours = round($minutes / 60, 1);
            if ($max > 0 && $minutes <= $max * 60) {
                $points['load'] = 10;
                $reasons[] = ['code' => 'within_load', 'hours' => $hours, 'max' => $max];
            } elseif ($max > 0) {
                $warnings[] = ['code' => 'over_load', 'hours' => $hours, 'max' => $max];
            } else {
                $points['load'] = 6;
            }

            $times = $stoodIn[$id] ?? 0;
            $points['fair'] = match (true) {
                $times === 0 => 5,
                $times === 1 => 3,
                $times === 2 => 1,
                default => 0,
            };
            if ($times > 0) {
                $reasons[] = ['code' => 'stood_in', 'count' => $times];
            }

            if ($suggestedId !== null && $suggestedId === $id) {
                $points['suggested'] = 10;
                $reasons[] = ['code' => 'suggested'];
            }
            if (isset($proposedElsewhere[$id])) {
                $warnings[] = ['code' => 'proposed_elsewhere'] + $proposedElsewhere[$id];
            }

            $out[] = [
                'instructor' => [
                    'id' => $id,
                    'name' => (string) $teacher->full_name,
                    'name_en' => $teacher->name_en,
                    'department_id' => $department,
                ],
                'score' => min(100, array_sum($points)),
                'points' => $points,
                'qualified' => $qualified !== null,
                'preference' => $qualified['preference'] ?? null,
                'week_hours' => $hours,
                'max_hours' => $max > 0 ? $max : null,
                'reasons' => $reasons,
                'warnings' => $warnings,
            ];
        }

        usort($out, fn (array $a, array $b) => [$b['score'], $b['qualified'], $a['instructor']['name']]
            <=> [$a['score'], $a['qualified'], $b['instructor']['name']]);
        $best = 0;
        foreach ($out as &$candidate) {
            $candidate['best'] = $candidate['qualified'] && $best < self::BEST;
            if ($candidate['best']) {
                $best++;
            }
        }
        unset($candidate);

        return ['candidates' => array_slice($out, 0, $limit), 'left_out' => $leftOut, 'total' => count($out)];
    }

    /**
     * What stands in the way of one teacher standing in (problems), and what
     * is worth knowing (warnings).
     *
     * @return array{problems: list<array<string, mixed>>, warnings: list<array<string, mixed>>}
     */
    public function check(ClassSession $sitting, Instructor $teacher): array
    {
        $context = $this->context($sitting);
        $id = (string) $teacher->id;
        $problems = [];
        $warnings = [];
        if ($id === $context['planned']) {
            $problems[] = ['code' => 'same_teacher'];

            return ['problems' => $problems, 'warnings' => $warnings];
        }
        if (! (bool) DB::table('users')->where('id', $teacher->user_id)->value('is_active')) {
            $problems[] = ['code' => 'inactive'];
        }
        $busy = $this->busy([$id], $context, (string) $sitting->id);
        if (isset($busy[$id])) {
            $problems[] = ['code' => 'busy'] + $busy[$id];
        }
        if (isset($this->onLeave([$id], $context['date'])[$id])) {
            $problems[] = ['code' => 'on_leave'];
        }
        if (($this->weeks([$id], $context)[$id] ?? null) === 'unavailable') {
            $problems[] = ['code' => 'unavailable_time'];
        }
        if (! isset($this->fit([$id], $context)[$id])) {
            $warnings[] = ['code' => 'not_qualified'];
        }
        $max = (int) ($teacher->max_work_hours_per_week ?? 0);
        $minutes = ($this->load([$id], $context)[$id] ?? 0) + $context['minutes'];
        if ($max > 0 && $minutes > $max * 60) {
            $warnings[] = ['code' => 'over_load', 'hours' => round($minutes / 60, 1), 'max' => $max];
        }

        return ['problems' => $problems, 'warnings' => $warnings];
    }

    /* ---- What the scoring reads ---------------------------------------------------------------- */

    /** @return array<string, mixed> */
    private function context(ClassSession $sitting): array
    {
        $sitting->loadMissing(['offering:id,course_id', 'section:id,component', 'room:id,building_id']);
        $department = $sitting->department_id === null ? null : (string) $sitting->department_id;
        $start = substr((string) $sitting->start_time, 0, 5);
        $end = substr((string) $sitting->end_time, 0, 5);

        return [
            'date' => $sitting->date->toDateString(),
            'weekday' => strtolower($sitting->date->format('D')),
            'start' => $start,
            'end' => $end,
            'minutes' => max(0, self::minutes($end) - self::minutes($start)),
            'term' => (string) $sitting->semester_id,
            'course' => $sitting->offering?->course_id === null ? null : (string) $sitting->offering->course_id,
            'component' => $sitting->section?->component === 'lab' ? 'lab' : 'theory',
            'department' => $department,
            'faculty' => $department === null ? null : (Department::query()->whereKey($department)->value('faculty_id') ?: null),
            'building' => $sitting->room?->building_id === null ? null : (string) $sitting->room->building_id,
            'planned' => (string) ($sitting->planned_instructor_id ?? $sitting->instructor_id ?? ''),
            'current' => $sitting->instructor_id === null ? null : (string) $sitting->instructor_id,
        ];
    }

    /**
     * Teaching another lecture that overlaps: the course and its time, by teacher.
     *
     * @param  list<string>  $ids
     * @return array<string, array{course: string, start: string, end: string}>
     */
    private function busy(array $ids, array $context, string $except): array
    {
        $out = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            $rows = DB::table('class_sessions')
                ->leftJoin('course_offerings', 'course_offerings.id', '=', 'class_sessions.course_offering_id')
                ->leftJoin('courses', 'courses.id', '=', 'course_offerings.course_id')
                ->whereIn('class_sessions.instructor_id', $chunk)
                ->where('class_sessions.date', $context['date'])
                ->where('class_sessions.status', ClassSession::SCHEDULED)
                ->where('class_sessions.id', '!=', $except)
                ->where('class_sessions.start_time', '<', $context['end'].':00')
                ->where('class_sessions.end_time', '>', $context['start'].':00')
                ->get(['class_sessions.instructor_id', 'class_sessions.start_time', 'class_sessions.end_time', 'courses.code']);
            foreach ($rows as $row) {
                $out[(string) $row->instructor_id] ??= [
                    'course' => (string) ($row->code ?? ''),
                    'start' => substr((string) $row->start_time, 0, 5),
                    'end' => substr((string) $row->end_time, 0, 5),
                ];
            }
        }

        return $out;
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, true>
     */
    private function onLeave(array $ids, string $date): array
    {
        $out = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach (LeaveRequest::query()->approvedOn($date)->whereIn('instructor_id', $chunk)->pluck('instructor_id') as $id) {
                $out[(string) $id] = true;
            }
            // Excused from a lecture that day (an apology waiting, called off or
            // covered): an ill teacher is not asked to stand in at another hour.
            foreach (LectureRequest::query()
                ->where('request_type', 'apology')
                ->whereIn('status', LectureRequest::AWAY)
                ->whereDate('requested_date', $date)
                ->whereIn('instructor_id', $chunk)
                ->pluck('instructor_id') as $id) {
                $out[(string) $id] = true;
            }
        }

        return $out;
    }

    /**
     * Each teacher's word on the lecture's time, from their week for the term:
     * preferred, available (a week given without saying no then), unavailable,
     * or unknown (no week given).
     *
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    private function weeks(array $ids, array $context): array
    {
        $out = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            $profiles = InstructorAvailabilityProfile::query()
                ->where('semester_id', $context['term'])
                ->whereIn('instructor_id', $chunk)
                ->get(['id', 'instructor_id']);
            if ($profiles->isEmpty()) {
                continue;
            }
            $teacherOf = $profiles->mapWithKeys(fn ($p) => [(string) $p->id => (string) $p->instructor_id]);
            foreach ($profiles as $profile) {
                $out[(string) $profile->instructor_id] = 'available';
            }
            $cells = InstructorAvailabilityCell::query()
                ->whereIn('availability_profile_id', $teacherOf->keys()->all())
                ->where('day_value', $context['weekday'])
                ->where('start_time', '<', $context['end'].':00')
                ->where('end_time', '>', $context['start'].':00')
                ->get(['availability_profile_id', 'status']);
            foreach ($cells as $cell) {
                $teacher = $teacherOf[(string) $cell->availability_profile_id] ?? null;
                if ($teacher === null) {
                    continue;
                }
                // Saying no to any part of the time outweighs preferring another part of it.
                if ($cell->status === 'unavailable') {
                    $out[$teacher] = 'unavailable';
                } elseif ($cell->status === 'preferred' && $out[$teacher] !== 'unavailable') {
                    $out[$teacher] = 'preferred';
                }
            }
        }

        return $out;
    }

    /**
     * Who can teach the course: whether this part of it, and their preference.
     *
     * @param  list<string>  $ids
     * @return array<string, array{component: bool, preference: int}>
     */
    private function fit(array $ids, array $context): array
    {
        if ($context['course'] === null || $ids === []) {
            return [];
        }
        $out = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach (InstructorQualifiedCourse::query()
                ->where('course_id', $context['course'])
                ->whereIn('instructor_id', $chunk)
                ->get(['instructor_id', 'components', 'preference']) as $row) {
                $components = is_array($row->components) && $row->components !== [] ? $row->components : Instructor::COMPONENTS;
                $out[(string) $row->instructor_id] = [
                    'component' => in_array($context['component'], $components, true),
                    'preference' => (int) ($row->preference ?? 3),
                ];
            }
        }

        return $out;
    }

    /**
     * Their other lectures that day: how many, whether one is next to this
     * one, and whether one is in its building.
     *
     * @param  list<string>  $ids
     * @return array<string, array{count: int, next_to: bool, same_building: bool}>
     */
    private function day(array $ids, array $context): array
    {
        $out = [];
        $start = self::minutes($context['start']);
        $end = self::minutes($context['end']);
        foreach (array_chunk($ids, 1000) as $chunk) {
            $rows = DB::table('class_sessions')
                ->leftJoin('rooms', 'rooms.id', '=', 'class_sessions.room_id')
                ->whereIn('class_sessions.instructor_id', $chunk)
                ->where('class_sessions.date', $context['date'])
                ->where('class_sessions.status', ClassSession::SCHEDULED)
                ->get(['class_sessions.instructor_id', 'class_sessions.start_time', 'class_sessions.end_time', 'rooms.building_id']);
            foreach ($rows as $row) {
                $id = (string) $row->instructor_id;
                $out[$id] ??= ['count' => 0, 'next_to' => false, 'same_building' => false];
                $out[$id]['count']++;
                $theirStart = self::minutes(substr((string) $row->start_time, 0, 5));
                $theirEnd = self::minutes(substr((string) $row->end_time, 0, 5));
                if (($theirEnd <= $start && $start - $theirEnd <= self::NEXT_TO) || ($theirStart >= $end && $theirStart - $end <= self::NEXT_TO)) {
                    $out[$id]['next_to'] = true;
                }
                if ($context['building'] !== null && (string) $row->building_id === $context['building']) {
                    $out[$id]['same_building'] = true;
                }
            }
        }

        return $out;
    }

    /**
     * Minutes each teaches in the lecture's teaching week, from the sittings held.
     *
     * @param  list<string>  $ids
     * @return array<string, int>
     */
    private function load(array $ids, array $context): array
    {
        $out = [];
        // Its days rather than its number: a teacher's dates are what the sittings are indexed by.
        $week = WeekPattern::weekStart(CarbonImmutable::parse($context['date']));
        foreach (array_chunk($ids, 1000) as $chunk) {
            $rows = DB::table('class_sessions')
                ->whereBetween('date', [$week->toDateString(), $week->addDays(6)->toDateString()])
                ->where('status', ClassSession::SCHEDULED)
                ->whereIn('instructor_id', $chunk)
                ->get(['instructor_id', 'start_time', 'end_time']);
            foreach ($rows as $row) {
                $id = (string) $row->instructor_id;
                $out[$id] = ($out[$id] ?? 0)
                    + max(0, self::minutes(substr((string) $row->end_time, 0, 5)) - self::minutes(substr((string) $row->start_time, 0, 5)));
            }
        }

        return $out;
    }

    /**
     * The lectures each has stood in for this term, confirmed.
     *
     * @param  list<string>  $ids
     * @return array<string, int>
     */
    private function stoodIn(array $ids, array $context): array
    {
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach (Substitution::query()
                ->join('class_sessions', 'class_sessions.id', '=', 'substitutions.class_session_id')
                ->where('substitutions.status', Substitution::CONFIRMED)
                ->where('class_sessions.semester_id', $context['term'])
                ->whereIn('substitutions.substitute_instructor_id', $chunk)
                ->selectRaw('substitutions.substitute_instructor_id as teacher, count(*) as n')
                ->groupBy('substitutions.substitute_instructor_id')
                ->get() as $row) {
                $out[(string) $row->teacher] = (int) $row->n;
            }
        }

        return $out;
    }

    /**
     * Proposed already, not yet confirmed, for another lecture at an
     * overlapping time: the course and its time.
     *
     * @param  list<string>  $ids
     * @return array<string, array{course: string, start: string, end: string}>
     */
    private function proposedElsewhere(array $ids, array $context, string $except): array
    {
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            $rows = Substitution::query()
                ->join('class_sessions', 'class_sessions.id', '=', 'substitutions.class_session_id')
                ->leftJoin('course_offerings', 'course_offerings.id', '=', 'class_sessions.course_offering_id')
                ->leftJoin('courses', 'courses.id', '=', 'course_offerings.course_id')
                ->where('substitutions.status', Substitution::PROPOSED)
                ->whereIn('substitutions.substitute_instructor_id', $chunk)
                ->where('class_sessions.id', '!=', $except)
                ->where('class_sessions.date', $context['date'])
                ->where('class_sessions.start_time', '<', $context['end'].':00')
                ->where('class_sessions.end_time', '>', $context['start'].':00')
                ->get(['substitutions.substitute_instructor_id as teacher', 'class_sessions.start_time', 'class_sessions.end_time', 'courses.code']);
            foreach ($rows as $row) {
                $out[(string) $row->teacher] ??= [
                    'course' => (string) ($row->code ?? ''),
                    'start' => substr((string) $row->start_time, 0, 5),
                    'end' => substr((string) $row->end_time, 0, 5),
                ];
            }
        }

        return $out;
    }

    /**
     * @param  list<string>  $departmentIds
     * @return array<string, string> faculty by department
     */
    private function facultiesOf(array $departmentIds): array
    {
        if ($departmentIds === []) {
            return [];
        }

        return Department::query()->whereIn('id', $departmentIds)->pluck('faculty_id', 'id')
            ->mapWithKeys(fn ($faculty, $id) => [(string) $id => (string) $faculty])->all();
    }

    private static function minutes(string $time): int
    {
        [$h, $m] = array_pad(explode(':', $time), 2, '0');

        return (int) $h * 60 + (int) $m;
    }
}
