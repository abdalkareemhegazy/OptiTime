<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CoursePrerequisite;
use App\Models\CourseSection;
use App\Models\CourseSectionInstructor;
use App\Models\ScheduleSession;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;

/**
 * Changes to a course's sections and teachers, made without destroying the
 * timetable built on them.
 *
 * Every placed lecture hangs off a section-instructor assignment, and the
 * database deletes the lectures, and the students' marks on them, whenever an
 * assignment goes. Replacing the assignments on every save therefore erased a
 * course's timetable each time it was saved, even with nothing changed.
 *
 * So assignments are diffed, not replaced: one that stays keeps its id and its
 * lectures. One that has to go may take lectures from a draft timetable with it,
 * which is counted and reported, but never lectures in a published timetable or
 * lectures that already carry marks. The same holds for a section switched
 * between classroom and lab, whose lectures sit in the wrong kind of room.
 */
final class CourseStructureService
{
    private const EMPTY_USAGE = ['sessions' => 0, 'published' => 0, 'graded' => 0];

    /**
     * Lectures hanging off each assignment, and how many are beyond reach.
     *
     * @param  list<string>|null  $assignmentIds  null for every assignment
     * @return array<string, array{sessions: int, published: int, graded: int}>
     */
    public function assignmentUsage(?array $assignmentIds = null): array
    {
        if ($assignmentIds === []) {
            return [];
        }

        $usage = [];

        $sessions = DB::table('schedule_sessions as ss')
            ->join('semester_schedule_plans as p', 'p.id', '=', 'ss.schedule_plan_id')
            ->when($assignmentIds !== null, fn ($query) => $query->whereIn('ss.section_instructor_id', $assignmentIds))
            ->groupBy('ss.section_instructor_id')
            ->select('ss.section_instructor_id as assignment_id')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN p.status = 'published' THEN 1 ELSE 0 END) as published")
            ->get();
        foreach ($sessions as $row) {
            $usage[(string) $row->assignment_id] = [
                'sessions' => (int) $row->total,
                'published' => (int) $row->published,
                'graded' => 0,
            ];
        }

        $graded = DB::table('schedule_session_students as sss')
            ->join('schedule_sessions as ss', 'ss.id', '=', 'sss.schedule_session_id')
            ->whereNotNull('sss.grade_entered_at')
            ->when($assignmentIds !== null, fn ($query) => $query->whereIn('ss.section_instructor_id', $assignmentIds))
            ->groupBy('ss.section_instructor_id')
            ->select('ss.section_instructor_id as assignment_id')
            ->selectRaw('COUNT(*) as graded')
            ->get();
        foreach ($graded as $row) {
            $key = (string) $row->assignment_id;
            $usage[$key] ??= self::EMPTY_USAGE;
            $usage[$key]['graded'] = (int) $row->graded;
        }

