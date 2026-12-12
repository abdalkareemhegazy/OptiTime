<?php

namespace Tests\Feature;

use App\Models\Faculty;
use App\Models\Resource;
use App\Models\Room;
use App\Models\Semester;
use App\Models\User;
use App\Services\ScheduleGenerateService;
use Database\Seeders\CampusSeeder;
use Database\Seeders\SampleUniversitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Building one college's week instead of the whole institution's.
 *
 * A coordinator running a faculty does not want the other faculties' lectures
 * in the result, and a campus is not one undivided pool: a room can belong to a
 * college, and a room that belongs to none is shared by all of them. These
 * check that narrowing the request narrows the answer, and — the part that is
 * easy to get wrong — that narrowing it loses nothing.
 */
class ScheduleFacultyScopeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SampleUniversitySeeder::class);
    }

    private function semesterId(): string
    {
        return (string) Semester::query()->where('is_active', true)->firstOrFail()->id;
    }

    /** @return array<string, mixed> */
    private function generateFor(?Faculty $faculty): array
    {
        return (new ScheduleGenerateService)->generate(
            'backtracking',
            $this->semesterId(),
            null, null, null, null, 7, null, null,
            $faculty ? ['faculty_id' => (string) $faculty->id] : null,
        );
    }

    /* ---- The scope ---------------------------------------------------------- */

    public function test_a_faculty_week_holds_only_that_faculty_s_lectures(): void
    {
        $faculty = Faculty::query()->where('code', 'informatics')->firstOrFail();
        $result = $this->generateFor($faculty);

        $this->assertTrue($result['success'], (string) ($result['reason'] ?? ''));
        $this->assertNotEmpty($result['sessions']);

        $ownCourseIds = \App\Models\Course::query()
            ->whereIn('department_id', $faculty->departments()->select('id'))
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all();

        foreach ($result['sessions'] as $session) {
            $this->assertContains(
                (string) $session['course_id'],
                $ownCourseIds,
                'a lecture from another college turned up in this one\'s week',
            );
        }
    }

    public function test_the_colleges_together_come_to_the_whole_institution(): void
    {
        $whole = $this->generateFor(null);
        $this->assertTrue($whole['success']);

        $summed = 0;
        foreach (Faculty::query()->get() as $faculty) {
            $result = $this->generateFor($faculty);
            $this->assertTrue($result['success'], "{$faculty->name_en}: ".($result['reason'] ?? ''));
            $summed += count($result['sessions']);
        }

        // Narrowing must not drop anybody: every lecture belongs to exactly one
        // college, so the parts have to add up to the whole.
        $this->assertSame(
            count($whole['sessions']),
            $summed,
            'generating college by college does not cover the same teaching as generating everything',
        );
    }

    public function test_every_scoped_week_is_free_of_clashes(): void
    {
        foreach (Faculty::query()->get() as $faculty) {
            $result = $this->generateFor($faculty);
            $this->assertSame(
                0,
                (int) ($result['meta']['hard_violations'] ?? -1),
                "{$faculty->name_en} produced a week that breaks a hard rule",
            );
        }
    }

    public function test_asking_for_a_college_that_teaches_nothing_says_so(): void
    {
        $empty = Faculty::query()->create([
            'code' => 'empty',
            'name_ar' => 'كلية بلا مقررات',
            'name_en' => 'Faculty with no courses',
            'graduation_hours' => 120,
            'studying_level' => 'bachelor',
            'color' => '#123456',
            'is_active' => true,
        ]);

        $result = $this->generateFor($empty);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('faculty', (string) $result['reason']);
    }

    /* ---- The campus --------------------------------------------------------- */

    public function test_a_college_s_own_room_is_not_offered_to_another_college(): void
    {
        $informatics = Faculty::query()->where('code', 'informatics')->firstOrFail();
        $civil = Faculty::query()->where('code', 'civil')->firstOrFail();

        $lab = Room::query()->where('name_ar', 'مختبر الحاسوب 1')->firstOrFail();
        $lab->update(['faculty_id' => $informatics->id]);

        $service = new ScheduleGenerateService;
        $rooms = new \ReflectionMethod($service, 'resolveRooms');
        $rooms->setAccessible(true);

        $forCivil = collect($rooms->invoke($service, null, ['faculty_id' => (string) $civil->id]))
            ->pluck('id')->map(fn ($id) => (string) $id);
        $forInformatics = collect($rooms->invoke($service, null, ['faculty_id' => (string) $informatics->id]))
            ->pluck('id')->map(fn ($id) => (string) $id);

        $this->assertNotContains((string) $lab->id, $forCivil);
        $this->assertContains((string) $lab->id, $forInformatics);

        // A room nobody owns stays on the table for everyone.
        $shared = Room::query()->whereNull('faculty_id')->firstOrFail();
        $this->assertContains((string) $shared->id, $forCivil);
        $this->assertContains((string) $shared->id, $forInformatics);
    }

    public function test_the_rooms_screen_can_be_narrowed_to_one_college(): void
    {
        Sanctum::actingAs(User::query()->where('email', 'coordinator@optitime.local')->firstOrFail());

        $faculty = Faculty::query()->where('code', 'civil')->firstOrFail();
        $room = Room::query()->where('name_ar', 'مختبر ميكانيك الترب')->firstOrFail();
        $room->update(['faculty_id' => $faculty->id]);

        $all = collect($this->getJson('/api/admin/rooms')->assertOk()->json());
        $mine = collect($this->getJson("/api/admin/rooms?faculty_id={$faculty->id}")->assertOk()->json());
        $onlyMine = collect(
            $this->getJson("/api/admin/rooms?faculty_id={$faculty->id}&exclude_shared=1")->assertOk()->json()
        );

        $owned = Room::query()->where('faculty_id', $faculty->id)->count();
        $shared = Room::query()->whereNull('faculty_id')->count();

        // Unfiltered is everything; filtered keeps the college's rooms and the
        // shared ones; excluding shared leaves just the college's.
        $this->assertSame(Room::query()->count(), $all->count());
        $this->assertTrue($mine->contains('id', (string) $room->id));
        $this->assertSame($owned + $shared, $mine->count());
        $this->assertSame($owned, $onlyMine->count());
        $this->assertTrue($onlyMine->contains('id', (string) $room->id));

        // And nothing from another college slipped into either list.
        foreach ($onlyMine as $row) {
            $this->assertSame((string) $faculty->id, (string) $row['faculty_id']);
        }
        foreach ($mine as $row) {
            $this->assertContains((string) ($row['faculty_id'] ?? ''), ['', (string) $faculty->id]);
        }
    }

    public function test_equipment_can_be_narrowed_the_same_way(): void
    {
        Sanctum::actingAs(User::query()->where('email', 'coordinator@optitime.local')->firstOrFail());

        $faculty = Faculty::query()->where('code', 'informatics')->firstOrFail();
        $kit = Resource::query()->where('name_ar', 'تجهيزات شبكات')->firstOrFail();
        $kit->update(['faculty_id' => $faculty->id]);

        $mine = collect($this->getJson("/api/admin/resources?faculty_id={$faculty->id}")->assertOk()->json());
        $other = Faculty::query()->where('code', 'business')->firstOrFail();
        $theirs = collect($this->getJson("/api/admin/resources?faculty_id={$other->id}")->assertOk()->json());

        $this->assertTrue($mine->contains('id', (string) $kit->id));
        $this->assertFalse($theirs->contains('id', (string) $kit->id));
    }

    public function test_the_campus_is_divided_the_way_a_campus_actually_is(): void
    {
        // Laboratories belong to the college whose work they are fitted for.
        foreach ([
            'مختبر الحاسوب 1' => 'informatics',
            'مختبر الشبكات' => 'informatics',
            'مختبر ميكانيك الترب' => 'civil',
            'مختبر المساحة' => 'civil',
            'مختبر بحوث التسويق' => 'business',
        ] as $name => $code) {
            $room = Room::query()->where('name_ar', $name)->firstOrFail();
            $faculty = Faculty::query()->where('code', $code)->firstOrFail();
            $this->assertSame(
                (string) $faculty->id,
                (string) $room->faculty_id,
                "{$name} should belong to {$code}",
            );
        }

        // Lecture halls belong to nobody, because everybody teaches in them.
        foreach (['مدرج المؤتمرات', 'قاعة متعددة الأغراض 1', 'مدرج الهندسة أ'] as $name) {
            $this->assertNull(
                Room::query()->where('name_ar', $name)->firstOrFail()->faculty_id,
                "{$name} is a shared hall and should belong to no college",
            );
        }

        // Specialist kit is owned; a projector is not.
        $this->assertNotNull(Resource::query()->where('name_ar', 'جهاز مساحة تيودوليت')->firstOrFail()->faculty_id);
        $this->assertNull(Resource::query()->where('name_ar', 'جهاز عرض')->firstOrFail()->faculty_id);

        // Every college has rooms and kit of its own, and plenty is shared.
        foreach (Faculty::query()->get() as $faculty) {
            $this->assertGreaterThan(
                0,
                Room::query()->where('faculty_id', $faculty->id)->count(),
                "{$faculty->name_en} owns no rooms at all",
            );
            $this->assertGreaterThan(
                0,
                Resource::query()->where('faculty_id', $faculty->id)->count(),
                "{$faculty->name_en} owns no equipment at all",
            );
        }
        $this->assertGreaterThan(0, Room::query()->whereNull('faculty_id')->count());
        $this->assertGreaterThan(0, Resource::query()->whereNull('faculty_id')->count());
    }

    public function test_a_college_keeps_a_room_somebody_moved_to_it(): void
    {
        $business = Faculty::query()->where('code', 'business')->firstOrFail();
        $hall = Room::query()->where('name_ar', 'مدرج المؤتمرات')->firstOrFail();
        $hall->update(['faculty_id' => $business->id]);

        // Re-seeding fills in blanks; it does not overrule a decision.
        $this->seed(CampusSeeder::class);

        $this->assertSame(
            (string) $business->id,
            (string) $hall->fresh()->faculty_id,
            'the seeder dragged a deliberately reassigned room back',
        );
    }
}
