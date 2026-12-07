<?php

namespace Database\Seeders;

use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\CourseSection;
use App\Models\CourseSectionInstructor;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Instructor;
use App\Models\Resource;
use App\Models\Role;
use App\Models\Room;
use App\Models\ScheduleSetting;
use App\Models\ScheduleSettingBreakTime;
use App\Models\ScheduleSettingConstraint;
use App\Models\ScheduleSettingStudyDay;
use App\Models\Semester;
use App\Models\Specialization;
use App\Models\Student;
use App\Models\User;
use App\Models\UserSetting;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * A faculty's worth of made-up data, for development and for the test suite.
 *
 * This is deliberately not part of `DatabaseSeeder`: a real installation should
 * come up with an administrator and nothing else, and four hundred invented
 * students all sharing one password have no business in it. Run it on purpose:
 *
 *     php artisan db:seed --class=DemoDataSeeder
 *
 * It creates no administrator, coordinator or management account. Those three
 * belong to their own seeders, which a real installation also runs; making them
 * here as well would either collide on the address or quietly become a second
 * way in with a published password.
 *
 * Every account it does create shares the password "password", which is why it
 * refuses to run outside local and testing.
 */
class DemoDataSeeder extends Seeder
{
    private const PASSWORD = 'password';

    private const INSTRUCTORS = 24;

    private const STUDENTS = 400;

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->error('DemoDataSeeder makes accounts with a shared, published password. Refusing to run in '.app()->environment().'.');