        return $usage;
    }

    /**
     * The same figures, summed over whole sections.
     *
     * @param  list<string>  $sectionIds
     * @return array{sessions: int, published: int, graded: int}
     */
    public function sectionUsage(array $sectionIds): array
    {
        if ($sectionIds === []) {
            return self::EMPTY_USAGE;
        }

        $assignmentIds = CourseSectionInstructor::query()
            ->whereIn('section_id', $sectionIds)
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all();

        $total = self::EMPTY_USAGE;
        foreach ($this->assignmentUsage($assignmentIds) as $counts) {
            $total['sessions'] += $counts['sessions'];
            $total['published'] += $counts['published'];
            $total['graded'] += $counts['graded'];
        }

        return $total;
    }

    /**
     * Brings a course's sections in line with the given list. Sections not in
     * the list are removed; those with an id are updated; the rest are created.
     * Every check runs before anything is deleted, so a refusal changes nothing.
     *
     * @param  list<array{id?: string|null, section_name: string, section_type: string, capacity: int, instructor_ids: list<string>}>  $sections
     * @return int lectures removed from draft timetables
     */
    public function syncSections(Course $course, array $sections): int
    {
        $existing = $course->sections()->with('sectionInstructors')->get()->keyBy(fn ($section) => (string) $section->id);
        $keptIds = array_values(array_filter(array_map(
            fn ($section) => isset($section['id']) && $section['id'] !== '' ? (string) $section['id'] : null,
            $sections,
        )));

        // Check every assignment that would go, before touching anything.
        $leaving = [];
        foreach ($existing as $id => $section) {
            if (! in_array($id, $keptIds, true)) {
                foreach ($section->sectionInstructors as $assignment) {
                    $leaving[(string) $assignment->id] = [$section, $assignment];
                }
            }
        }
        foreach ($sections as $row) {
            $id = isset($row['id']) ? (string) $row['id'] : '';
            if ($id === '' || ! $existing->has($id)) {
                continue;
            }
            $wanted = array_map('strval', $row['instructor_ids'] ?? []);
            foreach ($existing[$id]->sectionInstructors as $assignment) {
                if (! in_array((string) $assignment->instructor_id, $wanted, true)) {
                    $leaving[(string) $assignment->id] = [$existing[$id], $assignment];
                }
            }
        }

        // A section switched between classroom and lab keeps its teachers, but
        // its lectures were placed in the other kind of room and cannot stay.
        $retyped = [];
        foreach ($sections as $row) {
            $id = isset($row['id']) ? (string) $row['id'] : '';
            if ($id === '' || ! $existing->has($id) || $existing[$id]->section_type === $row['section_type']) {
                continue;
            }
            foreach ($existing[$id]->sectionInstructors as $assignment) {
                if (! isset($leaving[(string) $assignment->id])) {
                    $retyped[(string) $assignment->id] = [$existing[$id], $assignment];
                }
            }
        }

        $affected = $leaving + $retyped;
        $usage = $this->assignmentUsage(array_map('strval', array_keys($affected)));
        foreach ($affected as $assignmentId => [$section, $assignment]) {
            $this->refuseIfProtected($usage[(string) $assignmentId] ?? self::EMPTY_USAGE, $section, $assignment);
        }

        $removed = 0;
        foreach ($usage as $counts) {
            $removed += $counts['sessions'];
        }

        // Removed sections go first, so a new section may reuse a freed name.
        foreach ($existing as $id => $section) {
            if (! in_array($id, $keptIds, true)) {
                $section->delete();
            }
        }

        if ($retyped !== []) {
            ScheduleSession::query()
                ->whereIn('section_instructor_id', array_map('strval', array_keys($retyped)))
                ->delete();
        }

        // Renames happen in two steps, so two sections can swap names without
        // colliding on the unique (course, name) index halfway through.
        foreach ($sections as $row) {
            $id = isset($row['id']) ? (string) $row['id'] : '';
            if ($id !== '' && $existing->has($id) && $existing[$id]->section_name !== $row['section_name']) {
                $existing[$id]->forceFill(['section_name' => '__renaming__'.$id])->saveQuietly();
            }
        }

        foreach ($sections as $row) {
            $id = isset($row['id']) ? (string) $row['id'] : '';
            $fields = [
                'section_name' => trim((string) $row['section_name']),
                'section_type' => $row['section_type'],
                'capacity' => (int) $row['capacity'],
            ];

            // How the section's week is shaped. Left out, or emptied, it goes
            // back to being worked out from the course's weekly hours.
            if (array_key_exists('meetings_per_week', $row)) {
                $fields['meetings_per_week'] = $row['meetings_per_week'] !== null && $row['meetings_per_week'] !== ''
                    ? max(1, (int) $row['meetings_per_week'])
                    : null;
            }
            if (array_key_exists('meeting_minutes', $row)) {
                $fields['meeting_minutes'] = $row['meeting_minutes'] !== null && $row['meeting_minutes'] !== ''
                    ? max(15, (int) $row['meeting_minutes'])
                    : null;
            }

            if ($id !== '' && $existing->has($id)) {
                $section = $existing[$id];
                $section->update($fields);
            } else {
                $section = CourseSection::query()->create($fields + ['course_id' => $course->id]);
            }

            $this->applyInstructors($section, $row['instructor_ids'] ?? []);
        }

        return $removed;
    }

    /**
     * Sets one section's teachers by difference, used by the section endpoints.
     *
     * @param  list<string>  $instructorIds
     * @return int lectures removed from draft timetables
     */
    public function syncInstructors(CourseSection $section, array $instructorIds): int
    {
        $wanted = array_values(array_unique(array_map('strval', $instructorIds)));
        $leaving = CourseSectionInstructor::query()
            ->where('section_id', $section->id)
            ->whereNotIn('instructor_id', $wanted === [] ? [''] : $wanted)
            ->get();

        $usage = $this->assignmentUsage($leaving->pluck('id')->map(fn ($id) => (string) $id)->all());
        foreach ($leaving as $assignment) {
            $this->refuseIfProtected($usage[(string) $assignment->id] ?? self::EMPTY_USAGE, $section, $assignment);
        }

        $removed = 0;
        foreach ($usage as $counts) {
            $removed += $counts['sessions'];
        }

        $this->applyInstructors($section, $wanted);

        return $removed;
    }

    /**
     * Switches one section between classroom and lab, used by the section
     * endpoints. Its lectures in draft timetables go with the old kind; lectures
     * that are published or carry marks refuse the change.
     *
     * @return int lectures removed from draft timetables
     */
    public function retypeSection(CourseSection $section, string $type): int
    {
        if ($section->section_type === $type) {
            return 0;
        }

        $assignments = CourseSectionInstructor::query()->where('section_id', $section->id)->get();
        $ids = $assignments->pluck('id')->map(fn ($id) => (string) $id)->all();
        $usage = $this->assignmentUsage($ids);
        foreach ($assignments as $assignment) {
            $this->refuseIfProtected($usage[(string) $assignment->id] ?? self::EMPTY_USAGE, $section, $assignment);
        }

        $removed = array_sum(array_column($usage, 'sessions'));
        if ($removed > 0) {
            ScheduleSession::query()->whereIn('section_instructor_id', $ids)->delete();
        }

        return $removed;
    }

    /**
     * Why a course may not be deleted, or null when it may. Deleting it takes
     * its lectures and every student's marks on them, and silently drops it
     * from other courses' prerequisites.
     *
     * @return array<string, mixed>|null
     */
    public function courseDeletionRefusal(Course $course): ?array
    {
        $usage = $this->sectionUsage($course->sections()->pluck('id')->map(fn ($id) => (string) $id)->all());
        $requiredBy = (int) CoursePrerequisite::query()->where('prerequisite_course_id', $course->id)->count();

        if ($usage['published'] === 0 && $usage['graded'] === 0 && $requiredBy === 0) {
            return null;
        }

        return [
            'message' => 'This course still has published lectures, marks, or courses that require it.',
            'code' => 'has_dependents',
            'published_sessions_count' => $usage['published'],
            'graded_count' => $usage['graded'],
            'required_by_count' => $requiredBy,
            'draft_sessions_count' => $usage['sessions'] - $usage['published'],
        ];
    }

    /**
     * Why a section may not be deleted, or null when it may.
     *
     * @return array<string, mixed>|null
     */
    public function sectionDeletionRefusal(CourseSection $section): ?array
    {
        $usage = $this->sectionUsage([(string) $section->id]);

        if ($usage['published'] === 0 && $usage['graded'] === 0) {
            return null;
        }

        return [
            'message' => 'This section still has published lectures or lectures that carry marks.',
            'code' => 'has_dependents',
            'published_sessions_count' => $usage['published'],
            'graded_count' => $usage['graded'],
            'draft_sessions_count' => $usage['sessions'] - $usage['published'],
        ];
    }

    /**
     * Whether the proposed prerequisites would lead back to the course itself,
     * which would leave every course on the loop impossible to take.
     *
     * @param  list<string>  $prerequisiteIds
     */
    public function wouldCreateCycle(string $courseId, array $prerequisiteIds): bool
    {
        $edges = [];
        foreach (DB::table('course_prerequisites')->get(['course_id', 'prerequisite_course_id']) as $row) {
            $from = (string) $row->course_id;
            if ($from === $courseId) {
                continue; // replaced by the proposal
            }
            $edges[$from][] = (string) $row->prerequisite_course_id;
        }

        $stack = array_values(array_unique(array_map('strval', $prerequisiteIds)));
        $seen = [];
        while ($stack !== []) {
            $node = array_pop($stack);
            if ($node === $courseId) {
                return true;
            }
            if (isset($seen[$node])) {
                continue;
            }
            $seen[$node] = true;
            foreach ($edges[$node] ?? [] as $next) {
                $stack[] = $next;
            }
        }

        return false;
    }

    /** Assignments are added and removed individually; the ones kept are never touched. */
    private function applyInstructors(CourseSection $section, array $instructorIds): void
    {
        $wanted = array_values(array_unique(array_map('strval', $instructorIds)));
        $current = CourseSectionInstructor::query()->where('section_id', $section->id)->get();

        foreach ($current as $assignment) {
            if (! in_array((string) $assignment->instructor_id, $wanted, true)) {
                $assignment->delete();
            }
        }

        $have = $current->pluck('instructor_id')->map(fn ($id) => (string) $id)->all();
        foreach ($wanted as $instructorId) {
            if (! in_array($instructorId, $have, true)) {
                CourseSectionInstructor::query()->create([
                    'section_id' => $section->id,
                    'instructor_id' => $instructorId,
                ]);
            }
        }
    }

    /** @param  array{sessions: int, published: int, graded: int}  $usage */
    private function refuseIfProtected(array $usage, CourseSection $section, CourseSectionInstructor $assignment): void
    {
        if ($usage['published'] === 0 && $usage['graded'] === 0) {
            return;
        }

        throw new HttpResponseException(response()->json([
            'message' => 'This change would remove lectures from a published timetable or lectures that carry marks.',
            'code' => 'protected_lectures',
            'section_id' => $section->id,
            'section_name' => $section->section_name,
            'instructor_id' => $assignment->instructor_id,
            'published_sessions_count' => $usage['published'],
            'graded_count' => $usage['graded'],
        ], 422));
    }
}
