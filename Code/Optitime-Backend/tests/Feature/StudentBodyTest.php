<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Faculty;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\SampleUniversitySeeder;
use Database\Seeders\StudentBodySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * A register that belongs to the colleges that teach it.
 *
 * The students screen groups by college, and a student reaches theirs through
 * the department on their account — so the thing worth checking is not that
 * rows exist but that every one of them lands somewhere, that the colleges are
 * all represented, and that their progress means something against their own
 * programme rather than against a number invented for the seeder.
 */
class StudentBodyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SampleUniversitySeeder::class);
    }

    public function test_every_department_has_students_reading_for_it(): void
    {
        foreach (array_keys(StudentBodySeeder::STUDENTS) as $code) {
            $department = Department::query()->where('code', $code)->firstOrFail();
            $this->assertGreaterThan(
                0,
                User::query()->where('department_id', $department->id)->whereHas('student')->count(),
                "the {$code} department has nobody reading for it",
            );
        }

        $expected = array_sum(array_map('count', StudentBodySeeder::STUDENTS));
        $this->assertSame($expected, Student::query()->count());
    }

    public function test_every_student_reaches_a_college(): void
    {
        // A student with no department appears in no college's box, so they
        // would simply be missing from the page that is meant to list them.
        foreach (Student::query()->with('user.department.faculty')->get() as $student) {
            $this->assertNotNull(
                $student->user?->department?->faculty,
                "{$student->user?->full_name} belongs to no college",
            );
        }

        foreach (Faculty::query()->get() as $faculty) {
            $count = User::query()
                ->whereHas('student')
                ->whereIn('department_id', $faculty->departments()->select('id'))
                ->count();
            $this->assertGreaterThan(0, $count, "{$faculty->name_en} has no students");
        }
    }

    public function test_nobody_is_registered_twice(): void
    {
        $students = User::query()->whereHas('student')->get();

        $this->assertSame($students->count(), $students->pluck('email')->unique()->count());
        $this->assertSame($students->count(), $students->pluck('full_name')->unique()->count());
        $this->assertSame(
            Student::query()->count(),
            Student::query()->distinct()->count('university_number'),
        );
    }

    public function test_progress_is_measured_against_their_own_programme(): void
    {
        foreach (Student::query()->with('user.department.faculty')->get() as $student) {
            $faculty = $student->user->department->faculty;
            $graduationHours = (int) $faculty->graduation_hours;

            $this->assertLessThanOrEqual(
                (int) $faculty->studying_level,
                (int) $student->year_level,
                "{$student->user->full_name} is in a year their programme does not have",
            );

            if ($student->study_status === 'graduated') {
                $this->assertGreaterThanOrEqual(
                    $graduationHours,
                    (int) $student->completed_hours,
                    'a graduate who has not met the graduation hours',
                );

                continue;
            }

            // Anybody still reading is short of the line, or they would be a
            // graduate and the screens would ask why they are not.
            $this->assertLessThan(
                $graduationHours,
                (int) $student->completed_hours,
                "{$student->user->full_name} has met the hours but is still reading",
            );
            $this->assertGreaterThanOrEqual(0, (int) $student->completed_hours);
        }
    }

    public function test_the_register_is_not_one_row_repeated(): void
    {
        $students = Student::query()->get();

        $this->assertGreaterThan(3, $students->pluck('year_level')->unique()->count());
        $this->assertGreaterThan(10, $students->pluck('completed_hours')->unique()->count());

        // The states the filters exist to find are all represented.
        $this->assertGreaterThan(0, $students->where('study_status', 'suspended')->count());
        $this->assertGreaterThan(0, $students->where('study_status', 'graduated')->count());
        $this->assertGreaterThan(0, $students->where('study_status', 'regular')->count());
        $this->assertGreaterThan(
            0,
            User::query()->whereHas('student')->where('is_active', false)->count(),
            'no deactivated account, so that filter matches nothing',
        );
    }

    public function test_a_suspended_student_is_not_a_deactivated_account(): void
    {
        // Two different things: one has stopped studying, the other cannot sign
        // in. Conflating them would hide one of the two on every screen.
        foreach (Student::query()->where('study_status', 'suspended')->with('user')->get() as $student) {
            $this->assertTrue((bool) $student->user->is_active);
        }
    }

    public function test_re_seeding_enrols_nobody_twice(): void
    {
        $before = Student::query()->count();
        $users = User::query()->count();

        $this->seed(StudentBodySeeder::class);

        $this->assertSame($before, Student::query()->count());
        $this->assertSame($users, User::query()->count());
    }

    public function test_the_register_refuses_to_run_in_production(): void
    {
        // One password for seventy-two accounts has no business in a live
        // installation, and the seeder is what enforces that.
        app()['env'] = 'production';
        $before = Student::query()->count();

        (new StudentBodySeeder)->run();

        $this->assertSame($before, Student::query()->count());
    }

    /* ---- What it looks like from the screen --------------------------------- */

    public function test_an_administrator_sees_the_register_with_its_colleges(): void
    {
        Sanctum::actingAs(User::query()->where('email', 'admin@optitime.local')->firstOrFail());

        $rows = collect($this->getJson('/api/admin/students')->assertOk()->json());
        $this->assertSame(Student::query()->count(), $rows->count());

        // The screen groups by college, and it can only do that from the
        // department each row carries.
        $this->assertTrue($rows->every(fn ($row) => ! empty($row['department_id'])));
    }

    public function test_a_student_can_sign_in(): void
    {
        $user = User::query()->where('email', 'basel.halabi@optitime.local')->firstOrFail();
        $this->assertSame('باسل الحلبي', $user->full_name);

        $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => env('STUDENT_PASSWORD'),
        ])->assertOk();
    }
}
