<?php

namespace App\Services\Scheduling;

use App\Exceptions\BusinessRuleException;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\CourseSection;
use App\Models\CourseSectionInstructor;
use App\Models\Instructor;
use App\Models\Program;
use App\Models\ScheduleSession;
use App\Models\Semester;
use App\Models\User;
use App\Services\CourseStructureService;
use App\Support\Access\Reach;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A term's sections (Phase 6, step 4): what each course is taught in, from
 * the sections its offering planned to the teachers on each.
 *
 * - The planned sections are made in one go from the offerings (step 3):
 *   theory and lab sections up to the number planned, each with the seats
 *   the estimate assumed, the labs tied to the theory sections in turn.
 * - Or a course's sections are copied from the last term that had them,
 *   with their teachers.
 * - A section has a component (theory, lab, tutorial), a number, a name,
 *   seats, the theory section a lab or tutorial is tied to, how it is
 *   taught (in person, online, blended; in Arabic or English), who may take
 *   it (programmes, years, gender), and a status.
 * - Its teachers: one primary, who carries its lectures, and co-instructors
 *   and assistants on the same lectures, each with a load share. A teacher
 *   taken off a section hands the lectures they carried to its primary.
 * - Cancelled, a section is left out of the timetable and its draft
 *   lectures go; one with lectures published or marked is not cancelled.
 *
 * Everyone works inside their reach (the course's department). How they are
 * read is in `SectionsView`.
 */
final class TermSections
{
    public const MAX_NOTES = 1000;

    public const MAX_REASON = 500;

    public const MAX_SECTIONS_PER_COURSE = 99;

    /** A share of a section's load: from a twentieth to the whole. */
    public const MIN_SHARE = 0.05;

    public function __construct(private readonly CourseStructureService $structure) {}

    /* ---- Making sections ------------------------------------------------------------------- */

    /**
     * The sections each offering planned and does not have yet, made in one
     * go: theory and lab sections up to the number planned, each with the
     * seats the estimate assumed; the new labs tied to the theory sections in
     * turn.
     *
     * @param  list<string>|null  $offeringIds  the offerings named, or every one in reach
     * @return array{sections: int, courses: int}
     */
    public function createPlanned(Semester $term, User $by, ?array $offeringIds = null): array
    {
        $this->assertOpen($term);
        $made = 0;
        $courses = 0;
        DB::transaction(function () use ($term, $by, $offeringIds, &$made, &$courses) {
            foreach ($this->offeringsInReach($term, $by, 'sections.create', $offeringIds) as $offering) {
                $live = CourseSection::query()->where('course_id', $offering->course_id)->where('semester_id', $term->id)
                    ->where('status', '!=', 'cancelled')->get();
                $before = $made;
                $theory = $live->where('component', 'theory')->values();
                foreach (['theory' => (int) $offering->planned_theory_sections, 'lab' => (int) $offering->planned_lab_sections] as $component => $planned) {
                    $have = $live->where('component', $component)->count();
                    for ($i = $have; $i < min($planned, self::MAX_SECTIONS_PER_COURSE); $i++) {
                        $parent = $component === 'lab' && $theory->isNotEmpty() ? $theory[($i - $have) % $theory->count()] : null;
                        $section = $this->make($offering, [
                            'component' => $component,
                            'capacity' => $this->seatsFor($offering, $component),
                            'parent_section_id' => $parent?->id,
                        ]);
                        if ($component === 'theory') {
                            $theory->push($section);
                        }
                        $made++;
                    }
                }
                $courses += $made > $before ? 1 : 0;
            }
        });

        return ['sections' => $made, 'courses' => $courses];
    }

    /**
     * For each offering with no section yet, the course's sections in the
     * last term that had them, copied with their teachers; as planned.
     *
     * @param  list<string>|null  $offeringIds
     * @return array{sections: int, courses: int, teachers: int}
     */
    public function copyFromLastTerm(Semester $term, User $by, ?array $offeringIds = null): array
    {
        $this->assertOpen($term);
        $made = 0;
        $courses = 0;
        $teachers = 0;
        DB::transaction(function () use ($term, $by, $offeringIds, &$made, &$courses, &$teachers) {
            foreach ($this->offeringsInReach($term, $by, 'sections.create', $offeringIds) as $offering) {
                if (CourseSection::query()->where('course_id', $offering->course_id)->where('semester_id', $term->id)->where('status', '!=', 'cancelled')->exists()) {
                    continue;
                }
                $source = $this->lastTermWithSections((string) $offering->course_id, $term);
                if ($source === null) {
                    continue;
                }
                $old = CourseSection::query()->where('course_id', $offering->course_id)->where('semester_id', $source->id)
                    ->where('status', '!=', 'cancelled')->with('sectionInstructors.instructor.user')
                    ->orderBy('component')->orderBy('section_number')->get();
                $map = [];
                foreach ($old->sortBy(fn ($s) => $s->parent_section_id ? 1 : 0) as $section) {
                    $copy = $this->make($offering, [
                        'component' => $section->component,
                        'section_number' => $section->section_number,
                        'section_name' => $section->section_name,
                        'capacity' => (int) $section->capacity,
                        'meetings_per_week' => $section->meetings_per_week,
                        'meeting_minutes' => $section->meeting_minutes,
                        'delivery_mode' => $section->delivery_mode,
                        'language' => $section->language,
                        'restrictions' => $section->restrictions,
                        'parent_section_id' => $section->parent_section_id ? ($map[(string) $section->parent_section_id] ?? null) : null,
                    ]);
                    $map[(string) $section->id] = (string) $copy->id;
                    $made++;
                    foreach ($section->sectionInstructors as $assignment) {
                        if ($assignment->instructor?->user !== null && ! (bool) $assignment->instructor->user->is_active) {
                            continue;
                        }
                        CourseSectionInstructor::query()->create([
                            'section_id' => $copy->id,
                            'instructor_id' => $assignment->instructor_id,
                            'role' => $assignment->role ?? 'primary',
                            'load_share' => $assignment->load_share ?? 1,
                        ]);
                        $teachers++;
                    }
                }
                $courses++;
            }
        });

        return ['sections' => $made, 'courses' => $courses, 'teachers' => $teachers];
    }

    /** @param  array<string, mixed>  $data */
    public function create(CourseOffering $offering, array $data, User $by): CourseSection
    {
        $offering->loadMissing(['semester', 'course']);
        $this->assertOpen($offering->semester);
        Reach::assertCovers($by, 'sections.create', $this->departmentOf($offering->course));
        if ($offering->status === CourseOffering::CANCELLED) {
            throw BusinessRuleException::of('SEC_OFFERING_CANCELLED', 409);
        }
        if (CourseSection::query()->where('course_id', $offering->course_id)->where('semester_id', $offering->semester_id)->count() >= self::MAX_SECTIONS_PER_COURSE) {
            throw BusinessRuleException::of('SEC_TOO_MANY', 409, ['max' => self::MAX_SECTIONS_PER_COURSE]);
        }
        $data = $this->checked($data, $offering, null);

        return DB::transaction(fn () => $this->make($offering, $data + ['capacity' => $this->seatsFor($offering, (string) ($data['component'] ?? 'theory'))]));
    }

    /* ---- Changing one ---------------------------------------------------------------------- */

    /**
     * @param  array<string, mixed>  $data
     * @return array{section: CourseSection, removed: int}
     */
    public function update(CourseSection $section, array $data, User $by): array
    {
        $this->editable($section, $by, 'sections.update');
        $data = $this->checked($data, $section->offering ?? $this->offeringOf($section), $section);
        $removed = 0;
        DB::transaction(function () use ($section, $data, &$removed) {
            // A section moved between classroom and lab keeps its teachers; its
            // draft lectures sat in the other kind of room and go.
            if (isset($data['component']) && CourseSection::roomTypeFor($data['component']) !== $section->section_type) {
                $removed = $this->structure->retypeSection($section, CourseSection::roomTypeFor($data['component']));
            }
            // A section no longer a lab or tutorial is tied to nothing, and one
            // no longer theory has nothing tied to it.
            if (isset($data['component']) && $data['component'] === 'theory') {
                $data['parent_section_id'] = null;
            }
            if (isset($data['component']) && $data['component'] !== 'theory') {
                CourseSection::query()->where('parent_section_id', $section->id)->update(['parent_section_id' => null]);
            }
            $section->fill($data)->save();
        });

        return ['section' => $section->refresh(), 'removed' => $removed];
    }

    /**
     * A section's teachers, whole: who, in which role, with which share. The
     * lectures are carried by whoever is primary: a teacher taken off, or no
     * longer primary, hands them to the one who is. With nobody left, the
     * section's draft lectures go (published or marked ones refuse it).
     *
     * @param  list<array{instructor_id: string, role?: string, load_share?: float|int|string}>  $teachers
     * @return array{removed: int, moved: int}
     */
    public function setTeachers(CourseSection $section, array $teachers, User $by): array
    {
        $this->editable($section, $by, 'sections.update');
        $wanted = $this->checkedTeachers($teachers);

        $current = CourseSectionInstructor::query()->where('section_id', $section->id)->get()->keyBy(fn ($a) => (string) $a->instructor_id);
        $leaving = $current->reject(fn ($a, $id) => isset($wanted[$id]));
        $primaryId = collect($wanted)->search(fn ($t) => $t['role'] === 'primary');

        $usage = $this->structure->assignmentUsage($leaving->pluck('id')->map(fn ($id) => (string) $id)->all());
        if ($primaryId === false) {
            foreach ($usage as $counts) {
                if ($counts['published'] > 0 || $counts['graded'] > 0) {
                    throw BusinessRuleException::of('SEC_PROTECTED_LECTURES', 409, details: $counts);
                }
            }
        }

        $removed = 0;
        $moved = 0;
        DB::transaction(function () use ($section, $wanted, $current, $leaving, $primaryId, $usage, &$removed, &$moved) {
            $kept = [];
            foreach ($wanted as $instructorId => $row) {
                $assignment = $current[$instructorId] ?? null;
                if ($assignment === null) {
                    $assignment = CourseSectionInstructor::query()->create([
                        'section_id' => $section->id,
                        'instructor_id' => $instructorId,
                        'role' => $row['role'],
                        'load_share' => $row['load_share'],
                    ]);
                } else {
                    $assignment->forceFill(['role' => $row['role'], 'load_share' => $row['load_share']])->save();
                }
                $kept[$instructorId] = $assignment;
            }
            foreach ($leaving as $assignment) {
                $sessions = $usage[(string) $assignment->id]['sessions'] ?? 0;
                if ($sessions > 0 && $primaryId !== false) {
                    // The lectures they carried stay, carried by the primary teacher.
                    ScheduleSession::query()->where('section_instructor_id', $assignment->id)
                        ->update(['section_instructor_id' => $kept[$primaryId]->id]);
                    $moved += $sessions;
                } else {
                    $removed += $sessions;
                }
                $assignment->delete();
            }
            // The primary teacher changed among those who stay: the lectures
            // follow the role, so the one now primary carries them.
            if ($primaryId !== false) {
                $others = collect($kept)->except($primaryId)->map(fn ($a) => (string) $a->id)->values()->all();
                if ($others !== []) {
                    $moved += ScheduleSession::query()->whereIn('section_instructor_id', $others)
                        ->update(['section_instructor_id' => $kept[$primaryId]->id]);
                }
            }
        });

        return ['removed' => $removed, 'moved' => $moved];
    }

    /**
     * Out of the term: left out of the timetable, its draft lectures gone.
     *
     * @return int draft lectures removed
     */
    public function cancel(CourseSection $section, string $reason, User $by): int
    {
        $this->editable($section, $by, 'sections.update');
        if ($section->status === 'cancelled') {
            return 0;
        }
        $usage = $this->structure->sectionUsage([(string) $section->id]);
        if ($usage['published'] > 0 || $usage['graded'] > 0) {
            throw BusinessRuleException::of('SEC_PROTECTED_LECTURES', 409, details: $usage);
        }
        DB::transaction(function () use ($section, $reason) {
            ScheduleSession::query()->whereIn('section_instructor_id', $section->sectionInstructors()->pluck('id'))->delete();
            CourseSection::query()->where('parent_section_id', $section->id)->update(['parent_section_id' => null]);
            $section->forceFill(['status' => 'cancelled', 'cancelled_reason' => trim($reason)])->save();
        });

        return $usage['sessions'];
    }

    public function restore(CourseSection $section, User $by): CourseSection
    {
        $this->editable($section, $by, 'sections.update');
        if ($section->status !== 'cancelled') {
            throw BusinessRuleException::of('SEC_NOT_CANCELLED', 409);
        }
        $section->forceFill(['status' => CourseSection::statusForTerm($section->semester), 'cancelled_reason' => null])->save();

        return $section;
    }

    /** @return int draft lectures removed */
    public function delete(CourseSection $section, User $by): int
    {
        $this->editable($section, $by, 'sections.delete');
        $refusal = $this->structure->sectionDeletionRefusal($section);
        if ($refusal !== null) {
            throw BusinessRuleException::of('SEC_PROTECTED_LECTURES', 409, details: $refusal);
        }
        $removed = $this->structure->sectionUsage([(string) $section->id])['sessions'];
        DB::transaction(function () use ($section) {
            CourseSection::query()->where('parent_section_id', $section->id)->update(['parent_section_id' => null]);
            $section->delete();
        });

        return $removed;
    }

    /* ---- Inner workings ------------------------------------------------------------------------ */

    /** @return Collection<int, CourseOffering> */
    private function offeringsInReach(Semester $term, User $by, string $code, ?array $offeringIds): Collection
    {
        $reach = Reach::departmentIds($by, $code);

        return CourseOffering::query()->where('semester_id', $term->id)
            ->where('is_active', true)
            ->when($offeringIds !== null, fn ($q) => $q->whereIn('id', $offeringIds))
            ->with('course')
            ->get()
            ->filter(fn ($o) => $o->course !== null && ($reach === null || in_array($this->departmentOf($o->course), $reach, true)))
            ->values();
    }

    /** A new section of an offering: its number, name and seats filled in when not given. */
    private function make(CourseOffering $offering, array $data): CourseSection
    {
        $offering->loadMissing('semester');
        $component = (string) ($data['component'] ?? 'theory');
        $number = $data['section_number'] ?? null;
        // A number or a name already taken in the term (by a cancelled section, say) gives way to the next free one.
        if ($number === null || CourseSection::query()->where('course_id', $offering->course_id)->where('semester_id', $offering->semester_id)
            ->where('component', $component)->where('section_number', $number)->exists()) {
            $number = CourseSection::nextNumber((string) $offering->course_id, (string) $offering->semester_id, $component);
        }
        if (isset($data['section_name']) && CourseSection::query()->where('course_id', $offering->course_id)
            ->where('semester_id', $offering->semester_id)->where('section_name', $data['section_name'])->exists()) {
            unset($data['section_name']);
        }

        return CourseSection::query()->create([
            'course_id' => $offering->course_id,
            'semester_id' => $offering->semester_id,
            'course_offering_id' => $offering->id,
            'component' => $component,
            'section_number' => $number,
            'section_name' => $data['section_name'] ?? $this->defaultName($offering, $component, $number),
            'capacity' => (int) ($data['capacity'] ?? $this->seatsFor($offering, $component)),
            'parent_section_id' => $data['parent_section_id'] ?? null,
            'meetings_per_week' => $data['meetings_per_week'] ?? null,
            'meeting_minutes' => $data['meeting_minutes'] ?? null,
            'delivery_mode' => $data['delivery_mode'] ?? 'in_person',
            'language' => $data['language'] ?? 'ar',
            'restrictions' => $data['restrictions'] ?? null,
            'status' => CourseSection::statusForTerm($offering->semester),
            'notes' => $data['notes'] ?? null,
        ]);
    }

    /** «شعبة نظري 3», as the sections already made read; unique in the course's term. */
    private function defaultName(CourseOffering $offering, string $component, string $number): string
    {
        $label = ['theory' => 'نظري', 'lab' => 'عملي', 'tutorial' => 'تمارين'][$component] ?? 'نظري';
        $n = (int) preg_replace('/\D/', '', $number) ?: 1;
        for ($i = $n; ; $i++) {
            $name = "شعبة {$label} {$i}";
            if (! CourseSection::query()->where('course_id', $offering->course_id)->where('semester_id', $offering->semester_id)->where('section_name', $name)->exists()) {
                return $name;
            }
        }
    }

    /** A section's seats: what the estimate assumed, else the course's largest of the kind, else the installation's default. */
    private function seatsFor(CourseOffering $offering, string $component): int
    {
        $kind = $component === 'lab' ? 'lab' : 'theory';
        $estimate = is_array($offering->demand) ? (int) ($offering->demand['capacity'][$kind] ?? 0) : 0;
        if ($estimate > 0) {
            return min(CourseSection::MAX_CAPACITY, $estimate);
        }
        $largest = (int) CourseSection::query()->where('course_id', $offering->course_id)->where('section_type', CourseSection::roomTypeFor($component))->max('capacity');
        if ($largest > 0) {
            return min(CourseSection::MAX_CAPACITY, $largest);
        }

        return (int) (OfferingDemand::defaults()[$kind === 'lab' ? 'lab_capacity' : 'theory_capacity'] ?? 40);
    }

    private function lastTermWithSections(string $courseId, Semester $term): ?Semester
    {
        return Semester::query()
            ->where('start_date', '<', $term->start_date?->toDateString() ?? now()->toDateString())
            ->whereIn('id', CourseSection::query()->select('semester_id')->where('course_id', $courseId)->where('status', '!=', 'cancelled'))
            ->orderByDesc('start_date')
            ->first();
    }

    /**
     * A section's fields as given, checked.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function checked(array $data, ?CourseOffering $offering, ?CourseSection $section): array
    {
        $courseId = (string) ($offering?->course_id ?? $section?->course_id);
        $termId = (string) ($offering?->semester_id ?? $section?->semester_id);
        $component = (string) ($data['component'] ?? $section?->component ?? 'theory');
        $errors = [];
        $out = array_intersect_key($data, array_flip([
            'component', 'section_number', 'section_name', 'capacity', 'parent_section_id', 'delivery_mode',
            'language', 'restrictions', 'notes', 'meetings_per_week', 'meeting_minutes', 'status',
        ]));

        // An emptied number is worked out again, not cleared.
        if (array_key_exists('section_number', $out) && trim((string) $out['section_number']) === '') {
            unset($out['section_number']);
        }
        // A cancelled section is restored before anything else of its status changes.
        if (array_key_exists('status', $out) && $section !== null && $section->status === 'cancelled') {
            $errors['status'][] = 'cancelled';
        }

        if (array_key_exists('section_name', $out)) {
            $out['section_name'] = trim((string) $out['section_name']);
            $taken = CourseSection::query()->where('course_id', $courseId)->where('semester_id', $termId)
                ->where('section_name', $out['section_name'])
                ->when($section !== null, fn ($q) => $q->where('id', '!=', $section->id))->exists();
            if ($taken) {
                $errors['section_name'][] = 'taken';
            }
        }
        if (array_key_exists('section_number', $out)) {
            $out['section_number'] = strtoupper(trim((string) $out['section_number']));
            $taken = CourseSection::query()->where('course_id', $courseId)->where('semester_id', $termId)
                ->where('component', $component)->where('section_number', $out['section_number'])
                ->when($section !== null, fn ($q) => $q->where('id', '!=', $section->id))->exists();
            if ($taken) {
                $errors['section_number'][] = 'taken';
            }
        }
        if (array_key_exists('component', $out) && $section !== null && $out['component'] !== $section->component && ! array_key_exists('section_number', $out)) {
            // A new component starts its own numbering.
            $out['section_number'] = CourseSection::nextNumber($courseId, $termId, $out['component']);
        }
        if (! empty($out['parent_section_id'])) {
            $parent = CourseSection::query()->find($out['parent_section_id']);
            if ($component === 'theory') {
                $errors['parent_section_id'][] = 'theory_has_no_parent';
            } elseif ($parent === null || (string) $parent->course_id !== $courseId || (string) $parent->semester_id !== $termId
                || $parent->component !== 'theory' || $parent->status === 'cancelled' || ($section !== null && (string) $parent->id === (string) $section->id)) {
                $errors['parent_section_id'][] = 'invalid';
            }
        }
        if (array_key_exists('restrictions', $out)) {
            $given = is_array($out['restrictions']) ? $out['restrictions'] : [];
            $programs = array_values(array_unique(array_map('strval', (array) ($given['programs'] ?? []))));
            if ($programs !== [] && Program::query()->whereIn('id', $programs)->count() !== count($programs)) {
                $errors['restrictions.programs'][] = 'invalid';
            }
            $levels = array_values(array_unique(array_map('intval', (array) ($given['levels'] ?? []))));
            sort($levels);
            if (array_filter($levels, fn ($l) => $l < 1 || $l > Course::MAX_LEVEL) !== []) {
                $errors['restrictions.levels'][] = 'invalid';
            }
            $gender = $given['gender'] ?? null;
            if ($gender !== null && $gender !== '' && ! in_array($gender, CourseSection::GENDERS, true)) {
                $errors['restrictions.gender'][] = 'invalid';
            }
            $out['restrictions'] = $programs === [] && $levels === [] && ($gender === null || $gender === '')
                ? null
                : ['programs' => $programs, 'levels' => $levels, 'gender' => $gender ?: null];
        }
        if (array_key_exists('notes', $out)) {
            $out['notes'] = trim((string) $out['notes']) ?: null;
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $out;
    }

    /**
     * @param  list<array{instructor_id: string, role?: string, load_share?: float|int|string}>  $teachers
     * @return array<string, array{role: string, load_share: float}> by instructor id, the primary first
     */
    private function checkedTeachers(array $teachers): array
    {
        $out = [];
        $errors = [];
        foreach ($teachers as $index => $row) {
            $id = (string) ($row['instructor_id'] ?? '');
            if (isset($out[$id])) {
                $errors["teachers.$index.instructor_id"][] = 'duplicate';

                continue;
            }
            $share = round((float) ($row['load_share'] ?? 1), 2);
            if ($share < self::MIN_SHARE || $share > 1) {
                $errors["teachers.$index.load_share"][] = 'range';
            }
            $out[$id] = ['role' => (string) ($row['role'] ?? 'co_instructor'), 'load_share' => $share];
        }
        $primaries = array_keys(array_filter($out, fn ($t) => $t['role'] === 'primary'));
        if (count($primaries) > 1) {
            $errors['teachers'][] = 'one_primary';
        }
        if ($out !== [] && $primaries === []) {
            // Nobody named primary: the first one is.
            $first = array_key_first($out);
            $out[$first]['role'] = 'primary';
        }
        $known = Instructor::query()->whereIn('id', array_keys($out))->pluck('id')->map(fn ($id) => (string) $id)->all();
        foreach (array_diff(array_keys($out), $known) as $missing) {
            $errors['teachers'][] = 'unknown';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        uasort($out, fn ($a, $b) => array_search($a['role'], CourseSectionInstructor::ROLES, true) <=> array_search($b['role'], CourseSectionInstructor::ROLES, true));

        return $out;
    }

    private function offeringOf(CourseSection $section): ?CourseOffering
    {
        return CourseOffering::query()->where('course_id', $section->course_id)->where('semester_id', $section->semester_id)->first();
    }

    private function assertOpen(?Semester $term): void
    {
        if (! $term?->isOpen()) {
            throw BusinessRuleException::of('SEC_TERM_CLOSED', 409);
        }
    }

    private function editable(CourseSection $section, User $by, string $code): void
    {
        $section->loadMissing(['semester', 'course', 'offering']);
        $this->assertOpen($section->semester);
        Reach::assertCovers($by, $code, $this->departmentOf($section->course));
    }

    private function departmentOf(?Course $course): ?string
    {
        return $course?->department_id ? (string) $course->department_id : null;
    }
}
