<?php

namespace Database\Seeders;

use App\Models\Course;
use App\Models\Department;
use App\Models\Program;
use App\Models\StudyPlan;
use App\Models\StudyPlanCourse;
use App\Models\StudyPlanGroup;
use App\Models\User;
use App\Services\Curriculum\CourseRequirements;
use App\Services\Curriculum\StudyPlanReport;
use App\Services\Curriculum\StudyPlans;
use App\Services\Exams\AssessmentSets;
use Carbon\CarbonInterface;
use Database\Seeders\Curriculum\BusinessCurriculum;
use Database\Seeders\Curriculum\CivilCurriculum;
use Database\Seeders\Curriculum\InformaticsCurriculum;
use Database\Seeders\Curriculum\UniversityCourses;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * What each department teaches and in what order: the courses, their
 * prerequisites and co-requisites, the equivalencies between them, and the
 * study plans of every programme.
 *
 * The courses. Every department teaches its own copy of the common years
 * (and of the university's requirements), because a course seats its own
 * department's students; the copies are equivalent, so a student who moves
 * between departments keeps what they passed. Then each department's own
 * courses: the required ones of its last years, a pool of electives, and the
 * graduation project. Each course carries its credit hours apart from its
 * weekly theory and lab hours, its category, its year, a description in both
 * languages, how it is graded, the year it is open from, and the grade
 * components each new term of it starts from.
 *
 * The requirements. Prerequisites in groups, every group needed and any one
 * course of a group enough, some with a minimum letter; co-requisites taken
 * with the course at the latest. None ties a loop.
 *
 * The plans. Three versions for each programme: the 2019 plan, still active
 * for the students admitted until 2023, with the courses the 2024 revision
 * replaced (and equivalencies from them to their successors); the 2024 plan,
 * active for everyone admitted since; and a draft for 2027 with new
 * electives, under review. Each plan has the seven usual groups, its
 * required groups asking for every course and its elective groups for a set
 * number of hours, adding up to the programme's total; every course has its
 * semester. Every plan made here passes its own report with neither an error
 * nor a warning (each prerequisite in the plan and earlier, each co-requisite
 * no later), and the seeder refuses to finish otherwise.
 *
 * Each kind of course has the ready-made set its components came from, for
 * the courses added later.
 *
 * Running it again changes nothing: courses are found by department and
 * code, plans by code, and an equivalency already there (either way round)
 * is kept. A course already there keeps its requirements and its details.
 */
class CurriculumSeeder extends Seeder
{
    /** The faculties' curricula. */
    public const CURRICULA = [InformaticsCurriculum::class, CivilCurriculum::class, BusinessCurriculum::class];

    /** The plans of each programme: year => [status, approved on, note]. */
    public const PLANS = [
        2019 => ['active', '2019-07-15', 'الخطة السابقة، نافذة للطلاب المقبولين بين 2019 و2023.'],
        2024 => ['active', '2024-07-15', 'الخطة النافذة للطلاب المقبولين منذ 2024.'],
        2027 => ['draft', null, 'مسودة تعديل الخطة، قيد المراجعة في مجلس القسم.'],
    ];

    /** Courses alike in two faculties, equivalent both ways: [faculty, number, faculty, number]. */
    public const SHARED = [
        ['informatics', 1, 'civil', 1],
        ['informatics', 5, 'civil', 6],
        ['informatics', 10, 'civil', 11],
        ['informatics', 35, 'civil', 38],
        ['informatics', 36, 'civil', 42],
    ];

    /** One way only: passing the first counts for the second. */
    public const COUNTS_FOR = [
        ['informatics', 3, 'business', 5],
        ['civil', 1, 'business', 3],
        ['informatics', 9, 'civil', 16],
        ['civil', 16, 'business', 8],
    ];

    /** Each course's usual grade components, by kind: [Arabic, English, type, weight, the final exam]. */
    private const COMPONENTS = [
        'theoretical' => [
            ['مذاكرة منتصف الفصل', 'Midterm exam', 'midterm', 30, false],
            ['الوظائف والمشاركة', 'Assignments and participation', 'assignment', 10, false],
            ['الامتحان النهائي', 'Final exam', 'final', 60, true],
        ],
        'mixed' => [
            ['العملي', 'Practical work', 'lab', 30, false],
            ['مذاكرة منتصف الفصل', 'Midterm exam', 'midterm', 20, false],
            ['الامتحان النهائي', 'Final exam', 'final', 50, true],
        ],
        'practical' => [
            ['التقييم المستمر في المخبر', 'Continuous lab assessment', 'lab', 40, false],
            ['مشروع المخبر', 'Lab project', 'project', 20, false],
            ['الامتحان العملي النهائي', 'Final practical exam', 'final', 40, true],
        ],
        'project' => [
            ['تقارير المتابعة', 'Progress reports', 'assignment', 30, false],
            ['العرض والمناقشة', 'Presentation and defence', 'presentation', 30, false],
            ['تقييم المشروع', 'Project evaluation', 'project', 40, true],
        ],
        'training' => [
            ['الحضور والالتزام', 'Attendance and commitment', 'attendance', 20, false],
            ['تقرير التدريب', 'Training report', 'assignment', 50, false],
            ['العرض', 'Presentation', 'presentation', 30, false],
        ],
    ];

    /** The ready-made set each kind of course was given its components from: [Arabic, English]. */
    private const SETS = [
        'theoretical' => ['المقررات النظرية', 'Theoretical courses'],
        'mixed' => ['المقررات النظرية والعملية', 'Courses with theory and practice'],
        'practical' => ['المقررات العملية', 'Practical courses'],
        'project' => ['المشاريع', 'Projects'],
        'training' => ['التدريب العملي', 'Practical training'],
    ];

    private const NOTES = [
        'copy' => 'المقرر نفسه في القسم الآخر من الكلية.',
        'university' => 'متطلب الجامعة نفسه في كلية أخرى.',
        'previous' => 'معادلة الخطة 2024 لمقرر الخطة 2019.',
        'shared' => 'مقرر مماثل في كلية أخرى.',
        'counts_for' => 'يُحتسب لمن نجح في المقرر المعادل، ولا يُحتسب العكس.',
    ];

    /* ---- The catalogue, as written -------------------------------------------------------------- */

    /**
     * Every department's courses, by number: department key => [faculty,
     * curriculum, courses]. A course's code is its department's code and its
     * suffix (its year and number).
     *
     * @return array<string, array{faculty: string, curriculum: class-string, courses: array<int, array<string, mixed>>}>
     */
    public static function catalogue(): array
    {
        $catalogue = [];
        foreach (self::CURRICULA as $curriculum) {
            $faculty = $curriculum::FACULTY;
            foreach ($curriculum::DEPARTMENTS as $key) {
                $courses = [];
                $sources = [
                    'university' => UniversityCourses::COURSES,
                    'common' => $curriculum::COMMON,
                    'major' => $curriculum::MAJORS[$key],
                    'previous' => UniversityCourses::PREVIOUS + $curriculum::PREVIOUS,
                    'draft' => $curriculum::DRAFT[$key] ?? [],
                ];
                foreach ($sources as $origin => $entries) {
                    foreach ($entries as $number => $entry) {
                        if (isset($courses[$number])) {
                            throw new RuntimeException("Course number {$number} is used twice in {$key}.");
                        }
                        $courses[$number] = self::spec($number, $entry, $origin, $faculty);
                    }
                }
                ksort($courses);
                $catalogue[$key] = ['faculty' => $faculty, 'curriculum' => $curriculum, 'courses' => $courses];
            }
        }

        return $catalogue;
    }

    /**
     * One course as written, with what follows from it.
     *
     * @param  array<int, mixed>  $entry
     * @return array<string, mixed>
     */
    private static function spec(int $number, array $entry, string $origin, string $faculty): array
    {
        [$nameAr, $nameEn, $credits, $theory, $lab, $semester, $group, $descriptionAr, $descriptionEn, $options] = $entry;
        if (isset($options['variants'][$faculty])) {
            [$nameAr, $nameEn, $descriptionAr, $descriptionEn] = $options['variants'][$faculty];
        }
        $semester = $options['semesters'][$faculty] ?? $semester;
        $year = (int) ceil($semester / 2);

        return [
            'number' => $number,
            'suffix' => $year.sprintf('%02d', $number),
            'origin' => $origin,
            'name_ar' => $nameAr,
            'name_en' => $nameEn,
            'credits' => $credits,
            'theory' => $theory,
            'lab' => $lab,
            'category' => $theory > 0 && $lab > 0 ? 'mixed' : ($lab > 0 ? 'practical' : 'theoretical'),
            'semester' => $semester,
            'year' => $year,
            'group' => $group,
            'description_ar' => $descriptionAr,
            'description_en' => $descriptionEn,
            'pre' => $options['pre'] ?? [],
            'co' => $options['co'] ?? [],
            'min' => $options['min'] ?? [],
            'grading' => $options['grading'] ?? 'letter',
            'repeatable' => $options['repeatable'] ?? false,
            'kind' => $options['kind'] ?? null,
            'replaces' => $options['replaces'] ?? null,
        ];
    }

    /**
     * The courses of one plan, by number: the 2024 plan has the university's,
     * the common years' and the department's own; the 2019 plan has each
     * course the revision replaced in place of its successor; the 2027 draft
     * adds its new electives.
     *
     * @param  array<int, array<string, mixed>>  $courses
     * @return array<int, array<string, mixed>>
     */
    public static function planCourses(array $courses, int $year): array
    {
        $plan = array_filter($courses, fn (array $course) => in_array($course['origin'], ['university', 'common', 'major'], true)
            || ($course['origin'] === 'draft' && $year >= 2027));
        if ($year < 2024) {
            foreach ($courses as $number => $course) {
                if ($course['origin'] === 'previous') {
                    unset($plan[$course['replaces']]);
                    $plan[$number] = $course;
                }
            }
        }
        ksort($plan);

        return $plan;
    }

    /**
     * A plan's groups: type => [Arabic name, English name, the hours asked
     * for, its courses]. A required group asks for all of its courses, an
     * elective one for the curriculum's hours.
     *
     * @param  array<int, array<string, mixed>>  $courses  the plan's
     * @param  class-string  $curriculum
     * @return array<string, array{0: string, 1: string, 2: int, 3: array<int, array<string, mixed>>}>
     */
    public static function planGroups(array $courses, string $curriculum): array
    {
        $groups = [];
        foreach (StudyPlans::DEFAULT_NAMES as $type => [$nameAr, $nameEn]) {
            $mine = array_filter($courses, fn (array $course) => $course['group'] === $type);
            if ($mine === []) {
                continue;
            }
            $hours = StudyPlanGroup::isRequired($type)
                ? array_sum(array_column($mine, 'credits'))
                : $curriculum::ELECTIVE_HOURS[$type];
            $groups[$type] = [$nameAr, $nameEn, $hours, $mine];
        }

        return $groups;
    }

    /* ---- Writing it ------------------------------------------------------------------------------ */

    public function run(): void
    {
        $catalogue = self::catalogue();
        $departments = [];
        $programs = [];
        foreach (array_keys($catalogue) as $key) {
            $department = AcademicStructureSeeder::department($key);
            $program = $department?->programs()->orderBy('created_at')->orderBy('code')->first();
            if (! $department || ! $program) {
                throw new RuntimeException("CurriculumSeeder needs the {$key} department and its programme (AcademicStructureSeeder) first. Run `php artisan db:seed`.");
            }
            $departments[$key] = $department;
            $programs[$key] = $program;
        }

        $summary = DB::transaction(function () use ($catalogue, $departments, $programs) {
            $now = now();
            $this->sets();
            [$ids, $made] = $this->courses($catalogue, $departments, $now);
            $requirements = $this->requirements($catalogue, $ids, $made, $now);
            $equivalencies = $this->equivalencies($catalogue, $ids, $now);
            $plans = $this->plans($catalogue, $ids, $programs);

            // The catalogue as a whole: no requirement may tie courses into a loop.
            $requirementsService = app(CourseRequirements::class);
            $knots = $requirementsService->loops($requirementsService->edges());
            if ($knots !== []) {
                throw new RuntimeException('CurriculumSeeder would tie requirements into a loop: '.json_encode($knots));
            }

            return ['made' => $made, 'requirements' => $requirements, 'equivalencies' => $equivalencies, 'plans' => $plans];
        });

        $this->report($catalogue, $departments, $summary);
    }

    /** The ready-made sets beside the ones every installation has; a name already there is left as it is. */
    private function sets(): void
    {
        AssessmentSets::addMissing(array_map(fn (string $kind, array $name) => [
            'name_ar' => $name[0],
            'name_en' => $name[1],
            'items' => array_map(fn (array $item) => [
                'name_ar' => $item[0],
                'name_en' => $item[1],
                'type' => $item[2],
                'weight' => $item[3],
                'max_mark' => $item[3],
                'is_final_exam' => $item[4],
            ], self::COMPONENTS[$kind]),
        ], array_keys(self::SETS), self::SETS));
    }

    /**
     * Each department's courses, with their year limits and grade components;
     * a course already there (by department and code) is left as it is.
     *
     * @param  array<string, array<string, mixed>>  $catalogue
     * @param  array<string, Department>  $departments
     * @return array{0: array<string, array<int, string>>, 1: array<string, array<int, bool>>} ids and which were made
     */
    private function courses(array $catalogue, array $departments, CarbonInterface $now): array
    {
        $ids = [];
        $made = [];
        $courses = [];
        $constraints = [];
        $components = [];
        foreach ($catalogue as $key => $entry) {
            $department = $departments[$key];
            $existing = Course::query()->where('department_id', $department->id)->pluck('id', 'code')->all();
            foreach ($entry['courses'] as $number => $course) {
                $code = $department->code.$course['suffix'];
                if (isset($existing[$code])) {
                    $ids[$key][$number] = (string) $existing[$code];
                    $made[$key][$number] = false;

                    continue;
                }
                $id = (string) Str::uuid7();
                $ids[$key][$number] = $id;
                $made[$key][$number] = true;
                $courses[] = [
                    'id' => $id,
                    'department_id' => $department->id,
                    'code' => $code,
                    'name_ar' => $course['name_ar'],
                    'name_en' => $course['name_en'],
                    // The weekly time a section takes: its lecture, else its lab.
                    'required_hours' => $course['theory'] > 0 ? $course['theory'] : $course['lab'],
                    'room_consumed_hours' => $course['theory'] > 0 ? $course['theory'] : null,
                    'lab_consumed_hours' => $course['lab'] > 0 ? $course['lab'] : null,
                    'has_lab_component' => $course['lab'] > 0,
                    'credit_hours' => $course['credits'],
                    'category' => $course['category'],
                    'level' => $course['year'],
                    'description_ar' => $course['description_ar'],
                    'description_en' => $course['description_en'],
                    'grading_mode' => $course['grading'],
                    'is_repeatable' => $course['repeatable'],
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                // Open from its own year; a university elective from the first.
                $constraints[] = [
                    'id' => (string) Str::uuid7(),
                    'course_id' => $id,
                    'min_student_year_level' => $course['group'] === 'university_elective' ? 1 : $course['year'],
                    'max_student_year_level' => null,
                    'notes' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                foreach (self::COMPONENTS[$course['kind'] ?? $course['category']] as $sort => [$nameAr, $nameEn, $type, $weight, $final]) {
                    $components[] = [
                        'id' => (string) Str::uuid7(),
                        'course_id' => $id,
                        'name_ar' => $nameAr,
                        'name_en' => $nameEn,
                        'type' => $type,
                        'weight' => $weight,
                        'max_mark' => $weight,
                        'is_final_exam' => $final,
                        'sort' => $sort + 1,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
        }

        foreach (['courses' => $courses, 'course_constraints' => $constraints, 'course_assessment_components' => $components] as $table => $rows) {
            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table($table)->insert($chunk);
            }
        }

        return [$ids, $made];
    }

    /**
     * The prerequisites and co-requisites of the courses made now, each kind
     * in its groups.
     *
     * @param  array<string, array<string, mixed>>  $catalogue
     * @param  array<string, array<int, string>>  $ids
     * @param  array<string, array<int, bool>>  $made
     * @return array{prerequisite: int, corequisite: int}
     */
    private function requirements(array $catalogue, array $ids, array $made, CarbonInterface $now): array
    {
        $rows = [];
        $counts = ['prerequisite' => 0, 'corequisite' => 0];
        foreach ($catalogue as $key => $entry) {
            foreach ($entry['courses'] as $number => $course) {
                if (! $made[$key][$number]) {
                    continue;
                }
                foreach (['prerequisite' => $course['pre'], 'corequisite' => $course['co']] as $type => $groups) {
                    foreach (array_values($groups) as $g => $group) {
                        foreach ((array) $group as $required) {
                            $requiredId = $ids[$key][$required] ?? throw new RuntimeException("{$key} {$number} requires {$required}, which is not in its catalogue.");
                            $rows[] = [
                                'id' => (string) Str::uuid7(),
                                'course_id' => $ids[$key][$number],
                                'prerequisite_course_id' => $requiredId,
                                'type' => $type,
                                'group_no' => $g + 1,
                                'min_grade' => $type === 'prerequisite' ? ($course['min'][$required] ?? null) : null,
                                'created_at' => $now,
                            ];
                            $counts[$type]++;
                        }
                    }
                }
            }
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('course_prerequisites')->insert($chunk);
        }

        return $counts;
    }

    /**
     * The equivalencies: each department's copy of a common course with the
     * other department's, each university course with its copies in the other
     * faculties, each course of the 2019 plans with its successor, and the
     * shared and one-way ones written above. A pair already there either way
     * round is kept as it is.
     *
     * @param  array<string, array<string, mixed>>  $catalogue
     * @param  array<string, array<int, string>>  $ids
     */
    private function equivalencies(array $catalogue, array $ids, CarbonInterface $now): int
    {
        $pairs = [];
        $add = function (string $courseId, string $equivalentId, bool $both, string $note) use (&$pairs) {
            $key = min($courseId, $equivalentId).'|'.max($courseId, $equivalentId);
            $pairs[$key] ??= [$courseId, $equivalentId, $both, self::NOTES[$note]];
        };

        $keys = array_keys($catalogue);
        foreach ($keys as $i => $a) {
            foreach (array_slice($keys, $i + 1) as $b) {
                $sameFaculty = $catalogue[$a]['faculty'] === $catalogue[$b]['faculty'];
                foreach ($catalogue[$a]['courses'] as $number => $course) {
                    $other = $catalogue[$b]['courses'][$number] ?? null;
                    if ($other === null || $course['origin'] === 'major' || $course['origin'] === 'draft') {
                        continue;
                    }
                    if ($sameFaculty) {
                        $add($ids[$a][$number], $ids[$b][$number], true, 'copy');
                    } elseif (isset(UniversityCourses::COURSES[$number]) || isset(UniversityCourses::PREVIOUS[$number])) {
                        // The same university course, unless a faculty teaches it as its own (Business English).
                        if ($course['name_en'] === $other['name_en']) {
                            $add($ids[$a][$number], $ids[$b][$number], true, 'university');
                        }
                    }
                }
            }
            foreach ($catalogue[$a]['courses'] as $number => $course) {
                if ($course['replaces'] !== null) {
                    $add($ids[$a][$course['replaces']], $ids[$a][$number], true, 'previous');
                }
            }
        }

        $byFaculty = [];
        foreach ($catalogue as $key => $entry) {
            $byFaculty[$entry['faculty']][] = $key;
        }
        foreach (self::SHARED as [$facultyA, $numberA, $facultyB, $numberB]) {
            foreach ($byFaculty[$facultyA] as $a) {
                foreach ($byFaculty[$facultyB] as $b) {
                    $add($ids[$a][$numberA], $ids[$b][$numberB], true, 'shared');
                }
            }
        }
        foreach (self::COUNTS_FOR as [$fromFaculty, $fromNumber, $toFaculty, $toNumber]) {
            foreach ($byFaculty[$fromFaculty] as $from) {
                foreach ($byFaculty[$toFaculty] as $to) {
                    // Passing the equivalent course counts for the course.
                    $add($ids[$to][$toNumber], $ids[$from][$fromNumber], false, 'counts_for');
                }
            }
        }

        $kept = [];
        foreach (DB::table('course_equivalencies')->get(['course_id', 'equivalent_course_id']) as $row) {
            $kept[min((string) $row->course_id, (string) $row->equivalent_course_id).'|'.max((string) $row->course_id, (string) $row->equivalent_course_id)] = true;
        }
        $rows = [];
        foreach ($pairs as $key => [$courseId, $equivalentId, $both, $note]) {
            if (isset($kept[$key])) {
                continue;
            }
            $rows[] = [
                'id' => (string) Str::uuid7(),
                'course_id' => $courseId,
                'equivalent_course_id' => $equivalentId,
                'is_bidirectional' => $both,
                'notes' => $note,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('course_equivalencies')->insert($chunk);
        }

        return count($rows);
    }

    /**
     * Each programme's three plans. A plan already there (by code) is left as
     * it is; one made now must pass its report without an error or a warning.
     *
     * @param  array<string, array<string, mixed>>  $catalogue
     * @param  array<string, array<int, string>>  $ids
     * @param  array<string, Program>  $programs
     * @return list<array{code: string, made: bool}>
     */
    private function plans(array $catalogue, array $ids, array $programs): array
    {
        $approver = User::query()->where('email', 'academics@optitime.local')->value('id');
        $reports = app(StudyPlanReport::class);
        $out = [];
        foreach ($catalogue as $key => $entry) {
            $program = $programs[$key];
            $previous = null;
            foreach (self::PLANS as $year => [$status, $approvedOn, $note]) {
                $code = substr((string) $program->code, 0, 24).'-'.$year;
                $plan = StudyPlan::query()->where('code', $code)->first();
                if ($plan) {
                    $previous = $plan;
                    $out[] = ['code' => $code, 'made' => false];

                    continue;
                }

                $groups = self::planGroups(self::planCourses($entry['courses'], $year), $entry['curriculum']);
                $total = array_sum(array_column($groups, 2));
                if ($total !== (int) $program->total_credit_hours) {
                    throw new RuntimeException("The {$code} plan asks for {$total} credit hours; its programme for {$program->total_credit_hours}.");
                }

                $plan = StudyPlan::query()->create([
                    'program_id' => $program->id,
                    'code' => $code,
                    'name_ar' => 'خطة '.$program->name_ar.' '.$year,
                    'name_en' => $program->name_en.' study plan '.$year,
                    'effective_from_year' => $year,
                    'total_credit_hours' => $total,
                    'status' => $status,
                    'notes' => $note,
                    'cloned_from_id' => $previous?->id,
                    'approved_by' => $status === 'active' ? $approver : null,
                    'approved_at' => $approvedOn ? Carbon::parse($approvedOn.' 10:00') : null,
                ]);
                $sort = 0;
                foreach ($groups as $type => [$nameAr, $nameEn, $hours, $courses]) {
                    $group = StudyPlanGroup::query()->create([
                        'study_plan_id' => $plan->id,
                        'type' => $type,
                        'name_ar' => $nameAr,
                        'name_en' => $nameEn,
                        'min_credit_hours' => $hours,
                        'sort' => ++$sort,
                    ]);
                    // In the order a student meets them.
                    uasort($courses, fn (array $a, array $b) => [$a['semester'], $a['number']] <=> [$b['semester'], $b['number']]);
                    $place = 0;
                    foreach ($courses as $number => $course) {
                        StudyPlanCourse::query()->create([
                            'study_plan_id' => $plan->id,
                            'study_plan_group_id' => $group->id,
                            'course_id' => $ids[$key][$number],
                            'recommended_level' => $course['year'],
                            'recommended_semester' => $course['semester'],
                            'sort' => ++$place,
                        ]);
                    }
                }

                // The plan's own report, as the plans screen shows it.
                $report = $reports->of($plan->fresh());
                if ($report['errors'] !== [] || $report['warnings'] !== []) {
                    throw new RuntimeException("The {$code} plan does not pass its report: ".json_encode(
                        ['errors' => $report['errors'], 'warnings' => $report['warnings']],
                        JSON_UNESCAPED_UNICODE,
                    ));
                }

                $previous = $plan;
                $out[] = ['code' => $code, 'made' => true];
            }
        }

        return $out;
    }

    /**
     * @param  array<string, array<string, mixed>>  $catalogue
     * @param  array<string, Department>  $departments
     * @param  array<string, mixed>  $summary
     */
    private function report(array $catalogue, array $departments, array $summary): void
    {
        if (! $this->command) {
            return;
        }

        $rows = [];
        foreach ($catalogue as $key => $entry) {
            $department = $departments[$key];
            $byOrigin = collect($entry['courses'])->countBy('origin');
            $rows[] = [
                $department->code.' — '.$department->name_en,
                count($entry['courses']),
                count(array_filter($summary['made'][$key])),
                sprintf('%d / %d / %d', ($byOrigin['university'] ?? 0) + ($byOrigin['common'] ?? 0), $byOrigin['major'] ?? 0, ($byOrigin['previous'] ?? 0) + ($byOrigin['draft'] ?? 0)),
                implode(', ', array_map(fn (int $year) => (string) $year, array_keys(self::PLANS))),
            ];
        }
        $this->command->table(['Department', 'Courses', 'New', 'Common / Own / 2019 and 2027 only', 'Plans'], $rows);
        $made = collect($summary['plans'])->where('made', true)->count();
        $this->command->info(sprintf(
            '%d courses; %d prerequisites and %d co-requisites, %d equivalencies made; %d study plans (%d new), each passing its report.',
            array_sum(array_map(fn (array $entry) => count($entry['courses']), $catalogue)),
            $summary['requirements']['prerequisite'],
            $summary['requirements']['corequisite'],
            $summary['equivalencies'],
            count($summary['plans']),
            $made,
        ));
    }
}
