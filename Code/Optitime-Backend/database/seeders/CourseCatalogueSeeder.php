<?php

namespace Database\Seeders;

use App\Models\Course;
use App\Models\CourseConstraint;
use App\Models\CourseOffering;
use App\Models\CourseSection;
use App\Models\Department;
use App\Models\Semester;
use Illuminate\Database\Seeder;

/**
 * What each department teaches, and the sections it teaches it in.
 *
 * A course carries the weekly hours it needs; a course with a practical part
 * also carries a lab section, because `has_lab_component` on its own only tells
 * the generator a lab is wanted — it is the lab section that gets timetabled
 * into a lab room. The two are written together here so they cannot disagree.
 *
 * Sections come in two kinds and the split is the real division of labour in
 * this kind of faculty: a theory section ("نظري") is a lecture a doctor gives to
 * the whole year, and a practical section ("عملي") is a smaller group an
 * engineer takes in a lab. `TeachingStaffSeeder` assigns them on exactly that
 * basis.
 *
 * A term is created too. Without one nothing can be offered, and a course that
 * is not offered in a term cannot be put on a timetable at all.
 */
class CourseCatalogueSeeder extends Seeder
{
    /** The term this catalogue is offered in. */
    public const SEMESTER = [
        'code' => '2026-2027-f',
        'name' => 'الفصل الأول 2026/2027',
        'academic_year' => '2026-2027',
        'start_date' => '2026-09-01',
        'end_date' => '2027-01-22',
    ];

    /**
     * Department code => courses.
     *
     * Each course: [code, name_ar, name_en, weekly hours, has a lab,
     *               theory sections, theory seats, lab sections].
     *
     * @var array<string, array<int, array{0:string,1:string,2:string,3:int,4:bool,5:int,6:int,7:int}>>
     */
    public const COURSES = [
        'software' => [
            ['SW101', 'مقدمة في البرمجة', 'Introduction to Programming', 3, true, 2, 90, 4],
            ['SW201', 'البرمجة غرضية التوجه', 'Object-Oriented Programming', 3, true, 2, 75, 3],
            ['SW202', 'بنى المعطيات والخوارزميات', 'Data Structures and Algorithms', 4, true, 2, 70, 3],
            ['SW301', 'هندسة متطلبات البرمجيات', 'Software Requirements Engineering', 3, false, 1, 60, 0],
            ['SW302', 'قواعد المعطيات', 'Databases', 3, true, 1, 65, 3],
            ['SW401', 'اختبار البرمجيات وضمان الجودة', 'Software Testing and Quality Assurance', 2, true, 1, 55, 2],
            ['SW402', 'معمارية البرمجيات', 'Software Architecture', 3, false, 1, 50, 0],
        ],
        'networks' => [
            ['NT201', 'أساسيات الشبكات الحاسوبية', 'Computer Network Fundamentals', 3, true, 2, 80, 3],
            ['NT202', 'نظم التشغيل', 'Operating Systems', 3, true, 1, 70, 3],
            ['NT301', 'أمن الشبكات', 'Network Security', 3, true, 1, 60, 2],
            ['NT302', 'الشبكات اللاسلكية', 'Wireless Networks', 3, false, 1, 55, 0],
            ['NT401', 'إدارة الخوادم والأنظمة الموزعة', 'Server and Distributed Systems Administration', 3, true, 1, 45, 2],
            ['NT402', 'الحوسبة السحابية', 'Cloud Computing', 2, false, 1, 50, 0],
        ],
        'structures' => [
            ['CE201', 'مقاومة المواد', 'Strength of Materials', 3, true, 2, 85, 3],
            ['CE202', 'ميكانيك الترب', 'Soil Mechanics', 3, true, 1, 70, 2],
            ['CE301', 'تحليل إنشائي', 'Structural Analysis', 4, false, 2, 65, 0],
            ['CE302', 'تصميم المنشآت الخرسانية', 'Reinforced Concrete Design', 4, false, 1, 60, 0],
            ['CE401', 'تصميم المنشآت المعدنية', 'Steel Structures Design', 3, false, 1, 50, 0],
            ['CE402', 'تكنولوجيا الخرسانة', 'Concrete Technology', 2, true, 1, 55, 2],
        ],
        'transport' => [
            ['TR201', 'مساحة وطبوغرافيا', 'Surveying and Topography', 3, true, 2, 75, 3],
            ['TR202', 'هندسة الطرق', 'Highway Engineering', 3, true, 1, 65, 2],
            ['TR301', 'هندسة المرور', 'Traffic Engineering', 3, false, 1, 55, 0],
            ['TR302', 'تخطيط النقل الحضري', 'Urban Transport Planning', 3, false, 1, 50, 0],
            ['TR401', 'تصميم الرصفات', 'Pavement Design', 3, true, 1, 45, 2],
        ],
        'accounting' => [
            ['AC101', 'مبادئ المحاسبة', 'Principles of Accounting', 3, false, 2, 120, 0],
            ['AC201', 'المحاسبة المالية', 'Financial Accounting', 3, false, 2, 95, 0],
            ['AC202', 'محاسبة التكاليف', 'Cost Accounting', 3, true, 1, 80, 2],
            ['AC301', 'التدقيق والمراجعة', 'Auditing', 3, false, 1, 70, 0],
            ['AC302', 'المحاسبة الضريبية', 'Tax Accounting', 2, false, 1, 65, 0],
            ['AC401', 'نظم المعلومات المحاسبية', 'Accounting Information Systems', 3, true, 1, 60, 2],
        ],
        'marketing' => [
            ['MK101', 'مبادئ التسويق', 'Principles of Marketing', 3, false, 2, 115, 0],
            ['MK201', 'سلوك المستهلك', 'Consumer Behaviour', 3, false, 1, 85, 0],
            ['MK202', 'بحوث التسويق', 'Marketing Research', 3, true, 1, 70, 2],
            ['MK301', 'التسويق الرقمي', 'Digital Marketing', 3, true, 1, 65, 2],
            ['MK302', 'إدارة العلامة التجارية', 'Brand Management', 2, false, 1, 60, 0],
            ['MK401', 'التسويق الدولي', 'International Marketing', 3, false, 1, 55, 0],
        ],
    ];

