<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Faculty;
use App\Models\Program;
use App\Models\Specialization;
use Illuminate\Database\Seeder;

/**
 * The faculties, their departments, the bachelor's programme each department
 * awards, and the specialisation its teachers are qualified in.
 *
 * A course belongs to a department and a teacher works in one, so nothing can
 * be added to the catalogue or the teaching staff until these exist. They are
 * the ones this installation had before its database was emptied, with the
 * same codes: three faculties and six departments.
 *
 * Everything is matched by code, so running this twice changes nothing, and an
 * installation that renamed a faculty keeps its own names.
 */
class AcademicStructureSeeder extends Seeder
{
    /**
     * Faculty code => what it is, and its departments: department key =>
     * [code, Arabic name, English name, specialisation code, its Arabic and
     * English names].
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
                'software' => ['SE', 'هندسة البرمجيات', 'Software Engineering', 'software_engineering', 'هندسة البرمجيات', 'Software Engineering'],
                'networks' => ['NCS', 'الشبكات والنظم الحاسوبية', 'Networks and Computer Systems', 'computer_networks', 'شبكات الحاسوب', 'Computer Networks'],
            ],
        ],
        'civil' => [
            'name_ar' => 'الهندسة المدنية',
            'name_en' => 'Civil Engineering',
            'graduation_hours' => 175,
            'studying_level' => 5,
            'color' => '#0891b2',
            'departments' => [
                'structures' => ['STR', 'الهندسة الإنشائية', 'Structural Engineering', 'structural_engineering', 'الهندسة الإنشائية', 'Structural Engineering'],
                'transport' => ['TE', 'هندسة النقل والمواصلات', 'Transportation Engineering', 'transport_engineering', 'هندسة النقل', 'Transportation Engineering'],
            ],
        ],
        'business' => [
            'name_ar' => 'إدارة الأعمال',
            'name_en' => 'Business Administration',
            'graduation_hours' => 132,
            'studying_level' => 4,
            'color' => '#059669',
            'departments' => [
                'accounting' => ['ACC', 'المحاسبة', 'Accounting', 'accounting_finance', 'المحاسبة والتمويل', 'Accounting and Finance'],
                'marketing' => ['MAR', 'التسويق', 'Marketing', 'marketing_management', 'إدارة التسويق', 'Marketing Management'],
            ],
        ],
    ];

    /**
     * The specialisations of the language staff, who teach the university's
     * Arabic and English courses in every faculty: language => [code, Arabic
     * and English names].
     */
    public const LANGUAGES = [
        'arabic' => ['arabic_language', 'اللغة العربية', 'Arabic Language'],
        'english' => ['english_language', 'اللغة الإنكليزية', 'English Language'],
    ];

    /** A department by its key here (`software`), or by its code (`SE`). */
    public static function department(string $key): ?Department
    {
        foreach (self::FACULTIES as $faculty) {
            if (isset($faculty['departments'][$key])) {
                $code = $faculty['departments'][$key][0];

                return Department::query()->where('code', $code)->first()
                    ?? Department::query()->where('legacy_code', $key)->first();
            }
        }

        return Department::query()->where('code', $key)->first();
    }

    /** The specialisation of a language's teachers (`arabic`, `english`). */
    public static function languageSpecialization(string $language): ?Specialization
    {
        return isset(self::LANGUAGES[$language])
            ? Specialization::query()->where('code', self::LANGUAGES[$language][0])->first()
            : null;
    }

    /** The specialisation a department's teachers are qualified in. */
    public static function specializationOf(string $key): ?Specialization
    {
        foreach (self::FACULTIES as $faculty) {
            if (isset($faculty['departments'][$key])) {
                return Specialization::query()->where('code', $faculty['departments'][$key][3])->first();
            }
        }

        return null;
    }

    public function run(): void
    {
        $made = ['faculties' => 0, 'departments' => 0, 'programmes' => 0, 'specialisations' => 0];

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
            $made['faculties'] += $faculty->wasRecentlyCreated ? 1 : 0;

            foreach ($definition['departments'] as $key => [$departmentCode, $nameAr, $nameEn, $specCode, $specAr, $specEn]) {
                // Codes are unique across the institution: one already there stays where it is.
                $department = self::department($key);
                if (! $department) {
                    $department = new Department([
                        'faculty_id' => $faculty->id,
                        'code' => $departmentCode,
                        'name_ar' => $nameAr,
                        'name_en' => $nameEn,
                        'is_active' => true,
                    ]);
                    // The name it is known by in the seeders, as the department had before.
                    $department->legacy_code = $key;
                    $department->save();
                    $made['departments']++;
                }

                $made['programmes'] += $this->programmeOf($department, $faculty)->wasRecentlyCreated ? 1 : 0;

                $specialization = Specialization::query()->firstOrCreate(
                    ['code' => $specCode],
                    ['name_ar' => $specAr, 'name_en' => $specEn, 'is_active' => true],
                );
                $made['specialisations'] += $specialization->wasRecentlyCreated ? 1 : 0;
            }
        }

        foreach (self::LANGUAGES as [$code, $nameAr, $nameEn]) {
            $made['specialisations'] += Specialization::query()->firstOrCreate(
                ['code' => $code],
                ['name_ar' => $nameAr, 'name_en' => $nameEn, 'is_active' => true],
            )->wasRecentlyCreated ? 1 : 0;
        }

        $this->command?->info(sprintf(
            'Academic structure: %d faculties, %d departments, %d programmes and %d specialisations created.',
            $made['faculties'],
            $made['departments'],
            $made['programmes'],
            $made['specialisations'],
        ));
    }

    /** The department's bachelor's programme, from its faculty's hours and years, unless it has one. */
    private function programmeOf(Department $department, Faculty $faculty): Program
    {
        $existing = $department->programs()->orderBy('created_at')->orderBy('code')->first();
        if ($existing) {
            return $existing;
        }

        $hours = (int) ($faculty->graduation_hours ?: 132);
        $years = (int) ($faculty->studying_level ?: 4);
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
}
