<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\CourseOffering;
use App\Models\CourseSectionInstructor;
use App\Models\Room;
use App\Models\ScheduleGenerationJob;
use App\Models\Semester;
use App\Models\User;
use App\Models\UserDeviceToken;
use App\Scheduling\HardConstraintValidator;
use App\Scheduling\Placement;
use App\Scheduling\PlacementEvent;
use App\Scheduling\RoomRef;
use App\Scheduling\ScheduleSettings;
use App\Scheduling\SchedulingContext;
use App\Services\NotificationContent;
use App\Services\NotificationDispatchService;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SystemNotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        // Observers are silent in console runs by default; tests run in console.
        config(['optitime.notifications.observers_in_console' => true]);
    }

    public function test_new_account_receives_a_welcome_notification(): void
    {
        $user = User::factory()->create();

        $this->assertDatabaseHas('notifications', ['user_id' => $user->id, 'type' => 'account_created']);
    }

    public function test_password_change_raises_a_security_notification(): void
    {
        $user = User::factory()->create();
        $user->update(['password_hash' => Hash::make('a-different-password')]);

        $this->assertDatabaseHas('notifications', ['user_id' => $user->id, 'type' => 'password_changed']);
    }

    public function test_room_going_out_of_service_notifies_coordinators_once_within_the_window(): void
    {
        $coordinator = User::query()
            ->where('is_active', true)
            ->whereHas('role', fn ($q) => $q->where('code', 'coordinator'))
            ->firstOrFail();
        $room = Room::query()->where('status', 'available')->firstOrFail();

        $room->update(['status' => 'maintenance']);
        $room->update(['status' => 'available']);
        $room->update(['status' => 'maintenance']);

        $this->assertSame(1, AppNotification::query()
            ->where('user_id', $coordinator->id)
            ->where('type', 'room_unavailable')
            ->count());
    }

    public function test_repeated_notifications_are_deduplicated_within_the_window(): void
    {
        $user = User::factory()->create();
        $dispatch = app(NotificationDispatchService::class);

        $dispatch->notifyUsers([$user->id], 'Availability updated', 'x', 'availability_updated', 'low', [], 'availability:1', 30);
        $dispatch->notifyUsers([$user->id], 'Availability updated', 'x', 'availability_updated', 'low', [], 'availability:1', 30);
        $dispatch->notifyUsers([$user->id], 'Availability updated', 'x', 'availability_updated', 'low', [], 'availability:2', 30);

        $this->assertSame(2, AppNotification::query()->where('user_id', $user->id)->where('type', 'availability_updated')->count());
    }

    public function test_a_browser_token_moves_to_the_account_that_registers_it(): void
    {
        [$first, $second] = User::query()
            ->whereHas('role.permissions', fn ($q) => $q->where('code', 'notifications.update'))
            ->limit(2)
            ->get()
            ->all();
        $token = str_repeat('t', 40);

        Sanctum::actingAs($first);
        $this->postJson('/api/notifications/devices', ['fcm_token' => $token])->assertStatus(201);
        Sanctum::actingAs($second);
        $this->postJson('/api/notifications/devices', ['fcm_token' => $token])->assertStatus(201);

        $owners = UserDeviceToken::query()->where('fcm_token_sha256', hash('sha256', $token))->pluck('user_id')->all();
        $this->assertSame([(string) $second->id], array_map('strval', $owners));
    }

    public function test_requester_is_notified_when_generation_finishes(): void
    {
        $coordinator = User::query()->where('email', 'coordinator@optitime.local')->firstOrFail();
        Sanctum::actingAs($coordinator);

        $semesterId = (string) Semester::query()->value('id');
        $csi = CourseSectionInstructor::query()
            ->whereHas('section', fn ($q) => $q->where('section_type', 'room'))
            ->with('section')
            ->firstOrFail();
        $offering = CourseOffering::query()
            ->where('course_id', $csi->section->course_id)
            ->where('semester_id', $semesterId)
            ->firstOrFail();

        $jobId = (string) $this->postJson('/api/schedule/generate', [
            'algorithm' => 'backtracking',
            'semester_id' => $semesterId,
            'seed' => 7,
            'baseDraft' => ['sessions' => [['course_offering_id' => $offering->id, 'section_instructor_id' => $csi->id]]],
        ])->assertStatus(202)->json('job_id');

        $this->artisan('schedule-generation:process --limit=1')->assertExitCode(0);

        $job = ScheduleGenerationJob::query()->findOrFail($jobId);
        $expectedType = $job->status === 'completed' ? 'schedule_generation_completed' : 'schedule_generation_failed';
        $this->assertDatabaseHas('notifications', ['user_id' => $coordinator->id, 'type' => $expectedType]);
        $this->assertSame(100, (int) $job->progress);
    }

    public function test_a_crashed_running_job_is_closed_out_and_the_requester_told(): void
    {
        $coordinator = User::query()->where('email', 'coordinator@optitime.local')->firstOrFail();
        $job = ScheduleGenerationJob::query()->create([
            'requested_by_user_id' => $coordinator->id,
            'status' => 'running',
            'algorithm' => 'genetic',
            'semester_id' => (string) Semester::query()->value('id'),
            'request_payload' => [],
            'progress' => 40,
            'queued_at' => now()->subMinutes(45),
            'started_at' => now()->subMinutes(40),
        ]);

        $this->artisan('schedule-generation:process --limit=1')->assertExitCode(0);

        $this->assertSame('failed', $job->fresh()->status);
        $this->assertDatabaseHas('notifications', ['user_id' => $coordinator->id, 'type' => 'schedule_generation_failed']);
    }

    public function test_overlap_sweep_matches_a_naive_all_pairs_scan(): void
    {
        $settings = ScheduleSettings::fromArray(['hard_constraints' => [
            'no_instructor_overlap' => ['enabled' => true],
            'no_room_overlap' => ['enabled' => true],
            'no_section_overlap' => ['enabled' => true],
        ]]);
        $rooms = ['r1' => new RoomRef('r1', 40, false), 'r2' => new RoomRef('r2', 40, false)];
        $validator = new HardConstraintValidator;
        mt_srand(99);

        for ($round = 0; $round < 60; $round++) {
            $events = [];
            $assignments = [];
            for ($i = 0; $i < 24; $i++) {
                $events[] = new PlacementEvent($i, null, 'c'.($i % 5), 's'.($i % 6), 'i'.($i % 4), 'o', 'csi', 10, false, null, null);
                $start = 480 + 30 * mt_rand(0, 10);
                $assignments[$i] = new Placement(['sunday', 'monday'][mt_rand(0, 1)], $start, $start + 30 * mt_rand(1, 3), mt_rand(0, 1) ? 'r1' : 'r2');
            }

            $expected = ['no_instructor_overlap' => 0, 'no_room_overlap' => 0, 'no_section_overlap' => 0];
            for ($i = 0; $i < 24; $i++) {
                for ($j = $i + 1; $j < 24; $j++) {
                    $a = $assignments[$i];
                    $b = $assignments[$j];
                    if ($a->day !== $b->day || ! ($a->startMin < $b->endMin && $b->startMin < $a->endMin)) {
                        continue;
                    }
                    $expected['no_instructor_overlap'] += (int) ($events[$i]->instructorId === $events[$j]->instructorId);
                    $expected['no_room_overlap'] += (int) ($a->roomId === $b->roomId);
                    $expected['no_section_overlap'] += (int) ($events[$i]->courseSectionId === $events[$j]->courseSectionId);
                }
            }

            $result = $validator->evaluate($assignments, $events, $settings, $rooms, SchedulingContext::empty(), false);
            foreach ($expected as $key => $count) {
                $this->assertSame($count, $result['by_constraint'][$key] ?? 0, "round {$round}: {$key}");
            }
        }
    }

    public function test_push_text_uses_arabic_names_and_keeps_values_isolated(): void
    {
        $assignment = NotificationContent::forPush('section_assigned', [
            'course_code' => 'CS101',
            'course_name' => 'Intro to Programming',
            'course_name_ar' => 'مقدمة في البرمجة',
        ], 'New teaching assignment', 'x');
        $this->assertStringContainsString('مقدمة في البرمجة', $assignment['body_ar']);
        $this->assertStringContainsString('Intro to Programming', $assignment['body_en']);
        // Codes and names are wrapped so they cannot reorder the Arabic sentence.
        $this->assertStringContainsString(mb_chr(0x2068).'CS101', $assignment['body_ar']);

        // Missing values fall back to Arabic wording, never to English words.
        $availability = NotificationContent::forPush('availability_updated', [], 'Availability updated', 'x');
        $this->assertStringContainsString('أحد المدرّسين', $availability['body_ar']);
        $this->assertStringNotContainsString('An instructor', $availability['body_ar']);

        $room = NotificationContent::forPush('room_unavailable', ['room_name' => 'Hall B2', 'room_name_ar' => 'قاعة ب2'], 'Room unavailable', 'x');
        $this->assertStringContainsString('قاعة ب2', $room['body_ar']);
        $this->assertStringContainsString('Hall B2', $room['body_en']);
    }
}
