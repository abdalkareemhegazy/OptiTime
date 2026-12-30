<?php

namespace App\Services\Scheduling;

use App\Models\ClassSession;
use App\Models\Substitution;
use App\Support\Database\Names;
use App\Support\Database\TableWatch;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Dated sittings as the screens read them: where and when each is held, its
 * number in its section's term, what changed it and from what, who stands in
 * for its teacher, the sittings it stands in for or that stand in for it, and
 * its syllabus' topic for the week.
 */
final class SittingsView
{
    /** How many sittings each section of a term has is counted again at least this often, in minutes. */
    private const COUNTS_KEPT = 720;

    /** What changed a sitting, where it has a reference a person can look up. */
    private const REFERENCED = ['room_problem' => 'maintenance_logs', 'resource_request' => 'resource_requests'];

    public function __construct(private readonly TableWatch $watch) {}

    /** @return array<string, mixed> */
    public function one(string $id): array
    {
        return $this->list(fn (Builder $sittings) => $sittings->where('id', $id))[0];
    }

    /**
     * @param  Closure(Builder): mixed  $which  narrows the sittings
     * @return list<array<string, mixed>> in the order they are held
     */
    public function list(Closure $which): array
    {
        $sittings = DB::table('class_sessions')->tap($which)->orderBy('date')->orderBy('start_time')->orderBy('end_time')->get();
        if ($sittings->isEmpty()) {
            return [];
        }
        $courseOf = DB::table('course_offerings')->whereIn('id', $sittings->pluck('course_offering_id')->filter()->unique()->values())->pluck('course_id', 'id');
        $courses = Names::of('courses', $courseOf);
        $sections = Names::of('course_sections', $sittings->pluck('section_id'), ['section_name as name', 'section_number as number', 'component']);
        $standing = $this->standing($sittings);
        $teachers = Names::ofTeachers($sittings->pluck('instructor_id')->concat($sittings->pluck('planned_instructor_id'))->concat($standing->pluck('substitute_instructor_id')));
        $linked = $this->linked($sittings);
        $rooms = Names::of('rooms', $sittings->pluck('room_id')->concat($sittings->pluck('planned_room_id'))->concat($linked->pluck('room_id')), ['code', 'name_ar', 'name_en', 'building_id']);
        $linked = $linked->map(fn (object $sitting) => self::brief($sitting, $rooms));
        $standIns = $linked->whereNotNull('original_session_id')->groupBy('original_session_id');
        $topics = $this->topics($courseOf, $sittings);
        $references = $this->references($sittings);
        $held = $this->held($sittings->pluck('semester_id')->unique());

        return $sittings->map(function (object $sitting) use ($courseOf, $courses, $sections, $standing, $teachers, $rooms, $linked, $standIns, $topics, $references, $held) {
            $course = $courses[$courseOf[$sitting->course_offering_id] ?? ''] ?? null;
            $section = $sections[$sitting->section_id] ?? null;
            $substitution = $standing[$sitting->id] ?? null;
            $part = ($section->component ?? null) === 'lab' ? 'lab' : 'theory';

            return [
                'id' => $sitting->id,
                'date' => substr($sitting->date, 0, 10),
                'weekday' => strtolower(Carbon::parse($sitting->date)->format('D')),
                'start' => substr($sitting->start_time, 0, 5),
                'end' => substr($sitting->end_time, 0, 5),
                'week_no' => (int) $sitting->week_no,
                'sitting_no' => $sitting->sitting_no,
                'of' => $held[$sitting->section_id] ?? null,
                'kind' => $sitting->kind,
                'status' => $sitting->status,
                'change' => $sitting->change_source === null ? null : [
                    'source' => $sitting->change_source,
                    'reference' => $references[$sitting->change_ref] ?? null,
                ],
                'lecture_id' => $sitting->schedule_session_id,
                'department_id' => $sitting->department_id,
                'course' => $course,
                'section' => $section,
                'teacher' => $teachers[$sitting->instructor_id] ?? null,
                // The teacher it was planned with, when a substitute teaches it.
                'planned_teacher' => $sitting->planned_instructor_id !== $sitting->instructor_id ? ($teachers[$sitting->planned_instructor_id] ?? null) : null,
                'room' => $rooms[$sitting->room_id] ?? null,
                'planned_room' => $sitting->room_id !== null && $sitting->room_id !== $sitting->planned_room_id ? ($rooms[$sitting->planned_room_id] ?? null) : null,
                'topic' => $course === null ? null : ($topics["{$course->id}|{$part}|{$sitting->week_no}"] ?? null),
                // Someone standing in for its teacher, or being arranged to.
                'substitution' => $substitution === null ? null : [
                    'id' => $substitution->id,
                    'state' => $substitution->state(),
                    'substitute' => $teachers[$substitution->substitute_instructor_id] ?? null,
                    'leave_id' => $substitution->leave_request_id,
                ],
                // The sitting it stands in for (a make-up, one moved here), and those standing in for it.
                'original' => $linked[$sitting->original_session_id] ?? null,
                'moved_to' => $standIns->get($sitting->id)?->firstWhere('kind', ClassSession::MOVED),
                'makeups' => $standIns->get($sitting->id)?->where('kind', ClassSession::MAKEUP)->values()->all() ?? [],
            ];
        })->all();
    }

