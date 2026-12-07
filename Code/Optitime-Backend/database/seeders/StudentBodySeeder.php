<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use App\Models\UserSetting;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * The students, spread across the departments that teach them.
 *
 * A student reaches their college the same way an instructor does — through the
 * department on their account — so seeding them by department is what puts them
 * into the right college on every screen that groups by one. Without them the
 * students page has nothing to divide and falls back to an empty list, which is
 * correct but shows nothing.
 *
 * Their progress is not invented independently of the institution: a year-three
 * student in a five-year programme worth 160 hours has done roughly two fifths
 * of it, so the "graduating soon" and "finished" filters have real rows to find
 * rather than a column of identical numbers. A few are deliberately not in good
 * standing — two suspended, two graduated, two deactivated accounts — because a
 * register where every row is the same tests nothing.
 *
 * Every account shares one password, which is why this refuses to run outside
 * local and testing.
 */
class StudentBodySeeder extends Seeder
{
    /**
     * Department code => the students reading for it.
     *
     * Each: [full name, email local part, year of study, standing]. Standing is
     * optional and is one of 'suspended', 'graduated' or 'inactive'; everybody
     * else is a regular student in good standing.
     *
     * Years never exceed the faculty's programme length: business runs four
     * years, the two engineering faculties five.
     *
     * @var array<string, array<int, array{0:string,1:string,2:int,3?:string}>>
     */
    public const STUDENTS = [
        'software' => [
            ['باسل الحلبي', 'basel.halabi', 1],
            ['ريم النابلسي', 'reem.nabulsi', 1],
            ['مهند الكيالي', 'muhannad.kayali', 2],
            ['جنى البارودي', 'jana.baroudi', 2],
            ['يزن الشربجي', 'yazan.sharabji', 3],
            ['رهف الدروبي', 'rahaf.droubi', 3],
            ['تميم الحفار', 'tamim.haffar', 4],
            ['لمار العجلاني', 'lamar.ajlani', 4],
            ['خلدون الميداني', 'khaldoun.maidani', 5],
            ['غنى الزيات', 'ghina.zayyat', 5],
            ['أنس السقا', 'anas.saqqa', 2, 'suspended'],
            ['ديانا الصائغ', 'diana.sayegh', 4, 'inactive'],
        ],
        'networks' => [
            ['وسيم الجندي', 'wasim.jundi', 1],
            ['سلمى المارديني', 'salma.mardini', 1],
            ['غيث الطباع', 'ghaith.tabbaa', 2],
            ['بانة الحموي', 'bana.hamawi', 2],
            ['زياد القدسي', 'ziad.qudsi', 3],
            ['يارا اليازجي', 'yara.yaziji', 3],
            ['بشار الكزبري', 'bashar.kuzbari', 4],
            ['رزان الجابي', 'razan.jabi', 4],
            ['نزار العطار', 'nizar.attar', 5],
            ['سدرة الترك', 'sidra.turk', 5],
            ['مالك الأيوبي', 'malek.ayoubi', 5, 'graduated'],
            ['آلاء الغزي', 'alaa.ghazzi', 3],
        ],
        'structures' => [
            ['رامي الرفاعي', 'rami.rifai', 1],
            ['نور العظمة', 'nour.azmeh', 1],
            ['أيهم الخطيب', 'ayham.khatib', 2],
            ['شذى الصباغ', 'shaza.sabbagh', 2],
            ['سيف الحمصي', 'saif.homsi', 3],
            ['هلا الزعيم', 'hala.zaim', 3],
            ['طارق الحكيم', 'tarek.hakim', 4],
            ['ملك البيطار', 'malak.bitar', 4],
            ['هيثم النقشبندي', 'haytham.naqshbandi', 5],
            ['أروى الخوري', 'arwa.khoury', 5],
            ['جواد العابد', 'jawad.abed', 2, 'inactive'],
            ['دانية المصري', 'dania.masri', 4],
        ],
        'transport' => [
            ['فادي السباعي', 'fadi.sibai', 1],
            ['لينا الحسيني', 'lina.husseini', 1],
            ['عبد الرحمن الشيخ', 'abdulrahman.sheikh', 2],
            ['تالا القباقيبي', 'tala.qabaqibi', 2],
            ['حمزة الدباغ', 'hamza.dabbagh', 3],
            ['رغد السمان', 'raghad.samman', 3],
            ['ريان الصوفي', 'rayan.soufi', 4],
            ['جودي الخولي', 'joudi.kholi', 4],
            ['سامر الشوا', 'samer.shawa', 5],
            ['ميرا الحلاق', 'mira.hallaq', 5],
            ['وائل المهايني', 'wael.mhaini', 3, 'suspended'],
            ['سارة الطرابلسي', 'sarah.tarabulsi', 2],
        ],
        'accounting' => [
            ['بسام الشعار', 'bassam.shaar', 1],
            ['ليال الحصني', 'layal.hisni', 1],
            ['قصي الشماع', 'qusai.shammaa', 2],
            ['تالين المدني', 'talin.madani', 2],
            ['فراس الخال', 'firas.khal', 3],
            ['نغم الحجار', 'nagham.hajjar', 3],
            ['عدنان الرز', 'adnan.rez', 4],
            ['سلاف القصار', 'soulaf.qassar', 4],
            ['مروان الحاج', 'marwan.hajj', 4],
            ['هبة الرملي', 'hiba.ramli', 3],
            ['كنان الصوص', 'kinan.sous', 2],
            ['روان العيسمي', 'rawan.isamy', 1],
        ],
        'marketing' => [
            ['عمر الطرزي', 'omar.tarzi', 1],
            ['ماسة الجزائرلي', 'masa.jazairli', 1],
            ['جاد الششكلي', 'jad.shishakli', 2],
            ['ليان الخربوطلي', 'layan.kharboutli', 2],
            ['كريم البزم', 'karim.bazm', 3],
            ['ناي الأشقر', 'nay.ashqar', 3],
            ['شادي الملاح', 'shadi.mallah', 4],
            ['ربى الشلبي', 'ruba.shalabi', 4],
            ['نادر الحلواني', 'nader.halawani', 4, 'graduated'],
            ['سيلين القاضي', 'celine.qadi', 3],
            ['علاء الجلاد', 'alaa.jallad', 2],
            ['ياسمين العمادي', 'yasmin.imadi', 1],
        ],
    ];

