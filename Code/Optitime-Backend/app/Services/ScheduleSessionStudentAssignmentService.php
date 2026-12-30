<?php

namespace App\Services;

use App\Models\CoursePrerequisite;
use App\Models\CourseSection;
use App\Models\Enrollment;
use App\Models\EnrollmentSection;
use App\Models\ScheduleSession;
use App\Models\Semester;
use App\Models\SemesterSchedulePlan;
use App\Models\Student;
use App\Scheduling\DayMapping;
use App\Scheduling\TimeUtil;
use App\Services\Curriculum\CourseEquivalencies;
use App\Services\Curriculum\CourseRequirements;
use App\Services\Curriculum\GradeScaleResolver;
use App\Services\Scheduling\PlanCohorts;
use App\Services\Scheduling\SeatingRun;
use App\Services\Scheduling\VersionChecklist;
use App\Support\Scheduling\Seats;
use App\Support\Scheduling\WeekPattern;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ScheduleSessionStudentAssignmentService
{
    public function __construct(
        private readonly GradeScaleResolver $scales,
        private readonly CourseRequirements $requirements,
        private readonly CourseEquivalencies $equivalencies,
        private readonly PlanCohorts $cohorts = new PlanCohorts,
    ) {}

    /**
     * Seats a version's students in its sections (the grades roster): the
     * nearest thing to enrolment until registration arrives. What it gives is
     * each student's subject (`enrollments`) and the sections of it they sit
     * in, in this version (`enrollment_sections`): every lecture of each.
     *
     * A student whose programme has a study plan takes what the plan sets
     * for the term (PlanCohorts): every required course of their semester,
     * and of each elective group their share of its places, the places shared
     * out along the year so each elective draws the share of it the group's
     * hours give. Never a course they have passed, nor one their results say
     * they are not ready for (a prerequisite failed and not passed since);
     * with nothing on record, the year they are in stands for what came
     * before it. Each course in one section of each of its parts, all of a
     * student's courses together, the emptiest sections that fit their week
     * (SeatingRun). Then the students retaking a course of their programme's
     * plans that they failed.
     *
     * Last, as before there were plans: every course for a student with no
     * plan, and a course none of their programme's plans holds, takes the
     * department's students its prerequisites, years and sections let in,
     * section by section, until it is full.
     *
     * A section never takes more than its seats or its room's, in any of its
     * lectures; a student is never in two lectures at once, here or in another
     * faculty's version in force. Sections given by hand stay and count; the
     * ones this gave before are given again, and a subject it gave that no
     * version seats the student in any more goes.
     */
    public function syncForPlan(string $planId): void
    {
        $sessions = ScheduleSession::query()
            ->where('schedule_plan_id', $planId)
            ->with([
                'room',
                'sectionInstructor.section',
                'courseOffering.course.courseConstraint',
            ])
            ->orderBy('day_value')
            ->orderBy('start_time')
            ->orderBy('id')
            ->get();

        if ($sessions->isEmpty()) {
            return;
        }
        // A lab or tutorial tied to a theory section takes that section's
        // students, so it is seated once they are (Phase 6, step 4).
        $sessions = $sessions->values()
            ->sortBy(fn ($session, $order) => [$session->sectionInstructor?->section?->parent_section_id ? 1 : 0, $order])
            ->values();

        // The sections this gave before are given again; those given by hand stay.
        EnrollmentSection::query()
            ->where('schedule_plan_id', $planId)
            ->where('source', EnrollmentSection::AUTO)
            ->delete();
        $this->give($planId, $sessions, $this->seating($planId, $sessions));
    }

    /**
     * Who sits in which of a version's sections, besides those given by hand.
     *
     * @param  Collection<int, ScheduleSession>  $sessions  the version's lectures, a tied section's after its theory's
     * @return list<array{section_id: string, student_id: string}> the sections given, each to a student
     */
    private function seating(string $planId, Collection $sessions): array
    {
        // Only a regular student with a live account takes a seat: a graduated,
        // suspended or switched-off one would otherwise fill the room and push
        // an enrolled student out of the session.
        $students = Student::query()
            ->where('study_status', 'regular')
            ->whereHas('user', fn ($q) => $q->whereNotNull('department_id')->where('is_active', true))
            ->with('user:id,department_id')
            ->orderBy('university_number')
            ->get(['user_id', 'year_level', 'program_id', 'gender', 'university_number']);
        if ($students->isEmpty()) {
            return [];
        }
        $profiles = [];
        $departmentOf = [];
        foreach ($students as $student) {
            $id = (string) $student->user_id;
            $profiles[$id] = [
                'program_id' => $student->program_id !== null ? (string) $student->program_id : null,
                'year_level' => (int) $student->year_level,
                'gender' => $student->getAttribute('gender'),
            ];
            $departmentOf[$id] = (string) $student->user?->department_id;
        }
        $allStudents = array_keys($profiles);

        // Each student's programme, whose scale their passes and grades are read on.
        $programOf = array_map(fn (array $profile) => $profile['program_id'], $profiles);
        $plan = SemesterSchedulePlan::query()->with('semester')->find($planId);
        // Every pass, for the prerequisites as they have always been read; and
        // the results of the terms before this one, for what the plans set: a
        // mark given in this term is the course being taken, not one behind them.
        [$passedByStudent, $passedBefore, $failedBefore] = $this->buildResultsMap($programOf, $plan?->semester);
        // The lectures each student has already: those given by hand here, and
        // those of the other faculties' versions in force, which a faculty's
        // version is read with (Phase 6, step 5).
        $plannedByStudent = $this->weeksIn([$planId, ...($plan !== null ? VersionChecklist::otherScopesInForce($plan) : [])]);
        $inThisPlan = array_flip(array_map('strval', $sessions->pluck('courseOffering.course_id')->filter()->unique()->all()));
        $prerequisitesByCourse = $this->buildPrerequisitesMap(array_keys($inThisPlan));
        // A passed equivalent counts wherever the course itself would.
        $required = [];
        foreach ($prerequisitesByCourse as $kinds) {
            foreach ($kinds as $groups) {
                foreach ($groups as $group) {
                    foreach ($group as [$id]) {
                        $required[$id] = true;
                    }
                }
            }
        }
        $countsFor = $this->equivalencies->countsFor(array_keys($required));

        // The sections and their meetings, the sections already given by hand,
        // and each student's week so far.
        $run = new SeatingRun;
        // Each section by its first lecture, in the lectures' order.
        $firstOf = [];
        foreach ($sessions as $session) {
            $course = $session->courseOffering?->course;
            $section = $session->sectionInstructor?->section;
            $room = $session->room;
            // A cancelled section takes nobody.
            if ($course === null || $course->department_id === null || $section === null || $room === null
                || ($section->status ?? null) === 'cancelled') {
                continue;
            }
            $sectionId = (string) $section->id;
            $run->addSection(
                $sectionId,
                (string) $course->id,
                self::partOf($section),
                $section->parent_section_id !== null ? (string) $section->parent_section_id : null,
                is_array($section->restrictions ?? null) ? $section->restrictions : [],
            );
            $firstOf[$sectionId] ??= $session;
            $run->addMeeting($sectionId, (string) $session->id, min(max(1, (int) $section->capacity), max(1, (int) $room->capacity)), self::window($this->sessionWindow($session)));
            $run->setYears(
                (string) $course->id,
                $course->courseConstraint?->min_student_year_level !== null ? (int) $course->courseConstraint->min_student_year_level : null,
                $course->courseConstraint?->max_student_year_level !== null ? (int) $course->courseConstraint->max_student_year_level : null,
            );
        }
        foreach ($plannedByStudent as $studentId => $taken) {
            $run->addToWeek((string) $studentId, array_map(fn (array $window) => self::window($window), $taken));
        }
        $byHand = DB::table('enrollment_sections as taken')
            ->join('enrollments as enrollment', 'enrollment.id', '=', 'taken.enrollment_id')
            ->where('taken.schedule_plan_id', $planId)
            ->get(['taken.section_id', 'enrollment.student_id']);
        foreach ($byHand as $row) {
            $run->hold((string) $row->section_id, (string) $row->student_id);
        }

        // What each student's plan sets them this term.
        $term = $plan?->semester;
        $plans = $term !== null ? $this->cohorts->plans() : [];
        $inPlans = [];
        foreach ($plans as $programId => $list) {
            foreach ($list as $studyPlan) {
                foreach ($studyPlan['semesters'] as $courseIds) {
                    foreach ($courseIds as $courseId) {
                        $inPlans[$programId][$courseId] = true;
                    }
                }
            }
        }
        $hasPlan = fn (string $studentId): bool => isset($plans[$profiles[$studentId]['program_id'] ?? '']);
        $stillOpen = fn (string $studentId, string $courseId): bool => ! isset($passedBefore[$studentId][$courseId])
            && ! $this->heldBackByResults($studentId, $courseId, $passedBefore, $failedBefore, $prerequisitesByCourse, $programOf[$studentId] ?? null, $countsFor);

        if ($term !== null && $plans !== []) {
            $position = PlanCohorts::position($term);
            $standing = $this->cohorts->students($position);
            $along = [];
            foreach ($allStudents as $studentId) {
                $where = $standing[$studentId] ?? null;
                if ($where === null || ! $hasPlan($studentId)) {
                    continue;
                }
                $semester = PlanCohorts::semesterOf($position, $where['level']);
                if ($semester === null) {
                    continue;
                }
                $studyPlan = PlanCohorts::planFor($plans[$profiles[$studentId]['program_id']], $where['admitted']);
                $needs = [];
                $electives = [];
                foreach ($studyPlan['semesters'][$semester] ?? [] as $courseId) {
                    if (! isset($inThisPlan[$courseId])) {
                        continue;
                    }
                    $elective = $studyPlan['electives'][$courseId] ?? null;
                    if ($elective !== null) {
                        $electives[$elective['group']]['share'] = $elective['share'];
                        $electives[$elective['group']]['offered'][] = $courseId;
                    } elseif ($stillOpen($studentId, $courseId)) {
                        $needs[] = [$courseId];
                    }
                }
                // An elective group's places, shared out along the year: the
                // n-th student of it holds as many as take the year's running
                // count of the group's share past a whole number.
                foreach ($electives as $group => $offer) {
                    $count = count($offer['offered']) * $offer['share'];
                    $nth = $along[$studyPlan['id'].'|'.$semester.'|'.$group] = ($along[$studyPlan['id'].'|'.$semester.'|'.$group] ?? -1) + 1;
                    $places = (int) floor(($nth + 1) * $count + 1e-9) - (int) floor($nth * $count + 1e-9);
                    $open = array_values(array_filter($offer['offered'], fn (string $courseId) => $stillOpen($studentId, $courseId)));
                    for ($place = 0; $place < min($places, count($open)); $place++) {
                        $needs[] = $open;
                    }
                }
                if ($needs !== []) {
                    $run->seat($studentId, $profiles[$studentId], $needs);
                }
            }

            // Those retaking a course of their programme's plans that they failed.
            foreach ($allStudents as $studentId) {
                if (! $hasPlan($studentId) || ! isset($failedBefore[$studentId])) {
                    continue;
                }
                $retakes = [];
                foreach (array_keys($failedBefore[$studentId]) as $courseId) {
                    if (isset($inThisPlan[$courseId], $inPlans[$profiles[$studentId]['program_id']][$courseId])
                        && ! isset($passedBefore[$studentId][$courseId])) {
                        $retakes[] = [$courseId];
                    }
                }
                if ($retakes !== []) {
                    $run->seat($studentId, $profiles[$studentId], $retakes);
                }
            }
        }

        // As before plans: who a course is open to beyond them, section by section.
        $byDepartment = [];
        foreach ($allStudents as $studentId) {
            $byDepartment[$departmentOf[$studentId]][] = $studentId;
        }
        $openTo = [];
        foreach ($firstOf as $sectionId => $session) {
            if ($run->seatsLeft($sectionId) < 1) {
                continue;
            }
            $course = $session->courseOffering->course;
            $section = $session->sectionInstructor->section;
            $courseId = (string) $course->id;
            // A course a student's plans hold is the plan's to seat them in.
            $openTo[$courseId] ??= array_values(array_filter(
                $byDepartment[(string) $course->department_id] ?? [],
                fn (string $studentId) => ! $hasPlan($studentId) || ! isset($inPlans[$profiles[$studentId]['program_id']][$courseId]),
            ));
            if ($openTo[$courseId] === []) {
                continue;
            }
            $key = $courseId.'|'.self::partOf($section);
            $parentId = $section->parent_section_id !== null ? (string) $section->parent_section_id : null;
            $restrictions = is_array($section->restrictions ?? null) ? $section->restrictions : [];
            $minYear = $course->courseConstraint?->min_student_year_level;
            $maxYear = $course->courseConstraint?->max_student_year_level;

            foreach ($openTo[$courseId] as $studentId) {
                if ($run->seatsLeft($sectionId) < 1) {
                    break;
                }
                if ($run->sits($sectionId, $studentId)) {
                    continue;
                }
                if (! $this->studentSatisfiesPrerequisites(
                    $studentId,
                    $courseId,
                    $passedByStudent,
                    $prerequisitesByCourse,
                    $programOf[$studentId] ?? null,
                    $inThisPlan,
                    $countsFor,
                )) {
                    continue;
                }
                if (! $this->studentSatisfiesYearLevel($profiles[$studentId]['year_level'], $minYear, $maxYear)) {
                    continue;
                }
                // One section of each component of a course; a different section
                // of the same component is the same teaching over again.
                if ($run->sectionIn($studentId, $key) !== null) {
                    continue;
                }
                // Tied to a theory section: only that section's students.
                if ($parentId !== null && $run->sectionIn($studentId, $courseId.'|theory') !== $parentId) {
                    continue;
                }
                if (! SeatingRun::admits($restrictions, $profiles[$studentId])) {
                    continue;
                }
                // Every lecture of the section, or none of it.
                if ($run->busyIn($sectionId, $studentId)) {
                    continue;
                }
                $run->seatIn($sectionId, $studentId, $key);
            }
        }

        return $run->rows();
    }

    /**
     * Writes what the seating gave: each student's subject once (one they
     * had keeps its own) and each section of it in this version. A subject
     * the seating gave that no version seats them in any more goes.
     *
     * @param  Collection<int, ScheduleSession>  $sessions
     * @param  list<array{section_id: string, student_id: string}>  $given
     */
    private function give(string $planId, Collection $sessions, array $given): void
    {
        $now = now()->format('Y-m-d H:i:s');
        // Each section's subject and part, and each subject's hours.
        $sections = [];
        $offerings = [];
        foreach ($sessions as $session) {
            $section = $session->sectionInstructor?->section;
            $course = $session->courseOffering?->course;
            if ($section === null || $course === null) {
                continue;
            }
            $offering = (string) $session->course_offering_id;
            $sections[(string) $section->id] ??= ['offering' => $offering, 'component' => self::partOf($section)];
            $offerings[$offering] ??= [
                'credit_hours' => $course->credit_hours !== null ? (int) $course->credit_hours : null,
                // A pass/fail subject is out of the GPA.
                'counts_in_gpa' => ($course->grading_mode ?? 'letter') !== 'pass_fail',
            ];
        }

        $subjects = [];
        foreach ($given as $row) {
            $offering = $sections[$row['section_id']]['offering'];
            $subjects[$row['student_id'].'|'.$offering] ??= [
                'id' => (string) Str::uuid7(),
                'student_id' => $row['student_id'],
                'course_offering_id' => $offering,
                'status' => Enrollment::ENROLLED,
                'source' => EnrollmentSection::AUTO,
                'is_repeat' => false,
                'credit_hours' => $offerings[$offering]['credit_hours'],
                'counts_in_gpa' => $offerings[$offering]['counts_in_gpa'],
                'enrolled_at' => $now,
            ];
        }
        foreach (array_chunk(array_values($subjects), 500) as $chunk) {
            DB::table('enrollments')->insertOrIgnore($chunk);
        }
        $enrollmentOf = [];
        if ($subjects !== []) {
            foreach (DB::table('enrollments')->whereIn('course_offering_id', array_keys($offerings))->get(['id', 'student_id', 'course_offering_id']) as $enrollment) {
                $enrollmentOf[$enrollment->student_id.'|'.$enrollment->course_offering_id] = (string) $enrollment->id;
            }
        }

        $rows = [];
        foreach ($given as $row) {
            $section = $sections[$row['section_id']];
            $rows[] = [
                'id' => (string) Str::uuid7(),
                'enrollment_id' => $enrollmentOf[$row['student_id'].'|'.$section['offering']],
                'section_id' => $row['section_id'],
                'component' => $section['component'],
                'status' => 'active',
                'added_at' => $now,
                'schedule_plan_id' => $planId,
                'source' => EnrollmentSection::AUTO,
            ];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('enrollment_sections')->insertOrIgnore($chunk);
        }

        // Of the term's subjects, those the seating gave that nothing seats any more.
        DB::table('enrollments')
            ->where('source', EnrollmentSection::AUTO)
            ->whereIn('course_offering_id', DB::table('course_offerings')
                ->where('semester_id', SemesterSchedulePlan::query()->whereKey($planId)->value('semester_id'))
                ->select('id'))
            ->whereNotExists(fn ($taken) => $taken->selectRaw('1')->from('enrollment_sections')
                ->whereColumn('enrollment_sections.enrollment_id', 'enrollments.id'))
            ->delete();
    }

    /** The part of its course a section teaches: theory, lab or tutorial. */
    private static function partOf(CourseSection $section): string
    {
        return $section->component ?? ($section->section_type === 'lab' ? 'lab' : 'theory');
    }

    /**
     * A meeting as the seating weighs it: its day, start and end in minutes,
     * and the weeks it is held in.
     *
     * @param  array{day: string, startMin: int, endMin: int, weeks: string}  $window
     * @return array{0: string, 1: int, 2: int, 3: string}
     */
    private static function window(array $window): array
    {
        return [$window['day'], $window['startMin'], $window['endMin'], $window['weeks']];
    }

    /**
     * Whether a student's results say they are not ready for a course: a
     * prerequisite group they have results in (the course or an equivalent)
     * and not one of them a pass at the group's minimum letter. A group with
     * nothing on record is taken as met: the year they are in stands for what
     * came before it.
     *
     * @param  array<string, array<string, float>>  $passed
     * @param  array<string, array<string, true>>  $failed
     * @param  array<string, list<string>>  $countsFor
     */
    private function heldBackByResults(
        string $studentId,
        string $courseId,
        array $passed,
        array $failed,
        array $prerequisitesByCourse,
        ?string $programId,
        array $countsFor,
    ): bool {
        $scheme = null;
        foreach ($prerequisitesByCourse[$courseId]['prerequisite'] ?? [] as $group) {
            $known = false;
            foreach ($group as [$id, $min]) {
                foreach ([$id, ...($countsFor[$id] ?? [])] as $candidate) {
                    if (isset($passed[$studentId][$candidate])) {
                        $known = true;
                        if ($min === null) {
                            continue 3;
                        }
                        $scheme ??= $this->scales->forProgram($programId);
                        $floor = $this->requirements->minMarkFor($scheme, $min);
                        if ($floor === null || $passed[$studentId][$candidate] >= $floor) {
                            continue 3;
                        }
                    } elseif (isset($failed[$studentId][$candidate])) {
                        $known = true;
                    }
                }
            }
            if ($known) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    public function detectStudentOverlapErrorsForPlan(string $planId): array
    {
        $byStudentDay = [];
        foreach ($this->weeksIn([$planId]) as $studentId => $lectures) {
            foreach ($lectures as $lecture) {
                $byStudentDay[$studentId][$lecture['day']][] = $lecture;
            }
        }

        $errors = [];
        foreach ($byStudentDay as $studentId => $byDay) {
            foreach ($byDay as $day => $intervals) {
                // Week by week once a lecture alternates (Phase 6, step 6): an
                // odd-week lab and an even-week lab at one hour never meet.
                foreach (WeekPattern::paritiesOf(array_column($intervals, 'weeks')) as $parity) {
                    $held = array_values(array_filter($intervals, fn ($interval) => WeekPattern::inParity($interval['weeks'], $parity)));
                    usort($held, fn ($a, $b) => $a['startMin'] <=> $b['startMin']);
                    // Measured against the latest end so far, not the lecture just
                    // before: eight to twelve, then nine to ten, then eleven to
                    // twelve is a clash between the first and the third even though
                    // the third starts after the second ends.
                    $reach = PHP_INT_MIN;
                    foreach ($held as $interval) {
                        if ($interval['startMin'] < $reach) {
                            $errors[] = "student {$studentId} has overlapping sessions on {$day}";

                            continue 3;
                        }
                        $reach = max($reach, $interval['endMin']);
                    }
                }
            }
        }

        return $errors;
    }

    /**
     * @return list<string>
     */
    public function detectRoomCapacityErrorsForPlan(string $planId): array
    {
        $rows = Seats::join(DB::table('schedule_sessions as lecture')
            ->join('rooms as r', 'r.id', '=', 'lecture.room_id')
            ->where('lecture.schedule_plan_id', $planId), type: 'left')
            ->selectRaw('lecture.id as session_id, r.capacity as room_capacity, COUNT(seat_section.id) as assigned_count')
            ->groupBy('lecture.id', 'r.capacity')
            ->havingRaw('COUNT(seat_section.id) > r.capacity')
            ->get();

        $errors = [];
        foreach ($rows as $row) {
            $errors[] = "session {$row->session_id} has {$row->assigned_count} students assigned, exceeding room capacity {$row->room_capacity}";
        }

        return $errors;
    }

    /**
     * @return list<string>
     */
    public function detectStudentEligibilityErrorsForPlan(string $planId): array
    {
        // Only the seats outside a course's years are read back, as plain rows:
        // a term's seats are tens of thousands, and nearly all of them are fine.
        $rows = Seats::join(DB::table('schedule_sessions as lecture')->where('lecture.schedule_plan_id', $planId))
            ->join('course_offerings', 'course_offerings.id', '=', 'lecture.course_offering_id')
            ->join('courses', 'courses.id', '=', 'course_offerings.course_id')
            ->leftJoin('course_constraints', 'course_constraints.course_id', '=', 'courses.id')
            ->join('students', 'students.user_id', '=', 'seat.student_id')
            ->where(fn ($q) => $q
                ->whereColumn('students.year_level', '<', 'course_constraints.min_student_year_level')
                ->orWhereColumn('students.year_level', '>', 'course_constraints.max_student_year_level'))
            ->select(
                'seat.student_id',
                'lecture.id as schedule_session_id',
                'students.year_level',
                'course_constraints.min_student_year_level',
                'course_constraints.max_student_year_level'
            )
            ->get();

        $errors = [];
        foreach ($rows as $row) {
            $min = $row->min_student_year_level !== null ? (int) $row->min_student_year_level : null;
            $max = $row->max_student_year_level !== null ? (int) $row->max_student_year_level : null;
            if ($this->studentSatisfiesYearLevel((int) $row->year_level, $min, $max)) {
                continue;
            }
            $errors[] = "student {$row->student_id} is outside allowed year range for session {$row->schedule_session_id}";
        }

        return $errors;
    }

    /**
     * @return list<string>
     */
    public function detectInstructorWeeklyLoadErrorsForPlan(string $planId, bool $enforceMin = false): array
    {
        $rows = ScheduleSession::query()
            ->where('schedule_plan_id', $planId)
            ->join('course_section_instructors', 'course_section_instructors.id', '=', 'schedule_sessions.section_instructor_id')
            ->join('instructors', 'instructors.id', '=', 'course_section_instructors.instructor_id')
            ->select(array_merge([
                'course_section_instructors.instructor_id',
                'schedule_sessions.start_time',
                'schedule_sessions.end_time',
                'instructors.min_work_hours_per_week',
                'instructors.max_work_hours_per_week',
            ], ['schedule_sessions.week_pattern']))
            ->get();

        // A week's load in each week it differs in, once a lecture alternates
        // (Phase 6, step 6): the maximum holds the busier one, the minimum the quieter.
        $parities = WeekPattern::paritiesOf($rows->map(fn ($row) => WeekPattern::normalize($row->week_pattern ?? null))->all());
        $minutesByInstructor = [];
        $limitsByInstructor = [];
        foreach ($rows as $row) {
            $instructorId = (string) $row->instructor_id;
            if ($instructorId === '') {
                continue;
            }
            $startMin = TimeUtil::toMinutes(substr((string) $row->start_time, 0, 5));
            $endMin = TimeUtil::toMinutes(substr((string) $row->end_time, 0, 5));
            $weeks = WeekPattern::normalize($row->week_pattern ?? null);
            foreach ($parities as $parity) {
                $minutesByInstructor[$instructorId][$parity] = ($minutesByInstructor[$instructorId][$parity] ?? 0)
                    + (WeekPattern::inParity($weeks, $parity) ? max(0, $endMin - $startMin) : 0);
            }
            $limitsByInstructor[$instructorId] = [
                'min' => max(0, (int) $row->min_work_hours_per_week),
                'max' => max(0, (int) $row->max_work_hours_per_week),
            ];
        }

        $errors = [];
        foreach ($minutesByInstructor as $instructorId => $byParity) {
            $minutes = max($byParity);
            $quietest = min($byParity);
            $limits = $limitsByInstructor[$instructorId] ?? ['min' => 0, 'max' => 0];
            $minMinutes = ((int) $limits['min']) * 60;
            $maxMinutes = ((int) $limits['max']) * 60;
            if ($maxMinutes > 0 && $minutes > $maxMinutes) {
                $errors[] = "instructor {$instructorId} weekly load exceeds max ({$minutes}min > {$maxMinutes}min)";
            }
            if ($enforceMin && $minMinutes > 0 && $quietest < $minMinutes) {
                $errors[] = "instructor {$instructorId} weekly load is below minimum ({$quietest}min < {$minMinutes}min)";
            }
        }

        return $errors;
    }

    /**
     * Each course's requirements: prerequisite and co-requisite groups, each
     * group a list of [course id, minimum letter or null].
     *
     * @return array<string, array{prerequisite: list<list<array{0: string, 1: ?string}>>, corequisite: list<list<array{0: string, 1: ?string}>>}>
     */
    private function buildPrerequisitesMap(array $courseIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('strval', $courseIds))));
        if ($ids === []) {
            return [];
        }

        $map = [];
        $rows = CoursePrerequisite::query()
            ->whereIn('course_id', $ids)
            ->orderBy('group_no')
            ->get(['course_id', 'prerequisite_course_id', 'type', 'group_no', 'min_grade']);
        foreach ($rows as $row) {
            $type = $row->type === 'corequisite' ? 'corequisite' : 'prerequisite';
            $map[(string) $row->course_id][$type][(int) $row->group_no][] = [
                (string) $row->prerequisite_course_id,
                $row->min_grade !== null ? (string) $row->min_grade : null,
            ];
        }

        return $map;
    }

    /**
     * Each student's results: the courses they passed, with the best total
     * they passed each with, wherever and whenever it was marked; and, of the
     * terms before the given one, the courses they passed and the ones they
     * failed without passing them since. A pass is read on the student's own
     * scale: its letter's say (P and EX pass, W does not), else the total
     * against its pass mark. It counts wherever it was marked, in force or
     * archived since (Phase 6, step 5). Read for the students given (by id,
     * with their programme).
     *
     * @param  array<string, ?string>  $programOf
     * @return array{0: array<string, array<string, float>>, 1: array<string, array<string, float>>, 2: array<string, array<string, true>>}
     */
    private function buildResultsMap(array $programOf, ?Semester $term = null): array
    {
        $passed = [];
        $passedBefore = [];
        $failedBefore = [];
        $starts = $term?->start_date !== null ? Carbon::parse($term->start_date)->toDateString() : null;
        // One complete grade per student per subject; before that migration, the graded seats.
        $rows = DB::table('final_grades as grade')
            ->leftJoin('semesters as taken', 'taken.id', '=', 'grade.semester_id')
            ->whereNotNull('grade.graded_at')
            ->get(['grade.student_id', 'grade.course_id', 'grade.letter as letter_grade', 'grade.total', 'taken.start_date']);

        foreach ($rows as $row) {
            $studentId = (string) $row->student_id;
            $courseId = (string) ($row->course_id ?? '');
            if (! array_key_exists($studentId, $programOf) || $courseId === '') {
                continue;
            }
            $earlier = $starts !== null && $row->start_date !== null && substr((string) $row->start_date, 0, 10) < $starts;
            $scheme = $this->scales->forProgram($programOf[$studentId]);
            if ($this->scales->passes($scheme, $row->letter_grade, (float) $row->total)) {
                $passed[$studentId][$courseId] = max($passed[$studentId][$courseId] ?? 0.0, (float) $row->total);
                if ($earlier) {
                    $passedBefore[$studentId][$courseId] = max($passedBefore[$studentId][$courseId] ?? 0.0, (float) $row->total);
                }
            } elseif ($earlier) {
                $failedBefore[$studentId][$courseId] = true;
            }
        }

        return [$passed, $passedBefore, $failedBefore];
    }

    /**
     * Each student's lectures in these versions, as the seating weighs them.
     * Plain rows: a term's seats are tens of thousands.
     *
     * @param  list<string>  $planIds
     * @return array<string, list<array{day: string, startMin: int, endMin: int, weeks: string}>>
     */
    private function weeksIn(array $planIds): array
    {
        $map = [];
        $rows = Seats::join(DB::table('schedule_sessions as lecture')->whereIn('lecture.schedule_plan_id', $planIds))
            ->get(['seat.student_id', 'lecture.day_value', 'lecture.start_time', 'lecture.end_time', 'lecture.week_pattern']);
        foreach ($rows as $row) {
            $map[(string) $row->student_id][] = [
                'day' => DayMapping::toLong((string) $row->day_value),
                'startMin' => TimeUtil::toMinutes(substr((string) $row->start_time, 0, 5)),
                'endMin' => TimeUtil::toMinutes(substr((string) $row->end_time, 0, 5)),
                'weeks' => WeekPattern::normalize($row->week_pattern ?? null),
            ];
        }

        return $map;
    }

    /**
     * Whether a student may take a course: every prerequisite group has a
     * course they passed (with the minimum letter where one is asked, on
     * their own scale), and every co-requisite group has one they passed or
     * that this timetable offers, to be taken alongside. A course whose pass
     * counts for a required one (an equivalency) does as well as it.
     *
     * @param  array<string, array<string, float>>  $passedByStudent
     * @param  array<string, true>  $inThisPlan
     * @param  array<string, list<string>>  $countsFor  course id => courses whose pass counts for it
     */
    private function studentSatisfiesPrerequisites(
        string $studentId,
        string $courseId,
        array $passedByStudent,
        array $prerequisitesByCourse,
        ?string $programId = null,
        array $inThisPlan = [],
        array $countsFor = [],
    ): bool {
        $required = $prerequisitesByCourse[$courseId] ?? [];
        if ($required === []) {
            return true;
        }
        $passed = $passedByStudent[$studentId] ?? [];
        $scheme = null;

        foreach ($required['prerequisite'] ?? [] as $group) {
            $met = false;
            foreach ($group as [$id, $min]) {
                // The best total among the course and its equivalents.
                $best = null;
                foreach ([$id, ...($countsFor[$id] ?? [])] as $candidate) {
                    if (isset($passed[$candidate])) {
                        $best = max($best ?? $passed[$candidate], $passed[$candidate]);
                    }
                }
                if ($best === null) {
                    continue;
                }
                if ($min !== null) {
                    $scheme ??= $this->scales->forProgram($programId);
                    $floor = $this->requirements->minMarkFor($scheme, $min);
                    if ($floor !== null && $best < $floor) {
                        continue;
                    }
                }
                $met = true;
                break;
            }
            if (! $met) {
                return false;
            }
        }

        foreach ($required['corequisite'] ?? [] as $group) {
            $met = false;
            foreach ($group as [$id]) {
                foreach ([$id, ...($countsFor[$id] ?? [])] as $candidate) {
                    if (isset($passed[$candidate]) || isset($inThisPlan[$candidate])) {
                        $met = true;
                        break 2;
                    }
                }
            }
            if (! $met) {
                return false;
            }
        }

        return true;
    }

    private function studentSatisfiesYearLevel(int $yearLevel, ?int $minYear, ?int $maxYear): bool
    {
        if ($minYear !== null && $yearLevel < $minYear) {
            return false;
        }
        if ($maxYear !== null && $yearLevel > $maxYear) {
            return false;
        }

        return true;
    }

    private function sessionWindow(ScheduleSession $session): array
    {
        return [
            'day' => DayMapping::toLong((string) $session->day_value),
            'startMin' => TimeUtil::toMinutes(substr((string) $session->start_time, 0, 5)),
            'endMin' => TimeUtil::toMinutes(substr((string) $session->end_time, 0, 5)),
            'weeks' => $session->weeks(),
        ];
    }
}
