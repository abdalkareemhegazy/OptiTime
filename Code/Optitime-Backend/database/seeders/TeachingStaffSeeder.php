<?php

namespace Database\Seeders;

use App\Models\CourseOffering;
use App\Models\CourseSection;
use App\Models\CourseSectionInstructor;
use App\Models\Department;
use App\Models\Instructor;
use App\Models\InstructorAvailabilityCell;
use App\Models\InstructorAvailabilityProfile;
use App\Models\Role;
use App\Models\Semester;
use App\Models\ScheduleSetting;
use App\Models\Specialization;
use App\Models\User;
use App\Models\UserSetting;
use App\Scheduling\DayMapping;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * The teaching staff, when each of them can teach, and what they teach.
 *
 * Two grades, because the timetable turns on the difference. A doctor (د.)
 * gives the theory lecture to the whole year; an engineer (م.) takes the
 * smaller practical groups in a lab. Sections are assigned on exactly that
 * basis, so a lab never lands on somebody who does not run labs and a lecture
 * never lands on somebody who only runs labs.
 *
 * Availability matters more than it looks. Every instructor here gets a profile
 * with real gaps in it — one teaches mornings only, another is in on two days a
 * week, another cannot take a Thursday. A generator given staff who are all
 * free all week has no constraint to satisfy and produces a timetable that
 * tells you nothing about whether it works.
 *
 * Every account shares one password, which is why this refuses to run outside
 * local and testing: fifty-four accounts that can all be signed into with the
 * same string have no business in a live installation.
 */
class TeachingStaffSeeder extends Seeder
{
    /** The week's teachable slots, worked out once from the schedule settings. */
    private ?array $slots = null;

    /**
     * The contract somebody starts on, before there is any teaching to measure.
     *
     * Kept in step with `PATTERNS`: a contract for more hours than somebody is
     * ever in would be one nobody could meet. These are only a starting point,
     * though — once the sections have been handed out, `reconcileContracts()`
     * settles each contract against the teaching that person actually has.
     *
     * @var array<string, array{min:int, max:int}>
     */
    private const LOADS = [
        'mornings' => ['min' => 8, 'max' => 16],
        'afternoons' => ['min' => 7, 'max' => 14],
        'early_week' => ['min' => 8, 'max' => 16],
        'late_week' => ['min' => 8, 'max' => 16],
        'alternating' => ['min' => 7, 'max' => 14],
        'part_time' => ['min' => 3, 'max' => 6],
        'full_week' => ['min' => 10, 'max' => 20],
        'midday' => ['min' => 9, 'max' => 18],
    ];

    /**
     * The hours somebody is in, per day.
     *
     * Each is day => [from, to]. A slot inside one of these windows is written
     * as `preferred`; every other teaching slot in the week is written as
     * `unavailable`, so a week is stated in full rather than leaving the
     * generator to guess at the gaps.
     *
     * @var array<string, array<string, array{0:string,1:string}>>
     */
    public const PATTERNS = [
        // In every morning, gone by lunch.
        'mornings' => [
            'sun' => ['08:00', '12:00'],
            'mon' => ['08:00', '12:00'],
            'tue' => ['08:00', '12:00'],
            'wed' => ['08:00', '12:00'],
        ],
        // Comes in after lunch.
        'afternoons' => [
            'sun' => ['13:00', '16:00'],
            'mon' => ['13:00', '16:00'],
            'tue' => ['13:00', '16:00'],
            'wed' => ['13:00', '16:00'],
            'thu' => ['13:00', '16:00'],
        ],
        // The first half of the week only.
        'early_week' => [
            'sun' => ['08:00', '16:00'],
            'mon' => ['08:00', '16:00'],
            'tue' => ['08:00', '13:00'],
        ],
        // The second half of the week only.
        'late_week' => [
            'tue' => ['10:00', '16:00'],
            'wed' => ['08:00', '16:00'],
            'thu' => ['08:00', '14:00'],
        ],
        // Three days on, two days off.
        'alternating' => [
            'sun' => ['09:00', '15:00'],
            'tue' => ['09:00', '15:00'],
            'thu' => ['09:00', '15:00'],
        ],
        // Two days, and not much of them: somebody with a practice outside.
        'part_time' => [
            'mon' => ['09:00', '13:00'],
            'wed' => ['09:00', '13:00'],
        ],
        // In all week, and says so.
        'full_week' => [
            'sun' => ['08:00', '16:00'],
            'mon' => ['08:00', '16:00'],
            'tue' => ['08:00', '16:00'],
            'wed' => ['08:00', '16:00'],
            'thu' => ['08:00', '16:00'],
        ],
        // Around the middle of the day, every day.
        'midday' => [
            'sun' => ['10:00', '15:00'],
            'mon' => ['10:00', '15:00'],
            'tue' => ['10:00', '15:00'],
            'wed' => ['10:00', '15:00'],
            'thu' => ['10:00', '15:00'],
        ],
    ];

