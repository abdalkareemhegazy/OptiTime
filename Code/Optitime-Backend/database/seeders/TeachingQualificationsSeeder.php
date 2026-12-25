<?php

namespace Database\Seeders;

use App\Models\Course;
use App\Models\Instructor;
use App\Models\InstructorQualifiedCourse;
use App\Models\Specialization;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The courses each seeded teacher can teach, and which parts of them: the
 * teaching profile's list, which the sections screen reads when it suggests a
 * teacher for a section and flags one who is not qualified.
 *
 * Each department's courses go to its own teachers, as a department shares
 * out its teaching:
 * - the theory of the first two years, to assistant professors and
 *   lecturers;
 * - the theory of the later years, to the doctors: professors, associate and
 *   assistant professors, and lecturers with a doctorate;
 * - the labs, to lecturers and teaching assistants;
 * - graduation projects, to professors, associate and assistant professors,
 *   who supervise them;
 * - field training, to lecturers.
 *
 * Within those, a course goes first to the teachers whose field it is (a
 * database course to those in databases, a pavement course to highway
 * engineers), the least loaded first, and then to the least loaded of the
 * others; a teacher still without a course is given the one nearest their
 * field. Each part of a course goes to several teachers: four for a required
 * course's theory, three for an elective's, eight for its labs and for
 * graduation projects. A teacher likes a course in their own field more (4
 * or 5) than one outside it (2 or 3). The draft plans' new electives are
 * listed like any other, since they are tried out before the plans come
 * into force.
 *
 * The university's language courses go to the language staff the faculty's
 * departments host: Arabic, communication skills and the history of Arab
 * science to its Arabic teachers, every English course to its English
 * teachers, in both of the faculty's departments. The university's other two
 * electives, professional ethics and entrepreneurship, are the departments'
 * own, like their courses.
 *
 * Local and testing only, like the teachers. A teacher who already has a
 * list keeps it as it is.
 */
class TeachingQualificationsSeeder extends Seeder
{
    /** How many teachers can give each part of a course. */
    private const PER_COURSE = ['theory' => 4, 'elective' => 3, 'lab' => 8, 'project' => 8, 'training' => 4];

    /**
     * The university's courses (by number) each language's teachers give;
     * every other university course is a department's.
     */
    public const LANGUAGE_COURSES = [
        'arabic' => [91, 94, 98],
        'english' => [92, 93, 95, 85],
    ];

