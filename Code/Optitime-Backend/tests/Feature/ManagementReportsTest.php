<?php

namespace Tests\Feature;

use App\Models\CourseOffering;
use App\Models\CourseSectionInstructor;
use App\Models\Resource;
use App\Models\Room;
use App\Models\ScheduleSession;
use App\Models\Semester;
use App\Models\SemesterSchedulePlan;
use App\Models\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * What senior management is told about the week.
 *
 * Each report used to answer a smaller question than its name: occupancy
 * counted the rooms a plan touched rather than the hours it used them for,
 * peak periods grouped by start time so a lecture running across an hour was
 * invisible in it, resource "utilisation" returned the resources table with no
 * usage in it, and the compliance sweep answered with bare row ids.
 */
class ManagementReportsTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private Semester $semester;

    private SemesterSchedulePlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);

        $this->manager = User::query()
            ->whereHas('role', fn ($q) => $q->where('code', 'executive'))
            ->firstOrFail();
        $this->semester = Semester::query()->firstOrFail();

        // Start from a week of our own, so the readings below are arithmetic
        // rather than whatever the demo generator happened to lay out.
        SemesterSchedulePlan::query()->where('semester_id', $this->semester->id)->delete();
        $this->plan = SemesterSchedulePlan::query()->create([
            'semester_id' => $this->semester->id,
            'status' => 'published',
        ]);
    }

    private function lecture(string $room, string $day, string $start, string $end, ?string $sectionInstructor = null): ScheduleSession
    {
        $csi = $sectionInstructor
            ? CourseSectionInstructor::query()->with('section')->findOrFail($sectionInstructor)
            : CourseSectionInstructor::query()->with('section')->firstOrFail();
        $offering = CourseOffering::query()->firstOrCreate(
            ['course_id' => $csi->section->course_id, 'semester_id' => $this->semester->id],
            ['is_active' => true],
        );

        return ScheduleSession::query()->create([
            'schedule_plan_id' => $this->plan->id,
            'room_id' => $room,
            'section_instructor_id' => $csi->id,
            'course_offering_id' => $offering->id,
            'day_value' => $day,
            'start_time' => $start,
            'end_time' => $end,
        ]);
    }

    private function twoRooms(): array
    {
        $rooms = Room::query()->where('type', 'class')->orderBy('name_en')->take(2)->pluck('id')->all();
        $this->assertCount(2, $rooms, 'the seeder should leave at least two classrooms');

        return $rooms;
    }

    public function test_occupancy_is_measured_in_hours_not_in_rooms_touched(): void
    {
        [$busy, $quiet] = $this->twoRooms();
        // Four hours in one room, one hour in the other. Counting distinct
        // rooms — what this endpoint used to do — cannot tell these apart.
        $this->lecture($busy, 'sun', '08:00:00', '12:00:00');
        $this->lecture($quiet, 'sun', '08:00:00', '09:00:00');

        Sanctum::actingAs($this->manager);
        $response = $this->getJson('/api/management/reports/classroom-occupancy?semester_id='.$this->semester->id);
        $response->assertOk();

        $rooms = collect($response->json('rooms'));
        $busyRow = $rooms->firstWhere('id', $busy);
        $quietRow = $rooms->firstWhere('id', $quiet);

        $this->assertSame(4.0, (float) $busyRow['hours']);
        $this->assertSame(1.0, (float) $quietRow['hours']);
        $this->assertGreaterThan($quietRow['rate'], $busyRow['rate']);

        // 08:00-18:00 less an hour of lunch, five study days: 45 hours a room.
        $this->assertSame(45.0, (float) $busyRow['available_hours']);
        $this->assertSame(5.0, (float) $response->json('totals.booked_hours'));
        $this->assertSame(2, $response->json('totals.used_rooms'));
        $this->assertSame(
            Room::query()->count() - 2,
            $response->json('totals.idle_rooms'),
            'rooms nobody booked have to be countable',
        );
        // Arabic first, and the English name still on the wire for the toggle.
        $this->assertStringStartsWith('قاعة', (string) $busyRow['name']);
        $this->assertNotSame($busyRow['name'], $busyRow['name_en']);
    }

    public function test_a_lecture_spanning_an_hour_counts_towards_that_hour(): void
    {
        [$roomA, $roomB] = $this->twoRooms();
        // Neither of these starts at 10:00; both are running at 10:00.
        $this->lecture($roomA, 'mon', '09:00:00', '11:00:00');
        $this->lecture($roomB, 'mon', '09:30:00', '10:30:00');

        Sanctum::actingAs($this->manager);
        $response = $this->getJson('/api/management/reports/peak-periods?semester_id='.$this->semester->id);
        $response->assertOk();

        $windows = collect($response->json('windows'));
        // The window holding 10:00, whatever its edges turn out to be.
        $ten = $windows->first(
            fn ($row) => $row['day'] === 'monday' && $row['start'] <= '10:00' && $row['end'] > '10:00'
        );

        $this->assertNotNull($ten, 'the 10:00 window should exist even though nothing starts then');
        $this->assertSame(2, $ten['concurrent'], 'both lectures are running at 10:00');
        $this->assertSame(2, $ten['rooms_used']);
        $this->assertSame(Room::query()->count(), $ten['rooms_total']);
        // Cut where something starts or ends, so the reading is exact.
        $this->assertSame('09:30', $ten['start']);
        $this->assertSame('10:30', $ten['end']);

        // The busiest window leads, and it is one of the two that hold both.
        $this->assertSame(2, $response->json('totals.busiest.concurrent'));
    }

    public function test_days_come_back_named_not_as_stored_codes(): void
    {
        [$room] = $this->twoRooms();
        $this->lecture($room, 'sun', '08:00:00', '10:00:00');
        $this->lecture($room, 'tue', '08:00:00', '09:00:00');

        Sanctum::actingAs($this->manager);
        $response = $this->getJson('/api/management/reports/study-hours-distribution?semester_id='.$this->semester->id);
        $response->assertOk();

        $days = collect($response->json('days'));
        $this->assertSame(
            ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday'],
            $days->pluck('day')->all(),
            'every study day is listed, in week order, by its name',
        );
        $this->assertSame(2.0, (float) $days->firstWhere('day', 'sunday')['hours']);
        $this->assertSame(1.0, (float) $days->firstWhere('day', 'tuesday')['hours']);
        $this->assertSame(0, $days->firstWhere('day', 'wednesday')['sessions']);
        $this->assertSame('sunday', $response->json('totals.busiest_day'));

        // The hour-of-day profile spans the settings' teaching day.
        $hours = collect($response->json('hours'));
        $this->assertSame('08:00', $hours->first()['start']);
        $this->assertSame('18:00', $hours->last()['end']);
    }

    public function test_a_clash_is_reported_by_name_and_by_kind(): void
    {
        [$room] = $this->twoRooms();
        $this->lecture($room, 'wed', '09:00:00', '11:00:00');
        $this->lecture($room, 'wed', '10:00:00', '12:00:00');

        Sanctum::actingAs($this->manager);
        $response = $this->getJson('/api/management/reports/compliance-restrictions?semester_id='.$this->semester->id);
        $response->assertOk();
        $response->assertJsonPath('ok', false);

        $clash = collect($response->json('violations'))->firstWhere('type', 'room_overlap');
        $this->assertNotNull($clash);
        $this->assertSame('wednesday', $clash['day']);
        $this->assertSame('09:00', $clash['start']);
        $this->assertSame('room', $clash['subject']['kind']);
        $this->assertNotSame('', $clash['subject']['name'], 'the room is named, not numbered');
        $this->assertCount(2, $clash['sessions']);
        $this->assertNotSame('', $clash['sessions'][0]['course'], 'the clashing lecture is named');
        $this->assertNotSame('', $clash['sessions'][0]['room']);
        $this->assertGreaterThanOrEqual(1, $response->json('totals.by_type.room_overlap'));
    }

    public function test_a_room_too_small_for_its_section_is_a_violation(): void
    {
        $small = Room::query()->orderBy('capacity')->firstOrFail();
        $csi = CourseSectionInstructor::query()->with('section')->firstOrFail();
        $csi->section->update(['capacity' => (int) $small->capacity + 25]);

        $this->lecture($small->id, 'thu', '08:00:00', '09:00:00', $csi->id);

        Sanctum::actingAs($this->manager);
        $response = $this->getJson('/api/management/reports/compliance-restrictions?semester_id='.$this->semester->id);
        $response->assertOk();

        $tight = collect($response->json('violations'))->firstWhere('type', 'over_capacity');
        $this->assertNotNull($tight, 'a section larger than its room should be reported');
        $this->assertSame((int) $small->capacity + 25, $tight['subject']['needed']);
        $this->assertSame((int) $small->capacity, $tight['subject']['available']);
    }

    public function test_a_lecture_outside_the_teaching_frame_is_a_violation(): void
    {
        [$room] = $this->twoRooms();
        // Friday is not a study day, and 19:00 is past the end of the day.
        $this->lecture($room, 'fri', '19:00:00', '20:00:00');

        Sanctum::actingAs($this->manager);
        $response = $this->getJson('/api/management/reports/compliance-restrictions?semester_id='.$this->semester->id);
        $response->assertOk();

        $off = collect($response->json('violations'))->firstWhere('type', 'off_frame');
        $this->assertNotNull($off);
        $this->assertSame('friday', $off['day']);
    }

    public function test_resource_utilisation_reports_reach_and_use(): void
    {
        [$busy, $quiet] = $this->twoRooms();
        $projector = Resource::query()->firstOrFail();
        DB::table('room_resources')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'room_id' => $busy,
            'resource_id' => $projector->id,
        ]);
        $this->lecture($busy, 'sun', '08:00:00', '11:00:00');
        $this->lecture($quiet, 'sun', '08:00:00', '09:00:00');

        Sanctum::actingAs($this->manager);
        $response = $this->getJson('/api/management/reports/resource-utilization?semester_id='.$this->semester->id);
        $response->assertOk();

        $row = collect($response->json('resources'))->firstWhere('id', $projector->id);
        $this->assertSame(1, $row['rooms']);
        $this->assertSame(3.0, (float) $row['hours'], 'the teaching that depends on it, in hours');
        $this->assertSame(0.75, (float) $row['share'], 'three of the four hours taught this week');
        $this->assertSame(Room::query()->count() - 1, $response->json('totals.rooms_bare'));
        $this->assertStringStartsWith('جهاز', (string) $row['name']);
    }

    public function test_the_overview_reads_the_whole_week_at_once(): void
    {
        [$roomA, $roomB] = $this->twoRooms();
        $this->lecture($roomA, 'sun', '08:00:00', '10:00:00');
        $this->lecture($roomB, 'mon', '09:00:00', '10:00:00');

        Sanctum::actingAs($this->manager);
        $response = $this->getJson('/api/management/reports/overview');
        $response->assertOk();

        $response->assertJsonPath('state', 'published');
        $response->assertJsonPath('semester.id', (string) $this->semester->id);
        $response->assertJsonPath('totals.sessions', 2);
        $this->assertSame(3.0, (float) $response->json('totals.weekly_hours'));
        $this->assertSame(45.0, (float) $response->json('frame.teaching_hours_per_week'));
        $this->assertSame('sunday', $response->json('busiest_day.day'));
        $this->assertIsArray($response->json('alerts'));
        $this->assertIsArray($response->json('week'));
        $this->assertSame(5, count($response->json('week')));
        // Alerts are machine keys, so the reader's language decides the words.
        foreach ($response->json('alerts') as $alert) {
            $this->assertMatchesRegularExpression('/^[a-z_]+$/', $alert['code']);
            $this->assertGreaterThan(0, $alert['count']);
        }
    }

    public function test_an_unpublished_term_says_so_rather_than_reading_as_empty(): void
    {
        $this->plan->update(['status' => 'draft']);

        Sanctum::actingAs($this->manager);
        $overview = $this->getJson('/api/management/reports/overview?semester_id='.$this->semester->id);
        $overview->assertOk()->assertJsonPath('state', 'not_published');
        $this->assertSame(Room::query()->count(), $overview->json('catalogue.rooms'));

        $occupancy = $this->getJson('/api/management/reports/classroom-occupancy?semester_id='.$this->semester->id);
        $occupancy->assertOk()->assertJsonPath('state', 'not_published');
        $this->assertSame(Room::query()->count(), $occupancy->json('totals.total_rooms'));
    }

    public function test_a_reader_with_no_report_permission_cannot_open_the_overview(): void
    {
        $student = User::query()->whereHas('role', fn ($q) => $q->where('code', 'student'))->firstOrFail();

        Sanctum::actingAs($student);
        // Students hold dashboard.view, which is what the route asks for.
        $this->getJson('/api/management/reports/overview')->assertForbidden();
    }

    public function test_lab_work_placed_outside_a_lab_is_named(): void
    {
        $lab = Room::query()->where('type', 'lab')->firstOrFail();
        [$classroom] = $this->twoRooms();
        $csi = CourseSectionInstructor::query()->with('section.course')->firstOrFail();
        $csi->section->course->update(['has_lab_component' => true]);

        $this->lecture($lab->id, 'sun', '08:00:00', '10:00:00', $csi->id);
        $this->lecture($classroom, 'mon', '08:00:00', '09:00:00', $csi->id);

        Sanctum::actingAs($this->manager);
        $response = $this->getJson('/api/management/reports/lab-utilization?semester_id='.$this->semester->id);
        $response->assertOk();

        $this->assertSame(2.0, (float) $response->json('totals.lab_hours'));
        $this->assertSame(1, $response->json('totals.misplaced'));
        $misplaced = $response->json('misplaced.0');
        $this->assertNotSame('', $misplaced['course']);
        $this->assertSame('monday', $misplaced['day']);
        $this->assertSame('08:00', $misplaced['start']);
    }
}