    public function run(): void
    {
        $semester = Semester::query()->firstOrCreate(
            ['code' => self::SEMESTER['code']],
            [
                'name' => self::SEMESTER['name'],
                'academic_year' => self::SEMESTER['academic_year'],
                'start_date' => self::SEMESTER['start_date'],
                'end_date' => self::SEMESTER['end_date'],
                'is_active' => true,
            ],
        );

        $courses = 0;
        $sections = 0;
        $missing = [];

        foreach (self::COURSES as $departmentCode => $definitions) {
            $department = Department::query()->where('code', $departmentCode)->first();
            if (! $department) {
                // The structure seeder has not run, or somebody renamed a code.
                $missing[] = $departmentCode;

                continue;
            }

            foreach ($definitions as [$code, $nameAr, $nameEn, $hours, $hasLab, $theoryCount, $seats, $labCount]) {
                $course = Course::query()->firstOrCreate(
                    ['department_id' => $department->id, 'code' => $code],
                    [
                        'name_ar' => $nameAr,
                        'name_en' => $nameEn,
                        'required_hours' => $hours,
                        // A practical hour is shorter than the lecture it belongs
                        // to; left null the generator would book the full weekly
                        // hours in a lab that only needs two.
                        'room_consumed_hours' => $hours,
                        'lab_consumed_hours' => $hasLab ? min(2, $hours) : null,
                        'has_lab_component' => $hasLab,
                    ],
                );
                $courses += $course->wasRecentlyCreated ? 1 : 0;

                $sections += $this->sections($course, 'room', 'نظري', $theoryCount, $seats);
                if ($hasLab) {
                    $sections += $this->sections($course, 'lab', 'عملي', max(1, $labCount), 24);
                }

                CourseOffering::query()->firstOrCreate(
                    ['course_id' => $course->id, 'semester_id' => $semester->id],
                    ['is_active' => true],
                );

                $this->yearLevel($course);
            }
        }

        if ($missing !== []) {
            $this->command?->warn(
                'Skipped, no such department: '.implode(', ', $missing).'. Run AcademicStructureSeeder first.'
            );
        }

        $this->command?->info(sprintf(
            'Catalogue: %d course(s) and %d section(s) created, all offered in %s.',
            $courses,
            $sections,
            $semester->name,
        ));
    }

    /**
     * Which year of the degree a course belongs to.
     *
     * The code says it: SW101 is first year, SW301 third. Without this every
     * course in a department was open to every student in it, so a first-year
     * was eligible for the fourth-year design courses and was seated in them —
     * the enrolment pass has no other way of telling who a course is for.
     */
    private function yearLevel(Course $course): void
    {
        if (! preg_match('/(\d)\d{2}$/', (string) $course->code, $match)) {
            return;
        }
        $year = (int) $match[1];
        if ($year < 1) {
            return;
        }

        CourseConstraint::query()->updateOrCreate(
            ['course_id' => $course->id],
            [
                // A course is taken in its own year, and by anybody repeating
                // it from a later one; it is never taken early.
                'min_student_year_level' => $year,
                'max_student_year_level' => null,
            ],
        );
    }

    /**
     * Adds `$count` sections of one kind to a course.
     *
     * Section names are unique per course, so a second run finds the same ones.
     */
    private function sections(Course $course, string $type, string $label, int $count, int $seats): int
    {
        $made = 0;
        for ($index = 1; $index <= $count; $index++) {
            $section = CourseSection::query()->firstOrCreate(
                ['course_id' => $course->id, 'section_name' => "شعبة {$label} {$index}"],
                ['section_type' => $type, 'capacity' => $seats],
            );
            $made += $section->wasRecentlyCreated ? 1 : 0;
        }

        return $made;
    }
}