    /** The year every university number starts with. */
    private const INTAKE = '2026';

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->error(
                'StudentBodySeeder gives every account the same password. Refusing to run in '.app()->environment().'.'
            );

            return;
        }

        $roleId = Role::query()->where('code', 'student')->value('id');
        if (! $roleId) {
            $this->command?->error('The student role does not exist. Run RbacSeeder first.');

            return;
        }

        $password = (string) env('STUDENT_PASSWORD', 'optitime-student');
        $hash = Hash::make($password);

        $made = 0;
        $sequence = 0;
        $missing = [];
        $byFaculty = [];

        foreach (self::STUDENTS as $departmentCode => $roll) {
            $department = Department::query()->with('faculty')->where('code', $departmentCode)->first();
            if (! $department) {
                $missing[] = $departmentCode;

                continue;
            }

            $faculty = $department->faculty;
            // A programme's length and weight decide what "year three" means.
            $years = max(1, (int) ($faculty->studying_level ?? 4));
            $graduationHours = max(1, (int) ($faculty->graduation_hours ?? 132));

            foreach ($roll as $index => $row) {
                [$name, $emailLocal, $year] = $row;
                $standing = $row[3] ?? 'regular';
                $sequence++;

                $year = min($year, $years);
                $graduated = $standing === 'graduated';

                $user = $this->account(
                    $name,
                    $emailLocal.'@optitime.local',
                    $hash,
                    $roleId,
                    (string) $department->id,
                    $standing !== 'inactive',
                );

                Student::query()->firstOrCreate(
                    ['user_id' => $user->id],
                    [
                        'university_number' => self::INTAKE.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT),
                        'completed_hours' => $this->hoursDone($graduationHours, $years, $year, $index, $graduated),
                        'year_level' => $year,
                        // 'inactive' is a state of the account, not of the
                        // studies: such a student is still enrolled as normal.
                        'study_status' => in_array($standing, ['suspended', 'graduated'], true)
                            ? $standing
                            : 'regular',
                    ],
                );

                $made++;
                $key = (string) ($faculty->name_en ?? $departmentCode);
                $byFaculty[$key] = ($byFaculty[$key] ?? 0) + 1;
            }
        }

        if ($missing !== []) {
            $this->command?->warn(
                'Skipped, no such department: '.implode(', ', $missing).'. Run AcademicStructureSeeder first.'
            );
        }

        $this->command?->info(sprintf('Students: %d enrolled (%s).', $made, $this->describe($byFaculty)));
        $this->command?->warn('Every one of these accounts signs in with: '.$password);
    }

    /**
     * Hours behind a student, measured against their own programme.
     *
     * Two students in the same year are not identical: the offset spreads them
     * a little so the register does not read as one number repeated, while
     * keeping everybody short of graduation until they actually graduate.
     */
    private function hoursDone(int $graduationHours, int $years, int $year, int $index, bool $graduated): int
    {
        if ($graduated) {
            return $graduationHours + ($index % 3);
        }

        $earned = (int) round($graduationHours * ($year - 1) / $years);
        $earned += ($index % 7) * 2;

        // Short of the line: a regular student who has met it would be a
        // graduate, and the screens would rightly ask why they are not.
        return max(0, min($earned, $graduationHours - 3));
    }

    private function account(
        string $name,
        string $email,
        string $hash,
        string $roleId,
        string $departmentId,
        bool $active,
    ): User {
        $user = User::query()->where('email', $email)->first();
        if ($user) {
            return $user;
        }

        $user = new User([
            'role_id' => $roleId,
            'department_id' => $departmentId,
            'full_name' => $name,
            'email' => $email,
            'is_active' => $active,
        ]);
        $user->password_hash = $hash;
        $user->password_updated_at = now();
        $user->save();
        UserSetting::query()->firstOrCreate(['user_id' => $user->id]);

        return $user;
    }

    /** @param  array<string, int>  $byFaculty */
    private function describe(array $byFaculty): string
    {
        $parts = [];
        foreach ($byFaculty as $faculty => $count) {
            $parts[] = $faculty.': '.$count;
        }

        return $parts === [] ? 'none' : implode(', ', $parts);
    }
}