            return;
        }

        // Matched by code, so this sits alongside `AcademicStructureSeeder`
        // rather than colliding with it: these codes are unique system-wide.
        $faculty = Faculty::query()->firstOrCreate(
            ['code' => 'informatics'],
            [
                'name_ar' => 'هندسة معلوماتية',
                'name_en' => 'Informatics',
                'graduation_hours' => 160,
                'studying_level' => 4,
                'color' => '#4361ee',
                'is_active' => true,
            ],
        );
        $department = Department::query()->firstOrCreate(
            ['code' => 'software'],
            [
                'faculty_id' => $faculty->id,
                'name_ar' => 'البرمجيات',
                'name_en' => 'Software',
                'is_active' => true,
            ],
        );
        $specialization = Specialization::query()->firstOrCreate(
            ['code' => 'se'],
            ['name_ar' => 'هندسة برمجيات', 'name_en' => 'Software Engineering', 'is_active' => true],
        );
        $semester = Semester::query()->firstOrCreate(
            ['code' => '2026-s1'],
            [
                'name' => 'Spring 2026',
                'academic_year' => '2025-2026',
                'start_date' => '2026-01-01',
                'end_date' => '2026-06-30',
                'is_active' => true,
            ],
        );

        $this->scheduleSettings();
        $this->resources();
        $rooms = $this->rooms();
        [$courses, $sections] = $this->catalogue($department, $semester);
        $instructorIds = $this->people($department, $specialization);
        $this->assign($sections, $instructorIds);

        $this->command?->info(sprintf(
            'Demo data: %d students, %d instructors, %d courses, %d sections, %d rooms. Password: %s',
            self::STUDENTS,
            self::INSTRUCTORS,
            count($courses),
            count($sections),
            count($rooms),
            self::PASSWORD,
        ));
    }

    /**
     * The demo world's teaching week: 08:00–18:00, five days, an hour of lunch.
     *
     * A real installation gets a plainer one from `ScheduleSettingsSeeder`, and
     * the row is a singleton the whole application reads, so whichever seeder
     * ran first keeps it.
     */
    private function scheduleSettings(): void
    {
        if (ScheduleSetting::query()->exists()) {
            return;
        }

        $settings = ScheduleSetting::query()->create([
            'day_start' => '08:00',
            'day_end' => '18:00',
            'gap_minutes' => 10,
            'max_daily_lectures' => 5,
            'capacity_threshold' => 90,
        ]);

        foreach (['sun', 'mon', 'tue', 'wed', 'thu'] as $day) {
            ScheduleSettingStudyDay::query()->create([
                'schedule_setting_id' => $settings->id,
                'day_value' => $day,
                'enabled' => true,
            ]);
        }

        ScheduleSettingBreakTime::query()->create([
            'schedule_setting_id' => $settings->id,
            'break_key' => 'lunch_break',
            'start_time' => '12:00',
            'end_time' => '13:00',
            'enabled' => true,
        ]);

        $hard = [
            'no_instructor_overlap' => true,
            'no_room_overlap' => true,
            'no_section_overlap' => true,
            'room_capacity' => true,
            'room_status_available' => true,
            'lab_for_lab' => true,
            'working_hours' => true,
            'instructor_availability' => false,
            'capacity_threshold' => false,
        ];
        foreach ($hard as $key => $enabled) {
            ScheduleSettingConstraint::query()->create([
                'schedule_setting_id' => $settings->id,
                'category' => 'hard',
                'constraint_key' => $key,
                'enabled' => $enabled,
                'weight' => 1,
            ]);
        }

        $soft = [
            'instructor_preferences' => [1, false],
            'load_balance' => [3, true],
            'avoid_back_to_back' => [5, true],
            'student_gaps' => [2, false],
            'morning_preference' => [2, true],
            'department_proximity' => [1, false],
            'max_daily_lectures' => [4, true],
        ];
        foreach ($soft as $key => [$weight, $enabled]) {
            ScheduleSettingConstraint::query()->create([
                'schedule_setting_id' => $settings->id,
                'category' => 'soft',
                'constraint_key' => $key,
                'enabled' => $enabled,
                'weight' => $weight,
            ]);
        }
    }

    private function resources(): void
    {
        Resource::query()->create(['name_ar' => 'جهاز عرض', 'name_en' => 'Projector', 'type' => 'projector', 'quantity' => 24, 'status' => 'available']);
        Resource::query()->create(['name_ar' => 'حاسوب محمول', 'name_en' => 'Laptop', 'type' => 'device', 'quantity' => 24, 'status' => 'available']);
    }

    /** @return array<int, Room> ten halls, fourteen classrooms, eight labs. */
    private function rooms(): array
    {
        $rooms = [];
        for ($i = 1; $i <= 10; $i++) {
            $rooms[] = Room::query()->create(['name_ar' => "قاعة كبيرة {$i}", 'name_en' => "Large Hall {$i}", 'type' => 'hall', 'capacity' => 130 + ($i % 3) * 20, 'status' => 'available']);
        }
        for ($i = 1; $i <= 14; $i++) {
            $rooms[] = Room::query()->create(['name_ar' => "قاعة صف {$i}", 'name_en' => "Class {$i}", 'type' => 'class', 'capacity' => 50 + ($i % 4) * 10, 'status' => 'available']);
        }
        for ($i = 1; $i <= 8; $i++) {
            $rooms[] = Room::query()->create(['name_ar' => "مختبر {$i}", 'name_en' => "Lab {$i}", 'type' => 'lab', 'capacity' => 35 + ($i % 3) * 5, 'status' => 'available']);
        }

        return $rooms;
    }

    /** @return array{0: array<int, Course>, 1: array<int, CourseSection>} */
    private function catalogue(Department $department, Semester $semester): array
    {
        $courses = [];
        for ($i = 1; $i <= 22; $i++) {
            $hasLab = $i % 3 === 0;
            $courses[] = Course::query()->create([
                'department_id' => $department->id,
                'code' => 'CS'.str_pad((string) (100 + $i), 3, '0', STR_PAD_LEFT),
                'name_ar' => "مقرر {$i}",
                'name_en' => "Course {$i}",
                'required_hours' => $hasLab ? 2 : 3,
                'has_lab_component' => $hasLab,
            ]);
        }

        $sections = [];
        foreach ($courses as $index => $course) {
            $sections[] = CourseSection::query()->create([
                'course_id' => $course->id,
                'section_name' => 'Section A',
                'section_type' => 'room',
                'capacity' => 45 + ($index % 5) * 10,
            ]);
            $sections[] = CourseSection::query()->create([
                'course_id' => $course->id,
                'section_name' => 'Section B',
                'section_type' => $course->has_lab_component ? 'lab' : 'room',
                'capacity' => $course->has_lab_component ? 30 : (45 + (($index + 2) % 5) * 10),
            ]);
            CourseOffering::query()->create([
                'course_id' => $course->id,
                'semester_id' => $semester->id,
                'is_active' => true,
            ]);
        }

        return [$courses, $sections];
    }

    /**
     * Teaching staff, students, and the exams officer.
     *
     * No administrator, coordinator or management account: those are the ones a
     * real installation is seeded with, and a second of any of them here would
     * be a way around them.
     *
     * @return array<int, string> instructor ids, in creation order
     */
    private function people(Department $department, Specialization $specialization): array
    {
        $role = fn (string $code) => Role::query()->where('code', $code)->firstOrFail();
        $hash = Hash::make(self::PASSWORD);

        $make = function (string $roleCode, string $name, string $email, ?string $departmentId) use ($role, $hash): User {
            $user = new User([
                'role_id' => $role($roleCode)->id,
                'department_id' => $departmentId,
                'full_name' => $name,
                'email' => $email,
                'is_active' => true,
            ]);
            $user->password_hash = $hash;
            $user->save();
            UserSetting::query()->create(['user_id' => $user->id]);

            return $user;
        };

        $instructorIds = [];
        for ($i = 1; $i <= self::INSTRUCTORS; $i++) {
            $user = $make('instructor', "Dr. Instructor {$i}", "instructor{$i}@optitime.local", $department->id);
            $instructor = Instructor::query()->create([
                'user_id' => $user->id,
                'specialization_id' => $specialization->id,
                'min_work_hours_per_week' => 0,
                'max_work_hours_per_week' => 22 + ($i % 4) * 2,
            ]);
            $instructorIds[] = $instructor->id;
        }

        for ($i = 1; $i <= self::STUDENTS; $i++) {
            $user = $make('student', "Student {$i}", "student{$i}@optitime.local", $department->id);
            Student::query()->create([
                'user_id' => $user->id,
                'university_number' => 'STU-'.str_pad((string) $i, 5, '0', STR_PAD_LEFT),
                'completed_hours' => max(0, ($i % 140) - 10),
                'year_level' => (($i - 1) % 4) + 1,
                'study_status' => 'regular',
            ]);
        }

        $make('exam_officer', 'Exams User', 'exams@optitime.local', null);

        return $instructorIds;
    }

    /**
     * Gives every section a teacher, and every third one a second teacher.
     *
     * @param  array<int, CourseSection>  $sections
     * @param  array<int, string>  $instructorIds
     */
    private function assign(array $sections, array $instructorIds): void
    {
        $count = count($instructorIds);
        foreach ($sections as $index => $section) {
            CourseSectionInstructor::query()->create([
                'section_id' => $section->id,
                'instructor_id' => $instructorIds[$index % $count],
            ]);
            if ($index % 3 === 0) {
                CourseSectionInstructor::query()->create([
                    'section_id' => $section->id,
                    'instructor_id' => $instructorIds[($index + 7) % $count],
                ]);
            }
        }
    }
}
