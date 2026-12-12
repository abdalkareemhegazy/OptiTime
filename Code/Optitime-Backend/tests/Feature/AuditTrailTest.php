<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Room;
use App\Models\User;
use App\Services\AuditCatalogue;
use App\Services\AuditLogger;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * What the trail records, and how readable it is once recorded.
 *
 * Every entry used to be filed under the module "api" with the event type
 * "info", described by the PHP class of the row that changed, and whole areas
 * of the system — signing in, being refused, generating a timetable — wrote
 * nothing at all.
 */
class AuditTrailTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->admin = User::query()->whereHas('role', fn ($q) => $q->where('code', 'admin'))->firstOrFail();
    }

    private function newRoom(array $overrides = []): array
    {
        return array_merge([
            'name_ar' => 'قاعة التدقيق',
            'name_en' => 'Audit Hall',
            'type' => 'class',
            'capacity' => 40,
        ], $overrides);
    }

    public function test_an_entry_says_what_changed_rather_than_which_class_held_it(): void
    {
        Sanctum::actingAs($this->admin);
        AuditLog::query()->delete();

        $this->postJson('/api/admin/rooms', $this->newRoom())->assertCreated();

        $entry = AuditLog::query()->where('action', 'rooms.create')->firstOrFail();

        $this->assertSame('rooms', $entry->module, 'the entry is filed under the area it belongs to');
        $this->assertSame('success', $entry->event_type, 'creating something is a success, not an "info"');
        $this->assertSame('rooms', $entry->target_table, 'the target is a table, not App\\Models\\Room');
        $this->assertSame('قاعة التدقيق', $entry->description, 'the entry names the room a reader would know');
        $this->assertSame((string) $this->admin->id, (string) $entry->actor_user_id);
    }

    public function test_entries_of_one_request_carry_the_request_id_the_caller_was_given(): void
    {
        Sanctum::actingAs($this->admin);
        AuditLog::query()->delete();

        $response = $this->postJson('/api/admin/rooms', $this->newRoom(['name_en' => 'Traced Hall']))->assertCreated();
        $header = $response->headers->get('X-Request-Id');

        $entry = AuditLog::query()->where('action', 'rooms.create')->firstOrFail();

        $this->assertNotEmpty($header, 'every request is given an id');
        // The column existed and was never filled, so the page showed a dash.
        $this->assertSame($header, $entry->request_id);
    }

    public function test_a_secret_never_reaches_the_trail(): void
    {
        AuditLog::query()->delete();

        AuditLogger::record(
            action: 'users.create',
            user: $this->admin,
            entity: User::class,
            entityId: $this->admin->id,
            payload: [
                'email' => 'someone@optitime.local',
                'password' => 'super-secret-9',
                'password_hash' => 'hashed-secret',
                'profile' => ['token' => 'nested-secret', 'full_name' => 'Someone'],
            ],
        );

        $entry = AuditLog::query()->firstOrFail();
        $stored = json_encode($entry->metadata);

        $this->assertStringNotContainsString('super-secret-9', $stored);
        $this->assertStringNotContainsString('hashed-secret', $stored);
        $this->assertStringNotContainsString('nested-secret', $stored);
        $this->assertStringContainsString('someone@optitime.local', $stored);
    }

    public function test_a_refused_attempt_is_recorded_as_a_warning(): void
    {
        $student = User::query()->whereHas('role', fn ($q) => $q->where('code', 'student'))->firstOrFail();
        Sanctum::actingAs($student);
        AuditLog::query()->delete();

        $this->getJson('/api/admin/rooms')->assertStatus(403);

        $entry = AuditLog::query()->where('action', 'access.denied')->firstOrFail();

        $this->assertSame('warning', $entry->event_type);
        $this->assertSame('access', $entry->module);
        $this->assertSame((string) $student->id, (string) $entry->actor_user_id);
        $this->assertSame('rooms.view', $entry->metadata['permission'] ?? null);
        $this->assertSame('/api/admin/rooms', $entry->metadata['path'] ?? null);
    }

    public function test_signing_in_out_and_failing_are_all_recorded(): void
    {
        AuditLog::query()->delete();

        $this->postJson('/api/auth/login', [
            'email' => 'admin@optitime.local',
            'password' => 'not-the-password',
        ])->assertStatus(401)->assertJsonPath('code', 'AUTH_INVALID_CREDENTIALS');

        $failed = AuditLog::query()->where('action', 'auth.login_failed')->firstOrFail();
        $this->assertSame('warning', $failed->event_type);
        $this->assertSame('wrong_password', $failed->metadata['reason'] ?? null);
        // The attempt is recorded without keeping what was typed as a password.
        $this->assertStringNotContainsString('not-the-password', (string) json_encode($failed->metadata));

        $token = $this->postJson('/api/auth/login', [
            'email' => 'admin@optitime.local',
            // The founding administrator is seeded from the environment, not
            // with the demo world's shared password.
            'password' => env('ADMIN_PASSWORD'),
        ])->assertOk()->json('token');

        $this->assertSame('success', AuditLog::query()->where('action', 'auth.login')->firstOrFail()->event_type);

        $this->postJson('/api/auth/logout', [], ['Authorization' => 'Bearer '.$token])->assertOk();
        $this->assertSame(1, AuditLog::query()->where('action', 'auth.logout')->count());
    }

    public function test_a_long_user_agent_does_not_break_the_work_being_recorded(): void
    {
        Sanctum::actingAs($this->admin);
        AuditLog::query()->delete();

        // The column holds 255 characters; a longer one used to reach the
        // database as it was, and would have failed the save it belonged to.
        $this->withHeaders(['User-Agent' => str_repeat('Mozilla/5.0 ', 60)])
            ->postJson('/api/admin/rooms', $this->newRoom(['name_en' => 'Long Agent Hall']))
            ->assertCreated();

        $entry = AuditLog::query()->where('action', 'rooms.create')->firstOrFail();

        $this->assertNotNull($entry->user_agent);
        $this->assertLessThanOrEqual(255, strlen((string) $entry->user_agent));
        $this->assertSame(1, Room::query()->where('name_en', 'Long Agent Hall')->count());
    }

    public function test_the_page_can_be_narrowed_to_one_person_and_one_day(): void
    {
        Sanctum::actingAs($this->admin);
        AuditLog::query()->delete();

        $other = User::query()->whereHas('role', fn ($q) => $q->where('code', 'coordinator'))->firstOrFail();

        AuditLog::query()->create([
            'actor_user_id' => $this->admin->id,
            'event_type' => 'success', 'module' => 'rooms', 'action' => 'rooms.create',
            'description' => 'Today by the admin',
        ]);
        AuditLog::query()->create([
            'actor_user_id' => $other->id,
            'event_type' => 'info', 'module' => 'rooms', 'action' => 'rooms.update',
            'description' => 'Today by somebody else',
        ]);
        // An entry cannot be backdated through the model — created_at is not
        // fillable, which is the point of a trail — so the older row is aged
        // deliberately here.
        $older = AuditLog::query()->create([
            'actor_user_id' => $this->admin->id,
            'event_type' => 'warning', 'module' => 'rooms', 'action' => 'rooms.delete',
            'description' => 'Last week by the admin',
        ]);
        AuditLog::query()->whereKey($older->id)->update(['created_at' => now()->subWeek()]);

        $mine = $this->getJson('/api/admin/audit-logs?actor_id='.$this->admin->id)->assertOk();
        $this->assertSame(2, $mine->json('meta.total'));

        $today = $this->getJson('/api/admin/audit-logs?from='.now()->toDateString())->assertOk();
        $this->assertSame(2, $today->json('meta.total'));
        $this->assertSame(2, $today->json('summary.today'));
        $this->assertSame(2, $today->json('summary.actors'));

        $mineToday = $this->getJson('/api/admin/audit-logs?actor_id='.$this->admin->id.'&from='.now()->toDateString())->assertOk();
        $this->assertSame(1, $mineToday->json('meta.total'));
        $this->assertSame('Today by the admin', $mineToday->json('data.0.subject'));

        // A range that ends before it starts is refused rather than guessed at.
        $this->getJson('/api/admin/audit-logs?from='.now()->toDateString().'&to='.now()->subWeek()->toDateString())
            ->assertStatus(422)->assertJsonValidationErrors('to');
    }

    public function test_a_row_carries_the_actor_and_the_verb_the_page_builds_its_sentence_from(): void
    {
        Sanctum::actingAs($this->admin);
        AuditLog::query()->delete();

        $this->postJson('/api/admin/rooms', $this->newRoom(['name_en' => 'Sentence Hall']))->assertCreated();

        $row = $this->getJson('/api/admin/audit-logs')->assertOk()->json('data.0');

        $this->assertSame('create', $row['verb']);
        $this->assertSame('rooms', $row['target_table']);
        $this->assertSame('قاعة التدقيق', $row['subject']);
        $this->assertSame($this->admin->full_name, $row['actor']['name']);
        $this->assertSame('admin', $row['actor']['role_code']);
        $this->assertContains('rooms', $this->getJson('/api/admin/audit-logs')->json('modules'));
    }

    public function test_the_catalogue_files_every_kind_of_action_somewhere_sensible(): void
    {
        $cases = [
            'courses.create' => ['courses', 'success', 'create'],
            'coordinator.rooms.update' => ['rooms', 'info', 'update'],
            'semesters.delete' => ['semesters', 'warning', 'delete'],
            'schedules.publish' => ['schedules', 'success', 'publish'],
            'schedule_settings.update_current' => ['settings', 'info', 'update'],
            'auth.login_failed' => ['auth', 'warning', 'login_failed'],
            'access.denied' => ['access', 'warning', 'denied'],
            'schedule.failed' => ['schedules', 'error', 'failed'],
            'system_backups.create_full' => ['backups', 'success', 'create'],
            'something.unheard_of' => ['system', 'info', 'unheard_of'],
        ];

        foreach ($cases as $action => [$module, $event, $verb]) {
            $this->assertSame($module, AuditCatalogue::moduleFor($action), $action.' module');
            $this->assertSame($event, AuditCatalogue::eventTypeFor($action), $action.' event type');
            $this->assertSame($verb, AuditCatalogue::verbFor($action), $action.' verb');
        }

        // The class names the old trail stored become the table a reader knows.
        $this->assertSame('rooms', AuditCatalogue::entityFor(Room::class));
        $this->assertSame('user_settings', AuditCatalogue::entityFor('UserSetting'));
        $this->assertSame('course_offerings', AuditCatalogue::entityFor('App\\Models\\CourseOffering'));
        $this->assertNull(AuditCatalogue::entityFor(null));
    }
}