    /**
     * Each department's fields (as its teachers' profiles name them) and the
     * words in a course's English name that make it that field's.
     *
     * @var array<string, array<string, list<string>>>
     */
    public const FIELD_KEYWORDS = [
        'software' => [
            'Databases' => ['Database', 'Big Data', 'Information Retrieval'],
            'Software Engineering' => ['Software Engineering', 'Software Architecture', 'Software Project', 'Graduation Project', 'Systems Analysis'],
            'Artificial Intelligence' => ['Artificial Intelligence', 'Machine Learning', 'Natural Language', 'Computer Vision', 'Generative AI'],
            'Web Development' => ['Web', 'Mobile', 'Game', 'Cloud', 'Visual Programming'],
            'Software Testing and Quality' => ['Testing', 'Quality', 'Secure Software', 'Information Security'],
            'Information Systems' => ['Information Systems', 'Enterprise Resource', 'Blockchain', 'Project Management', 'Innovation', 'Professional Ethics', 'Entrepreneurship'],
            'Algorithms and Data Structures' => ['Algorithm', 'Data Structures', 'Discrete', 'Theory of Computation', 'Compiler', 'Programming', 'Graph Theory', 'Numerical', 'Optimization'],
            'Human-Computer Interaction' => ['Human–Computer', 'User Experience', 'Introduction to Informatics', 'Technical Writing'],
        ],
        'networks' => [
            'Network Security' => ['Security', 'Hacking', 'Forensics', 'Cryptography', 'Professional Ethics'],
            'Distributed Systems' => ['Distributed', 'Parallel', 'Real-Time', 'Operations Research'],
            'Cloud Computing' => ['Cloud', 'Data Center', 'Edge', 'Virtualization', 'Entrepreneurship'],
            'Wireless Communications' => ['Wireless', '5G', 'Signal', 'Information Theory', 'Electronics', 'Circuits', 'Physics', 'Differential Equations'],
            'Operating Systems' => ['Operating Systems', 'Server', 'Programming', 'Data Structures', 'Algorithm', 'Theory of Computation'],
            'Computer Architecture' => ['Architecture', 'Logic', 'Microprocessors', 'Embedded', 'Calculus', 'Linear Algebra'],
            'Internet of Things' => ['Internet of Things', 'IoT', 'Routing', 'Software-Defined', 'Computer Networks', 'Practical Training'],
        ],
        'structures' => [
            'Reinforced Concrete' => ['Reinforced Concrete', 'Prestressed', 'Precast', 'Concrete Design'],
            'Steel Structures' => ['Steel', 'Composite', 'Bridge'],
            'Soil Mechanics and Foundations' => ['Soil', 'Foundation', 'Geology', 'Retaining', 'Hydrology', 'Irrigation'],
            'Structural Analysis' => ['Structural Analysis', 'Matrix', 'Shells', 'Statics', 'Strength of Materials', 'Structural Design Software', 'Structural Engineering', 'Numerical', 'Calculus'],
            'Earthquake Engineering' => ['Earthquake', 'Dynamics', 'Tall Buildings', 'Differential Equations'],
            'Building Materials' => ['Building Materials', 'Concrete Technology', 'Chemistry', 'Repair', 'Sustainable', 'Physics'],
            'Construction Management' => ['Construction', 'Quantity', 'Contracts', 'Project', 'Building Information', 'Field Training', 'Economy', 'Drawing', 'Drafting', 'Architectural', 'Professional Ethics', 'Entrepreneurship'],
        ],
        'transport' => [
            'Highway Engineering' => ['Highway', 'Pavement', 'Road'],
            'Transport Planning' => ['Transportation Planning', 'Public Transportation', 'Urban', 'Sustainable Transport', 'Construction', 'Economy', 'Probability', 'Professional Ethics', 'Entrepreneurship'],
            'Traffic Engineering' => ['Traffic', 'Intelligent Transportation', 'Programming'],
            'Airport Engineering' => ['Airport', 'Port', 'Hydraulics', 'Hydrology', 'Water', 'Irrigation', 'Fluid', 'Environmental'],
            'Railway Engineering' => ['Railway', 'Dynamics', 'Statics', 'Strength of Materials', 'Soil', 'Concrete', 'Steel'],
            'Surveying and GIS' => ['Surveying', 'Geographic', 'Photogrammetry', 'Drafting', 'Drawing', 'Calculus', 'Linear Algebra'],
        ],
        'accounting' => [
            'Financial Accounting' => ['Principles of Accounting', 'Intermediate Accounting', 'Advanced Accounting', 'Financial Reporting', 'Accounting Theory', 'Government Accounting', 'Sustainability Accounting'],
            'Managerial Accounting' => ['Managerial Accounting', 'Cost Accounting', 'Managerial Economics', 'Operations', 'Quality', 'Project'],
            'Auditing' => ['Auditing', 'Forensic', 'Ethics', 'Graduation Research'],
            'Taxation' => ['Tax', 'Law', 'Public Administration'],
            'Finance' => ['Financial Management', 'Investment', 'Financial Statement', 'Risk', 'Economics', 'Statistics', 'Mathematics', 'International Business', 'Entrepreneurship'],
            'Banking' => ['Bank', 'Insurance'],
            'Accounting Information Systems' => ['Information Systems', 'ERP', 'Computer', 'FinTech', 'E-Business', 'E-Commerce', 'Research Methods'],
        ],
        'marketing' => [
            'Digital Marketing' => ['Digital Marketing', 'Social Media', 'E-Business', 'E-Commerce', 'Influencer', 'AI-Driven', 'Computer', 'Information Systems'],
            'Consumer Behaviour' => ['Consumer', 'Customer', 'Services Marketing', 'Organizational Behaviour', 'Psychology', 'Ethics'],
            'Marketing Research' => ['Marketing Research', 'Analytics', 'Statistics', 'Research', 'Mathematics'],
            'Brand Management' => ['Brand', 'Product Development', 'Marketing Management', 'Principles of Marketing', 'Quality', 'Entrepreneurship'],
            'International Marketing' => ['International', 'Economics', 'Supply Chain', 'Strategic', 'Money and Banking', 'Accounting', 'Financial', 'Risk'],
            'Sales Management' => ['Sales', 'Retail', 'Negotiation', 'Human Resource', 'Principles of Management', 'Operations', 'Project', 'Law', 'Public Administration'],
            'Advertising and Promotion' => ['Advertising', 'Communications', 'Public Relations'],
        ],
    ];

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('TeachingQualificationsSeeder qualifies the seeded teachers only, so it runs in local and testing alone.');