    /**
     * Department code => its doctors and its engineers.
     *
     * Each person: [name, email local part, availability pattern].
     *
     * @var array<string, array<string, array<int, array{0:string,1:string,2:string}>>>
     */
    public const STAFF = [
        'software' => [
            'doctors' => [
                ['د. لؤي الأتاسي', 'louay.atassi', 'mornings'],
                ['د. ميساء قباني', 'maysaa.kabbani', 'afternoons'],
                ['د. بشار الخطيب', 'bashar.khatib', 'early_week'],
                ['د. رامي شعبان', 'rami.shaaban', 'late_week'],
                ['د. هبة درويش', 'heba.darwish', 'midday'],
            ],
            'engineers' => [
                ['م. ديما الشامي', 'dima.shami', 'full_week'],
                ['م. كرم عنتابي', 'karam.antabi', 'alternating'],
                ['م. لمى سرميني', 'lama.sarmini', 'mornings'],
                ['م. عمار الزين', 'ammar.zein', 'afternoons'],
            ],
        ],
        'networks' => [
            'doctors' => [
                ['د. فادي مرعي', 'fadi.marii', 'early_week'],
                ['د. سوسن الحمصي', 'sawsan.homsi', 'midday'],
                ['د. نزار العظمة', 'nizar.azmeh', 'part_time'],
                ['د. ريما بيطار', 'rima.bitar', 'afternoons'],
                ['د. عصام الجندي', 'issam.jundi', 'late_week'],
            ],
            'engineers' => [
                ['م. راما الدالاتي', 'rama.dalati', 'mornings'],
                ['م. هيثم النابلسي', 'haitham.nabulsi', 'full_week'],
                ['م. جنى الكردي', 'jana.kurdi', 'alternating'],
                ['م. مالك الطويل', 'malek.tawil', 'late_week'],
            ],
        ],
        'structures' => [
            'doctors' => [
                ['د. مازن الشهابي', 'mazen.shihabi', 'mornings'],
                ['د. لينا الصفدي', 'lina.safadi', 'alternating'],
                ['د. وائل الكيالي', 'wael.kayali', 'full_week'],
                ['د. غادة عبد الله', 'ghada.abdallah', 'part_time'],
                ['د. سمير حمدان', 'samir.hamdan', 'early_week'],
            ],
            'engineers' => [
                ['م. يارا الصباغ', 'yara.sabbagh', 'midday'],
                ['م. فراس المصري', 'firas.masri', 'afternoons'],
                ['م. علياء السمان', 'alia.samman', 'late_week'],
                ['م. نبيل حورية', 'nabil.hourieh', 'mornings'],
            ],
        ],
        'transport' => [
            'doctors' => [
                ['د. طارق الزعيم', 'tarek.zaim', 'late_week'],
                ['د. نور الدين السباعي', 'nureddin.sibai', 'mornings'],
                ['د. رهام الملا', 'reham.mulla', 'midday'],
                ['د. أيهم قرقوط', 'ayham.karkout', 'early_week'],
                ['د. دينا الحكيم', 'dina.hakim', 'part_time'],
            ],
            'engineers' => [
                ['م. زينة الخوري', 'zeina.khoury', 'alternating'],
                ['م. مهند اللحام', 'mohannad.lahham', 'full_week'],
                ['م. سارة البارودي', 'sara.baroudi', 'afternoons'],
                ['م. أنس الشيخ', 'anas.sheikh', 'mornings'],
            ],
        ],
        'accounting' => [
            'doctors' => [
                ['د. جمانة العلبي', 'jumana.alabi', 'mornings'],
                ['د. وسيم الشربجي', 'wassim.sharabi', 'afternoons'],
                ['د. ميادة الحموي', 'mayada.hamwi', 'full_week'],
                ['د. خلدون الرفاعي', 'khaldoun.rifai', 'alternating'],
                ['د. رانيا زيتون', 'rania.zeitoun', 'late_week'],
            ],
            'engineers' => [
                ['م. ندى الميداني', 'nada.midani', 'early_week'],
                ['م. رائد الحلواني', 'raed.halwani', 'midday'],
                ['م. سلمى القصير', 'salma.kassir', 'part_time'],
                ['م. باسل الأشقر', 'basel.ashkar', 'mornings'],
            ],
        ],
        'marketing' => [
            'doctors' => [
                ['د. بسام الجابري', 'bassam.jabri', 'midday'],
                ['د. شذا العمري', 'shatha.omari', 'early_week'],
                ['د. غياث الترك', 'ghiath.turk', 'afternoons'],
                ['د. منال الدباس', 'manal.dabbas', 'full_week'],
                ['د. تامر الحلاق', 'tamer.hallak', 'alternating'],
            ],
            'engineers' => [
                ['م. تالا الصايغ', 'tala.sayegh', 'late_week'],
                ['م. يزن المهايني', 'yazan.mahayni', 'mornings'],
                ['م. روان الحفار', 'rawan.haffar', 'part_time'],
                ['م. حسام الدقاق', 'hussam.dakkak', 'midday'],
            ],
        ],
    ];

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->error(
                'TeachingStaffSeeder gives every account the same password. Refusing to run in '.app()->environment().'.'
            );