    /**
     * @param  Collection<int, object>  $sittings
     * @return Collection<string, Substitution> the substitution standing for each, by sitting
     */
    private function standing(Collection $sittings): Collection
    {
        return Substitution::query()->standing()->whereIn('class_session_id', $sittings->pluck('id'))
            ->get(['id', 'class_session_id', 'status', 'substitute_instructor_id', 'leave_request_id'])
            ->keyBy('class_session_id');
    }

    /**
     * The sittings linked to some: those they stand in for, and those standing in for them.
     *
     * @param  Collection<int, object>  $sittings
     * @return Collection<string, object> by id, in the order they are held
     */
    private function linked(Collection $sittings): Collection
    {
        $originals = $sittings->pluck('original_session_id')->filter()->unique()->values();
        $changed = $sittings->filter(fn (object $sitting) => $sitting->kind === ClassSession::REGULAR && $sitting->status !== ClassSession::SCHEDULED)->pluck('id');

        return $originals->isEmpty() && $changed->isEmpty() ? collect() : DB::table('class_sessions')
            ->whereIn('id', $originals)->orWhereIn('original_session_id', $changed)
            ->orderBy('date')->orderBy('start_time')
            ->get(['id', 'kind', 'status', 'date', 'start_time', 'end_time', 'room_id', 'original_session_id'])
            ->keyBy('id');
    }

    /**
     * @param  array<string, object>  $rooms
     * @return array<string, mixed>
     */
    private static function brief(object $sitting, array $rooms): array
    {
        return [
            'id' => $sitting->id,
            'kind' => $sitting->kind,
            'status' => $sitting->status,
            'date' => substr($sitting->date, 0, 10),
            'start' => substr($sitting->start_time, 0, 5),
            'end' => substr($sitting->end_time, 0, 5),
            'room' => $rooms[$sitting->room_id] ?? null,
            'original_session_id' => $sitting->original_session_id,
        ];
    }

    /**
     * The syllabus' topic for each course, part and week the sittings fall in.
     *
     * @param  Collection<string, string>  $courseIds
     * @param  Collection<int, object>  $sittings
     * @return array<string, array{title_ar: ?string, title_en: ?string}>
     */
    private function topics(Collection $courseIds, Collection $sittings): array
    {
        $topics = [];
        foreach (DB::table('course_topics')->whereIn('course_id', $courseIds->unique()->values())->whereIn('week_no', $sittings->pluck('week_no')->unique()->values())
            ->orderBy('sort')->get(['course_id', 'component', 'week_no', 'title_ar', 'title_en']) as $topic) {
            $part = $topic->component === 'lab' ? 'lab' : 'theory';
            $topics["{$topic->course_id}|{$part}|{$topic->week_no}"] ??= ['title_ar' => $topic->title_ar, 'title_en' => $topic->title_en];
        }

        return $topics;
    }

    /**
     * @param  Collection<int, object>  $sittings
     * @return array<string, string> the reference of what changed them, by its id
     */
    private function references(Collection $sittings): array
    {
        $references = [];
        $changed = $sittings->whereNotNull('change_ref')->groupBy('change_source');
        foreach (self::REFERENCED as $source => $table) {
            if ($changed->has($source)) {
                $references += DB::table($table)->whereIn('id', $changed[$source]->pluck('change_ref'))->pluck('reference', 'id')->all();
            }
        }

        return $references;
    }

    /**
     * How many sittings each section has in its term, those called off left out.
     *
     * @param  Collection<int, string>  $termIds
     * @return array<string, int> by section
     */
    private function held(Collection $termIds): array
    {
        $held = [];
        foreach ($termIds as $termId) {
            $held += $this->watch->kept("sittings.held.{$termId}", self::COUNTS_KEPT, fn () => DB::table('class_sessions')
                ->where('semester_id', $termId)->where('status', ClassSession::SCHEDULED)->whereNotNull('section_id')
                ->groupBy('section_id')->selectRaw('section_id, count(*) as sittings')->pluck('sittings', 'section_id')->all());
        }

        return $held;
    }
}