            return;
        }

        $setter = User::query()->where('email', 'academics@optitime.local')->value('id');
        $now = now();
        $rows = [];
        $summary = [];
        foreach (CurriculumSeeder::catalogue() as $key => $entry) {
            $department = AcademicStructureSeeder::department($key);
            if (! $department) {
                continue;
            }
            $teachers = $this->teachersOf((string) $department->id);
            if ($teachers->isEmpty()) {
                continue;
            }
            $courses = Course::query()->where('department_id', $department->id)->pluck('id', 'code');
            $parts = $this->parts($entry['courses'], (string) $department->code, $courses, self::FIELD_KEYWORDS[$key] ?? []);
            $held = $this->share($teachers, $parts);

            $fieldOf = $teachers->mapWithKeys(fn (Instructor $t) => [(string) $t->id => (string) $t->specialization_en])->all();
            $numberOf = $teachers->mapWithKeys(fn (Instructor $t) => [(string) $t->id => (string) $t->user?->employee_number])->all();
            $codeOf = $courses->flip()->map(fn ($code) => (string) $code)->all();
            $inField = 0;
            foreach ($held as $teacherId => $byCourse) {
                foreach ($byCourse as $courseId => $components) {
                    $mine = in_array($fieldOf[$teacherId], $parts['fields'][$courseId] ?? [], true);
                    $inField += $mine ? 1 : 0;
                    $rows[] = [
                        'id' => (string) Str::uuid7(),
                        'instructor_id' => $teacherId,
                        'course_id' => $courseId,
                        'components' => json_encode(array_values(array_intersect(Instructor::COMPONENTS, array_keys($components)))),
                        // How much they would like it: more in their own field, the same on every run.
                        'preference' => ($mine ? 4 : 2) + crc32($numberOf[$teacherId].'|'.$codeOf[$courseId]) % 2,
                        'source' => 'set',
                        'set_by' => $setter,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
            $listed = collect($held)->sum(fn (array $byCourse) => count($byCourse));
            $summary[] = [$department->code, $teachers->count(), count($held), $listed, $listed > 0 ? round($inField * 100 / $listed).'%' : '—'];
        }

        [$languageRows, $languageSummary] = $this->languageLists($setter, $now);
        $rows = [...$rows, ...$languageRows];
        $summary = [...$summary, ...$languageSummary];

        DB::transaction(function () use ($rows) {
            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('instructor_qualified_courses')->insert($chunk);
            }
        });

        $this->report($summary);
    }

    /** The specialisation codes of the language staff. */
    private static function languageCodes(): array
    {
        return array_column(AcademicStructureSeeder::LANGUAGES, 0);
    }

    /**
     * The language staff's lists: each faculty's language teachers who have
     * none yet, with their language's courses in each of its departments.
     *
     * @return array{0: list<array<string, mixed>>, 1: list<array{0: string, 1: int, 2: int, 3: int, 4: string}>}
     */
    private function languageLists(?string $setter, mixed $now): array
    {
        $languages = [];
        foreach (AcademicStructureSeeder::LANGUAGES as $language => [$code]) {
            $languages[$code] = $language;
        }
        // Specialisation id => its language.
        $languageOf = Specialization::query()->whereIn('code', array_keys($languages))->pluck('code', 'id')
            ->map(fn (string $code) => $languages[$code])
            ->all();
        if ($languageOf === []) {
            return [[], []];
        }

        $byFaculty = [];
        foreach (CurriculumSeeder::catalogue() as $key => $entry) {
            $byFaculty[$entry['faculty']][$key] = $entry;
        }
        $rows = [];
        $summary = [];
        foreach ($byFaculty as $faculty => $entries) {
            $departments = [];
            foreach (array_keys($entries) as $key) {
                $department = AcademicStructureSeeder::department($key);
                if ($department) {
                    $departments[$key] = $department;
                }
            }
            $teachers = Instructor::query()
                ->whereIn('specialization_id', array_keys($languageOf))
                ->whereHas('user', fn ($query) => $query->whereIn('department_id', collect($departments)->pluck('id'))->where('is_active', true))
                ->with('user:id,employee_number')
                ->get()
                ->sortBy(fn (Instructor $teacher) => (string) $teacher->user?->employee_number)
                ->values();
            $listed = InstructorQualifiedCourse::query()->whereIn('instructor_id', $teachers->pluck('id'))->distinct()->pluck('instructor_id')->map(fn ($id) => (string) $id)->flip();
            $teachers = $teachers->reject(fn (Instructor $teacher) => isset($listed[(string) $teacher->id]))->values();
            if ($teachers->isEmpty()) {
                continue;
            }

            // Each language's courses in every department of the faculty: code => [id, number].
            $courses = [];
            foreach ($entries as $key => $entry) {
                if (! isset($departments[$key])) {
                    continue;
                }
                $ids = Course::query()->where('department_id', $departments[$key]->id)->pluck('id', 'code');
                foreach ($entry['courses'] as $number => $course) {
                    $id = $ids[$departments[$key]->code.$course['suffix']] ?? null;
                    if ($id !== null && in_array($course['origin'], ['university', 'previous'], true)) {
                        $courses[] = [(string) $id, (int) $number, $departments[$key]->code.$course['suffix']];
                    }
                }
            }

            $listedNow = 0;
            foreach ($teachers as $teacher) {
                $language = $languageOf[(string) $teacher->specialization_id];
                $core = $language === 'arabic' ? [91] : [92, 93];
                foreach ($courses as [$courseId, $number, $code]) {
                    if (! in_array($number, self::LANGUAGE_COURSES[$language], true)) {
                        continue;
                    }
                    $rows[] = [
                        'id' => (string) Str::uuid7(),
                        'instructor_id' => (string) $teacher->id,
                        'course_id' => $courseId,
                        'components' => json_encode(['theory']),
                        // Their language's core courses are what they like best.
                        'preference' => in_array($number, $core, true) ? 5 : 4 + crc32($teacher->user?->employee_number.'|'.$code) % 2,
                        'source' => 'set',
                        'set_by' => $setter,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                    $listedNow++;
                }
            }
            $summary[] = [ucfirst((string) $faculty).' language staff', $teachers->count(), $teachers->count(), $listedNow, '100%'];
        }

        return [$rows, $summary];
    }

    /**
     * A department's active teachers who have no list yet, in staff-number order.
     *
     * @return Collection<int, Instructor>
     */
    private function teachersOf(string $departmentId): Collection
    {
        // The language staff the department hosts are given the faculty's language courses apart.
        $language = Specialization::query()->whereIn('code', self::languageCodes())->pluck('id');
        $teachers = Instructor::query()
            ->whereHas('user', fn ($query) => $query->where('department_id', $departmentId)->where('is_active', true))
            ->whereNotIn('specialization_id', $language)
            ->with('user:id,employee_number')
            ->get()
            ->sortBy(fn (Instructor $teacher) => (string) $teacher->user?->employee_number)
            ->values();
        $listed = InstructorQualifiedCourse::query()->whereIn('instructor_id', $teachers->pluck('id'))->distinct()->pluck('instructor_id')->map(fn ($id) => (string) $id)->flip();

        return $teachers->reject(fn (Instructor $teacher) => isset($listed[(string) $teacher->id]))->values();
    }

    /**
     * The parts of a department's courses to share out: [course id, component,
     * who may give it, how many, its fields], and each course's fields.
     *
     * @param  array<int, array<string, mixed>>  $catalogue
     * @param  Collection<string, string>  $courses  code => id
     * @param  array<string, list<string>>  $keywords
     * @return array{parts: list<array{0: string, 1: string, 2: string, 3: int, 4: list<string>}>, fields: array<string, list<string>>}
     */
    private function parts(array $catalogue, string $prefix, Collection $courses, array $keywords): array
    {
        $parts = [];
        $fields = [];
        foreach ($catalogue as $course) {
            $courseId = $courses[$prefix.$course['suffix']] ?? null;
            $language = in_array($course['origin'], ['university', 'previous'], true)
                && in_array((int) $course['number'], array_merge(...array_values(self::LANGUAGE_COURSES)), true);
            if ($courseId === null || $language) {
                continue;
            }
            $courseId = (string) $courseId;
            $mine = [];
            foreach ($keywords as $field => $words) {
                foreach ($words as $word) {
                    if (stripos((string) $course['name_en'], $word) !== false) {
                        $mine[] = $field;
                        break;
                    }
                }
            }
            $fields[$courseId] = $mine;

            if ($course['kind'] === 'project') {
                $parts[] = [$courseId, $course['lab'] > 0 ? 'lab' : 'theory', 'supervisor', self::PER_COURSE['project'], $mine];

                continue;
            }
            if ($course['kind'] === 'training') {
                $parts[] = [$courseId, 'theory', 'trainer', self::PER_COURSE['training'], $mine];

                continue;
            }
            if ($course['theory'] > 0) {
                $elective = ! str_ends_with((string) $course['group'], '_required');
                $parts[] = [$courseId, 'theory', $course['year'] <= 2 ? 'junior' : 'senior', self::PER_COURSE[$elective ? 'elective' : 'theory'], $mine];
            }
            if ($course['lab'] > 0) {
                $parts[] = [$courseId, 'lab', 'lab', self::PER_COURSE['lab'], $mine];
            }
        }

        return ['parts' => $parts, 'fields' => $fields];
    }

    /**
     * Who gives what: each part to the least loaded teachers of its field who
     * may give it, then to the least loaded of the others; then a course for
     * anyone still without one.
     *
     * @param  Collection<int, Instructor>  $teachers
     * @param  array{parts: list<array{0: string, 1: string, 2: string, 3: int, 4: list<string>}>, fields: array<string, list<string>>}  $parts
     * @return array<string, array<string, array<string, true>>> teacher id => course id => components
     */
    private function share(Collection $teachers, array $parts): array
    {
        $doctor = fn (Instructor $t) => in_array($t->academic_rank, ['professor', 'associate_professor', 'assistant_professor'], true)
            || ($t->academic_rank === 'lecturer' && $t->highest_degree === 'phd');
        $pools = [
            'senior' => $teachers->filter($doctor)->values(),
            'junior' => $teachers->whereIn('academic_rank', ['assistant_professor', 'lecturer'])->values(),
            'lab' => $teachers->whereIn('academic_rank', ['lecturer', 'teaching_assistant'])->values(),
            'supervisor' => $teachers->whereIn('academic_rank', ['professor', 'associate_professor', 'assistant_professor'])->values(),
            'trainer' => $teachers->where('academic_rank', 'lecturer')->values(),
        ];
        $field = $teachers->mapWithKeys(fn (Instructor $t) => [(string) $t->id => (string) $t->specialization_en])->all();
        $number = $teachers->mapWithKeys(fn (Instructor $t) => [(string) $t->id => (string) $t->user?->employee_number])->all();
        $load = array_fill_keys(array_keys($field), 0);
        $held = [];
        // Read as it stands at each part: the load grows as parts are given.
        $byLoad = function (Collection $people) use (&$load, $number) {
            return $people->sortBy(fn (Instructor $t) => sprintf('%04d %s', $load[(string) $t->id], $number[(string) $t->id]))->values();
        };

        $holders = [];
        $give = function (Instructor $teacher, string $courseId, string $component) use (&$held, &$load, &$holders) {
            $id = (string) $teacher->id;
            if (! isset($held[$id][$courseId])) {
                $load[$id]++;
            }
            $held[$id][$courseId][$component] = true;
            $holders[$courseId.'|'.$component] = ($holders[$courseId.'|'.$component] ?? 0) + 1;
        };
        $holds = fn (Instructor $teacher, string $courseId, string $component) => isset($held[(string) $teacher->id][$courseId][$component]);

        // Each part to the teachers whose field it is, the least loaded first,
        // before anything goes to anyone outside their field…
        foreach ($parts['parts'] as [$courseId, $component, $pool, $count, $fields]) {
            $ofField = $byLoad($pools[$pool]->filter(fn (Instructor $t) => in_array($field[(string) $t->id], $fields, true)));
            foreach ($ofField->take($count) as $teacher) {
                $give($teacher, $courseId, $component);
            }
        }
        // …then each part made up to its number from the least loaded of the rest.
        foreach ($parts['parts'] as [$courseId, $component, $pool, $count]) {
            $missing = $count - ($holders[$courseId.'|'.$component] ?? 0);
            if ($missing <= 0) {
                continue;
            }
            $others = $byLoad($pools[$pool]->reject(fn (Instructor $t) => isset($held[(string) $t->id][$courseId][$component])));
            foreach ($others->take($missing) as $teacher) {
                if (! $holds($teacher, $courseId, $component)) {
                    $give($teacher, $courseId, $component);
                }
            }
        }

        // Nobody without a course: a part they may give, in their field if
        // one is, and the one with the fewest teachers so far.
        foreach ($teachers as $teacher) {
            $id = (string) $teacher->id;
            if (isset($held[$id])) {
                continue;
            }
            $mayGive = array_values(array_filter($parts['parts'], fn (array $part) => $pools[$part[2]]->contains(fn (Instructor $t) => (string) $t->id === $id)));
            usort($mayGive, fn (array $a, array $b) => [
                in_array($field[$id], $b[4], true),
                $holders[$a[0].'|'.$a[1]] ?? 0,
                $a[0],
            ] <=> [
                in_array($field[$id], $a[4], true),
                $holders[$b[0].'|'.$b[1]] ?? 0,
                $b[0],
            ]);
            if ($mayGive !== []) {
                [$courseId, $component] = $mayGive[0];
                $held[$id][$courseId][$component] = true;
                $holders[$courseId.'|'.$component] = ($holders[$courseId.'|'.$component] ?? 0) + 1;
            }
        }

        return $held;
    }

    /** @param list<array{0: string, 1: int, 2: int, 3: int, 4: string}> $summary */
    private function report(array $summary): void
    {
        if (! $this->command) {
            return;
        }
        if ($summary === []) {
            $this->command->info('Teaching qualifications: every seeded teacher already has a list.');

            return;
        }
        $this->command->table(['Department', 'Teachers without a list', 'Given one', 'Courses listed', 'In their field'], $summary);
        $this->command->info(sprintf(
            '%d courses listed for %d teachers.',
            array_sum(array_column($summary, 3)),
            array_sum(array_column($summary, 2)),
        ));
    }
}
