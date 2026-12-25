<?php

namespace Tests\Seeders;

use App\Models\Department;
use App\Models\Faculty;
use App\Models\Program;
use App\Models\Specialization;
use Illuminate\Database\Seeder;

/**
 * The faculties an installation starts with, their departments, and the
 * specialization each one teaches.
 *
 * A course belongs to a department and a department to a faculty, so until at
 * least one faculty exists nothing can be added to the catalogue at all — the
 * courses screen refuses a course with no department to put it in. An empty
 * installation therefore cannot be worked on, only set up.
 *
 * One caveat worth knowing: `specializations` is a flat table with neither a
 * `faculty_id` nor a `department_id`, so a specialization is owned by neither in
 * this schema — it is what an instructor is qualified in, chosen from one global
 * list. The pairing with a department lives in `specializationFor()` below, not
 * in the database.
 *
 * Everything is matched by code, so running this twice changes nothing and an
 * installation that has already renamed a faculty keeps its own names.
 */
class AcademicStructureSeeder extends Seeder
{
    /**
     * Faculty => its presentation and its departments.
     *
     * Each department carries the specialization its teaching staff are
     * qualified in: [name_ar, name_en, specialization code, ar, en]. A
     * specialization is finer-grained than a faculty — somebody teaching
     * networks and somebody teaching software engineering are both in
     * informatics, and an instructor is hired for one of those, not for the
     * faculty at large.
     *
     * @var array<string, array<string, mixed>>
     */
    public const FACULTIES = [
        'informatics' => [
            'name_ar' => 'هندسة المعلوماتية',
            'name_en' => 'Informatics Engineering',
            'graduation_hours' => 160,
            'studying_level' => 5,
            'color' => '#4361ee',
            'departments' => [
                'software' => ['هندسة البرمجيات', 'Software Engineering', 'software_engineering', 'هندسة البرمجيات', 'Software Engineering'],
                'networks' => ['الشبكات والنظم الحاسوبية', 'Networks and Computer Systems', 'computer_networks', 'شبكات الحاسوب', 'Computer Networks'],
            ],
        ],
        'civil' => [
            'name_ar' => 'الهندسة المدنية',
            'name_en' => 'Civil Engineering',
            'graduation_hours' => 175,
            'studying_level' => 5,
            'color' => '#0891b2',
            'departments' => [
                'structures' => ['الهندسة الإنشائية', 'Structural Engineering', 'structural_engineering', 'الهندسة الإنشائية', 'Structural Engineering'],
                'transport' => ['هندسة النقل والمواصلات', 'Transportation Engineering', 'transport_engineering', 'هندسة النقل', 'Transportation Engineering'],
            ],
        ],
        'business' => [
            'name_ar' => 'إدارة الأعمال',
            'name_en' => 'Business Administration',
            'graduation_hours' => 132,
            'studying_level' => 4,
            'color' => '#059669',
            'departments' => [
                'accounting' => ['المحاسبة', 'Accounting', 'accounting_finance', 'المحاسبة والتمويل', 'Accounting and Finance'],
                'marketing' => ['التسويق', 'Marketing', 'marketing_management', 'إدارة التسويق', 'Marketing Management'],
            ],
        ],
    ];

    /**
     * The seed's own name for each department => its code: two to four
     * capital letters, since the code goes into university numbers. The
     * other seeders refer to departments by the seed name.
     */
    public const DEPARTMENT_CODES = [
        'software' => 'SE',
        'networks' => 'NCS',
        'structures' => 'STR',
        'transport' => 'TE',
        'accounting' => 'ACC',
        'marketing' => 'MKT',
    ];

    public static function departmentCode(string $key): string
    {
        return self::DEPARTMENT_CODES[$key] ?? strtoupper($key);
    }

    /**
     * A seeded department by its seed name: under its code, or under the
     * code it had before codes were shortened (an installation migrated from
     * the old codes may have been given a different short one).
     */
    /**
     * The department's programme, or a bachelor's made from its faculty's
     * hours and years when it has none yet — what the migration that brought
     * programmes in gave every department that already existed.
     */
    public static function ensureProgram(Department $department): Program
    {
        $existing = $department->programs()->orderBy('created_at')->orderBy('code')->first();
        if ($existing) {
            return $existing;
        }

        $faculty = $department->faculty;
        $hours = (int) ($faculty?->graduation_hours ?: 132);
        $years = (int) ($faculty?->studying_level ?: 4);
        $semesters = $years * 2;

        return Program::query()->create([
            'department_id' => $department->id,
            'code' => Program::suggestCode('bachelor', (string) $department->code),
            'name_ar' => 'بكالوريوس '.$department->name_ar,
            'name_en' => 'Bachelor of '.$department->name_en,
            'degree_level' => 'bachelor',
            'total_credit_hours' => $hours,
            'duration_semesters' => $semesters,
            'max_duration_semesters' => (int) ceil($semesters * 1.5),
            'level_thresholds' => Program::evenThresholds($hours, $years),
            'is_active' => true,
        ]);
    }

    public static function findDepartment(string $key): ?Department
    {
        return Department::query()->where('code', self::departmentCode($key))->first()
            ?? Department::query()->where('legacy_code', $key)->first()
            ?? Department::query()->where('code', $key)->first();
    }

    /** Department seed name => the specialization its staff are qualified in. */
    public static function specializationFor(string $departmentCode): ?string
    {
        foreach (self::FACULTIES as $faculty) {
            foreach ($faculty['departments'] as $code => $department) {
                if ($code === $departmentCode) {
                    return $department[2];
                }
            }
        }

        return null;
    }

    public function run(): void
    {
        $faculties = 0;
        $departments = 0;
        $programs = 0;
        $specializations = 0;

        foreach (self::FACULTIES as $code => $definition) {
            $faculty = Faculty::query()->firstOrCreate(
                ['code' => $code],
                [
                    'name_ar' => $definition['name_ar'],
                    'name_en' => $definition['name_en'],
                    'graduation_hours' => $definition['graduation_hours'],
                    'studying_level' => $definition['studying_level'],
                    'color' => $definition['color'],
                    'is_active' => true,
                ],
            );
            $faculties += $faculty->wasRecentlyCreated ? 1 : 0;

            foreach ($definition['departments'] as $departmentCode => $definitionOfDepartment) {
                [$nameAr, $nameEn, $specCode, $specAr, $specEn] = $definitionOfDepartment;

                // Department codes are unique across the whole system, not per
                // faculty, so one that already exists is left where it is.
                $department = self::findDepartment($departmentCode)
                    ?? Department::query()->create([
                        'code' => self::departmentCode($departmentCode),
                        'faculty_id' => $faculty->id,
                        'name_ar' => $nameAr,
                        'name_en' => $nameEn,
                        'is_active' => true,
                    ]);
                $departments += $department->wasRecentlyCreated ? 1 : 0;

                $programs += self::ensureProgram($department)->wasRecentlyCreated ? 1 : 0;

                $specialization = Specialization::query()->firstOrCreate(
                    ['code' => $specCode],
                    ['name_ar' => $specAr, 'name_en' => $specEn, 'is_active' => true],
                );
                $specializations += $specialization->wasRecentlyCreated ? 1 : 0;
            }
        }

        $this->command?->info(sprintf(
            'Academic structure: %d faculty(ies), %d department(s), %d programme(s), %d specialization(s) created.',
            $faculties,
            $departments,
            $programs,
            $specializations,
        ));
    }
}