            return;
        }

        $password = (string) env('INSTRUCTOR_PASSWORD', 'optitime-instructor');
        $hash = Hash::make($password);
        $roleId = Role::query()->where('code', 'instructor')->value('id');
        if (! $roleId) {
            $this->command?->error('The instructor role does not exist. Run RbacSeeder first.');

            return;
        }

        $made = ['doctors' => 0, 'engineers' => 0, 'cells' => 0];
        /** @var array<string, array<string, array<int, Instructor>>> $byDepartment */
        $byDepartment = [];

        foreach (self::STAFF as $departmentCode => $grades) {
            $department = Department::query()->where('code', $departmentCode)->first();
            if (! $department) {
                $this->command?->warn("No {$departmentCode} department; its staff were skipped.");

                continue;
            }

            $specializationCode = AcademicStructureSeeder::specializationFor($departmentCode);
            $specializationId = Specialization::query()->where('code', $specializationCode)->value('id');

            foreach ($grades as $grade => $people) {
                foreach ($people as [$name, $emailLocal, $pattern]) {
                    $load = self::LOADS[$pattern] ?? ['min' => 6, 'max' => 12];

                    $instructor = $this->person(
                        $name,
                        $emailLocal.'@optitime.local',
                        $hash,
                        $roleId,
                        $department->id,
                        $specializationId,
                        // An engineer runs practical groups and carries fewer
                        // contracted hours than the doctor whose course it is.
                        $grade === 'engineers' ? (int) max(2, floor($load['min'] * 0.6)) : $load['min'],
                        $grade === 'engineers' ? (int) max(4, floor($load['max'] * 0.6)) : $load['max'],
                    );

                    if ($instructor->wasRecentlyCreated) {
                        $made[$grade]++;
                    }
                    $made['cells'] += $this->availability($instructor, $pattern);
                    $byDepartment[$departmentCode][$grade][] = $instructor;
                }
            }
        }

        $links = $this->assignSections($byDepartment);
        $contracts = $this->reconcileContracts();

        $this->command?->info(sprintf(
            'Teaching staff: %d doctor(s), %d engineer(s), %d availability cell(s), %d section assignment(s).',
            $made['doctors'],
            $made['engineers'],
            $made['cells'],
            $links,
        ));
        $this->command?->info(sprintf(
            'Contracts settled against real teaching: %d adjusted, %d hour(s) taught against %d contracted at minimum.',
            $contracts['adjusted'],
            $contracts['taught'],
            $contracts['min_total'],
        ));
        $this->command?->warn('Every one of these accounts signs in with: '.$password);
    }

    private function person(
        string $name,
        string $email,
        string $hash,
        string $roleId,
        string $departmentId,
        ?string $specializationId,
        int $minHours,
        int $maxHours,
    ): Instructor {
        $user = User::query()->where('email', $email)->first();
        if (! $user) {
            $user = new User([
                'role_id' => $roleId,
                'department_id' => $departmentId,
                'full_name' => $name,
                'email' => $email,
                'is_active' => true,
            ]);
            $user->password_hash = $hash;
            $user->password_updated_at = now();
            $user->save();
            UserSetting::query()->firstOrCreate(['user_id' => $user->id]);
        }

        return Instructor::query()->firstOrCreate(
            ['user_id' => $user->id],
            [
                'specialization_id' => $specializationId,
                'min_work_hours_per_week' => $minHours,
                'max_work_hours_per_week' => $maxHours,
            ],
        );
    }

    /**
     * Writes one instructor's week, one cell per teaching slot.
     *
     * The slots come from the schedule settings rather than being written out
     * here, so the cells always line up with the grid the instructor is shown:
     * a cell that spans four hours when the grid draws one-hour slots matches
     * only the first of them, and the rest of the morning reads as unstated.
     *
     * @return int how many cells were added
     */
    private function availability(Instructor $instructor, string $pattern): int
    {
        $profile = InstructorAvailabilityProfile::query()->firstOrCreate(
            ['instructor_id' => $instructor->id],
            ['notes' => 'نمط الدوام: '.$pattern],
        );

        $windows = self::PATTERNS[$pattern] ?? [];
        $added = 0;

        foreach ($this->weekSlots() as [$day, $from, $to]) {
            $window = $windows[$day] ?? null;
            $inside = $window !== null && $from >= $window[0] && $to <= $window[1];

            $cell = InstructorAvailabilityCell::query()->firstOrCreate(
                [
                    'availability_profile_id' => $profile->id,
                    'day_value' => $day,
                    'start_time' => $from.':00',
                    'end_time' => $to.':00',
                ],
                ['status' => $inside ? 'preferred' : 'unavailable'],
            );
            $added += $cell->wasRecentlyCreated ? 1 : 0;
        }

        return $added;
    }

    /**
     * Every teachable slot of the week, as the settings define it.
     *
     * @return array<int, array{0:string,1:string,2:string}> day, from, to
     */
    private function weekSlots(): array
    {
        if ($this->slots !== null) {
            return $this->slots;
        }

        $settings = ScheduleSetting::query()
            ->orderBy('created_at')
            ->with(['studyDays', 'breakTimes'])
            ->first();
        if (! $settings) {
            return $this->slots = [];
        }

        $minutes = static fn (string $time): int => ((int) substr($time, 0, 2)) * 60 + (int) substr($time, 3, 2);
        $clock = static fn (int $m): string => sprintf('%02d:%02d', intdiv($m, 60), $m % 60);

        $step = max(15, (int) ($settings->step_minutes ?: 30));
        $dayStart = $minutes((string) $settings->day_start);
        $dayEnd = $minutes((string) $settings->day_end);

        $breaks = $settings->breakTimes
            ->filter(fn ($b) => (bool) $b->enabled)
            ->map(fn ($b) => [$minutes((string) $b->start_time), $minutes((string) $b->end_time)])
            ->all();

        $days = $settings->studyDays
            ->filter(fn ($d) => (bool) $d->enabled)
            ->map(fn ($d) => DayMapping::toShort((string) $d->day_value))
            ->values()
            ->all();

        $slots = [];
        foreach ($days as $day) {
            for ($from = $dayStart; $from + $step <= $dayEnd; $from += $step) {
                $to = $from + $step;
                // A break is not teachable, so nobody is asked about it.
                foreach ($breaks as [$breakFrom, $breakTo]) {
                    if ($from < $breakTo && $breakFrom < $to) {
                        continue 2;
                    }
                }
                $slots[] = [$day, $clock($from), $clock($to)];
            }
        }

        return $this->slots = $slots;
    }

    /**
     * Puts a name against every section in the catalogue.
     *
     * Theory to the doctors, practicals to the engineers, dealt round-robin so
     * one person does not end up with a department's whole teaching load. A
     * section that already has somebody is left alone.
     *
     * @param  array<string, array<string, array<int, Instructor>>>  $byDepartment
     */
    /**
     * Settles every contract against the teaching its holder actually has.
     *
     * The starting contracts come from somebody's working week, which says how
     * much they *could* teach and nothing about how much there is to teach. Set
     * from that alone they came to 327 hours a week between them while the
     * catalogue holds 232, so a third of the staff were contracted for teaching
     * that does not exist. Nothing shows this until the moment somebody tries
     * to publish: a timetable is refused if an instructor is under the hours
     * they are contracted for, so a perfectly sound week could never be
     * published, and the reason given was a wall of instructor ids.
     *
     * A contract is therefore written around the load its holder was given: a
     * little room underneath, so a term that comes up light is not a breach,
     * and a little above, so there is somewhere for an extra section to go.
     *
     * @return array{adjusted:int, taught:int, min_total:int}
     */
    private function reconcileContracts(): array
    {
        // Only teaching the term actually runs. A section of a course that is
        // not offered this term is never timetabled, so counting it wrote
        // contracts no week could ever meet: 54 of 78 teachers on one
        // installation were contracted for more than they were given.
        $semesterId = Semester::query()->where('is_active', true)->value('id');
        $offered = $semesterId
            ? CourseOffering::query()
                ->where('semester_id', $semesterId)
                ->where('is_active', true)
                ->pluck('course_id')
                ->map(fn ($id) => (string) $id)
                ->flip()
                ->all()
            : [];

        $taughtBy = [];
        $links = CourseSectionInstructor::query()->with('section.course')->get();
        foreach ($links as $link) {
            $section = $link->section;
            $course = $section?->course;
            if ($course === null || ! isset($offered[(string) $course->id])) {
                continue;
            }

            // A practical hour is shorter than the lecture it belongs to, and
            // the generator books each by its own figure.
            $hours = $section->section_type === 'lab'
                ? (int) ($course->lab_consumed_hours ?? $course->required_hours)
                : (int) ($course->room_consumed_hours ?? $course->required_hours);

            $key = (string) $link->instructor_id;
            $taughtBy[$key] = ($taughtBy[$key] ?? 0) + max(1, $hours);
        }

        $adjusted = 0;
        $taught = 0;
        $minTotal = 0;

        foreach (Instructor::query()->get() as $instructor) {
            $actual = $taughtBy[(string) $instructor->id] ?? 0;
            // Somebody with nothing to teach is promised nothing, rather than
            // being marked short of a minimum they were never given work for.
            $min = $actual > 0 ? max(1, $actual - 1) : 0;
            $max = $actual + 3;

            $taught += $actual;
            $minTotal += $min;

            if ((int) $instructor->min_work_hours_per_week === $min
                && (int) $instructor->max_work_hours_per_week === $max) {
                continue;
            }

            $instructor->update([
                'min_work_hours_per_week' => $min,
                'max_work_hours_per_week' => $max,
            ]);
            $adjusted++;
        }

        return ['adjusted' => $adjusted, 'taught' => $taught, 'min_total' => $minTotal];
    }

    private function assignSections(array $byDepartment): int
    {
        $links = 0;

        foreach ($byDepartment as $departmentCode => $grades) {
            $department = Department::query()->where('code', $departmentCode)->firstOrFail();
            $sections = CourseSection::query()
                ->whereIn('course_id', $department->courses()->select('id'))
                ->orderBy('course_id')
                ->orderBy('section_name')
                ->get();

            $next = ['room' => 0, 'lab' => 0];

            foreach ($sections as $section) {
                $type = $section->section_type === 'lab' ? 'lab' : 'room';
                $pool = $type === 'lab'
                    ? ($grades['engineers'] ?? $grades['doctors'] ?? [])
                    : ($grades['doctors'] ?? []);
                if ($pool === []) {
                    continue;
                }

                $instructor = $pool[$next[$type] % count($pool)];
                $next[$type]++;

                $link = CourseSectionInstructor::query()->firstOrCreate([
                    'section_id' => $section->id,
                    'instructor_id' => $instructor->id,
                ]);
                $links += $link->wasRecentlyCreated ? 1 : 0;
            }
        }

        return $links;
    }
}
