<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Faculty;
use App\Models\Specialization;
use App\Models\User;
use Database\Seeders\AcademicStructureSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The faculties an installation starts with.
 *
 * A course needs a department and a department needs a faculty, so a database
 * with no faculty cannot have a catalogue built in it at all. These are seeded
 * as configuration rather than left for somebody to type in before the product
 * can be used for anything.
 */
class AcademicStructureTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_clean_install_comes_with_faculties_and_their_departments(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(3, Faculty::query()->count());
        $this->assertSame(6, Department::query()->count());

        foreach (AcademicStructureSeeder::FACULTIES as $code => $definition) {
            $faculty = Faculty::query()->where('code', $code)->first();
            $this->assertNotNull($faculty, "the {$code} faculty should exist");
            $this->assertSame($definition['name_ar'], $faculty->name_ar);
            $this->assertTrue($faculty->is_active);

            // Each department is filed under its own faculty, not left loose.
            foreach (array_keys($definition['departments']) as $departmentCode) {
                $department = Department::query()->where('code', $departmentCode)->first();
                $this->assertNotNull($department, "the {$departmentCode} department should exist");
                $this->assertSame((string) $faculty->id, (string) $department->faculty_id);
            }
        }
    }

    public function test_each_department_brings_a_specialization_of_its_own(): void
    {
        $this->seed(DatabaseSeeder::class);

        // A specialization is what somebody is hired for, and that is narrower
        // than a faculty: networks and software engineering are both informatics.
        $this->assertSame(6, Specialization::query()->count());

        $codes = [];
        foreach (AcademicStructureSeeder::FACULTIES as $definition) {
            foreach ($definition['departments'] as $departmentCode => $department) {
                [, , $code, $nameAr] = $department;
                $codes[] = $code;

                $specialization = Specialization::query()->where('code', $code)->first();
                $this->assertNotNull($specialization, "the {$code} specialization should exist");
                $this->assertSame($nameAr, $specialization->name_ar);
                $this->assertSame(
                    $code,
                    AcademicStructureSeeder::specializationFor($departmentCode),
                    "{$departmentCode} is not paired with its own specialization",
                );
            }
        }

        $this->assertSame($codes, array_unique($codes), 'no two departments share a specialization');
        $this->assertNull(AcademicStructureSeeder::specializationFor('nonesuch'));
    }

    public function test_seeding_twice_adds_nothing_and_keeps_a_rename(): void
    {
        $this->seed(DatabaseSeeder::class);

        $faculty = Faculty::query()->where('code', 'civil')->firstOrFail();
        $faculty->update(['name_en' => 'Faculty of Civil Engineering', 'graduation_hours' => 180]);

        $this->seed(AcademicStructureSeeder::class);

        $this->assertSame(3, Faculty::query()->count());
        $this->assertSame(6, Department::query()->count());
        $this->assertSame(6, Specialization::query()->count());

        $fresh = Faculty::query()->where('code', 'civil')->firstOrFail();
        $this->assertSame('Faculty of Civil Engineering', $fresh->name_en, 'a rename survives a re-seed');
        $this->assertSame(180, $fresh->graduation_hours);
    }

    /**
     * Codes are unique system-wide, so the demo world and a real installation
     * have to be able to run in either order without colliding.
     */
    public function test_the_demo_world_sits_alongside_the_seeded_structure(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DemoDataSeeder::class);

        // The demo reuses the informatics faculty and its software department.
        $this->assertSame(3, Faculty::query()->count());
        $this->assertSame(6, Department::query()->count());
        $this->assertGreaterThan(0, \App\Models\Course::query()->count());
    }

    public function test_the_structure_can_be_seeded_before_or_after_the_demo_world(): void
    {
        $this->seed(RbacSeeder::class);
        $this->seed(DemoDataSeeder::class);
        $this->seed(AcademicStructureSeeder::class);

        $this->assertSame(3, Faculty::query()->count());
        $this->assertSame(6, Department::query()->count());
        // The demo's own specialization plus one per department.
        $this->assertSame(7, Specialization::query()->count());
    }

    public function test_an_administrator_sees_the_structure_on_the_organisation_screen(): void
    {
        $this->seed(DatabaseSeeder::class);
        Sanctum::actingAs(User::query()->where('email', 'admin@optitime.local')->firstOrFail());

        $rows = collect($this->getJson('/api/admin/faculties')->assertOk()->json());
        $this->assertCount(3, $rows);

        $informatics = $rows->firstWhere('code', 'informatics');
        $this->assertNotNull($informatics);
        $this->assertSame(2, $informatics['departments_count'] ?? null);

        $this->assertCount(6, $this->getJson('/api/admin/specializations')->assertOk()->json());
    }

    public function test_a_course_can_be_created_straight_after_seeding(): void
    {
        $this->seed(DatabaseSeeder::class);
        Sanctum::actingAs(User::query()->where('email', 'coordinator@optitime.local')->firstOrFail());

        // The point of seeding the structure: the catalogue is usable at once,
        // rather than needing a faculty and a department typed in first.
        $department = Department::query()->where('code', 'software')->firstOrFail();

        $this->postJson('/api/admin/courses', [
            'department_id' => $department->id,
            'code' => 'CS101',
            'name_ar' => 'مقدمة في البرمجة',
            'name_en' => 'Introduction to Programming',
            'required_hours' => 3,
            'has_lab_component' => false,
        ])->assertCreated();

        $this->assertSame(1, \App\Models\Course::query()->count());
    }
}
