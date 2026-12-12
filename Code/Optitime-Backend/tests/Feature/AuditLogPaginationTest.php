<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuditLogPaginationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->admin = User::query()->whereHas('role', fn ($q) => $q->where('code', 'admin'))->firstOrFail();
        Sanctum::actingAs($this->admin);
        AuditLog::query()->delete();
    }

    private function makeLogs(int $count, array $attributes = []): void
    {
        $rows = [];
        for ($i = 0; $i < $count; $i++) {
            $rows[] = array_merge([
                'id' => (string) Str::uuid(),
                'actor_user_id' => $this->admin->id,
                'event_type' => 'info',
                'module' => 'rooms',
                'action' => 'rooms.update',
                'description' => 'Room '.$i,
                'created_at' => now()->subMinutes($count - $i),
            ], $attributes);
        }
        AuditLog::query()->insert($rows);
    }

    public function test_a_page_carries_its_rows_the_totals_and_the_modules(): void
    {
        $this->makeLogs(30);
        $this->makeLogs(5, ['event_type' => 'error', 'module' => 'users', 'action' => 'users.delete']);

        $response = $this->getJson('/api/admin/audit-logs?per_page=10')->assertOk();

        $this->assertCount(10, $response->json('data'));
        $this->assertSame(35, $response->json('meta.total'));
        $this->assertSame(4, $response->json('meta.last_page'));
        // The totals cover the whole trail, not the ten rows in hand.
        $this->assertSame(35, $response->json('summary.total'));
        $this->assertSame(5, $response->json('summary.error'));
        $this->assertEqualsCanonicalizing(['rooms', 'users'], $response->json('modules'));
    }

    public function test_pages_do_not_repeat_or_skip_rows(): void
    {
        $this->makeLogs(25);

        $first = collect($this->getJson('/api/admin/audit-logs?per_page=10&page=1')->json('data'))->pluck('id');
        $second = collect($this->getJson('/api/admin/audit-logs?per_page=10&page=2')->json('data'))->pluck('id');
        $third = collect($this->getJson('/api/admin/audit-logs?per_page=10&page=3')->json('data'))->pluck('id');

        $this->assertCount(5, $third);
        $all = $first->merge($second)->merge($third);
        $this->assertCount(25, $all->unique());
    }

    public function test_newest_entries_come_first(): void
    {
        $this->makeLogs(3);
        AuditLog::query()->create([
            'actor_user_id' => $this->admin->id,
            'event_type' => 'success',
            'module' => 'roles',
            'action' => 'roles.create',
            'description' => 'Newest entry',
        ]);

        // The row now carries a subject naming what changed; the class name it
        // used to hold said nothing a reader could use.
        $this->assertSame('Newest entry', $this->getJson('/api/admin/audit-logs')->json('data.0.subject'));
    }

    public function test_filters_and_search_run_over_the_whole_trail(): void
    {
        $this->makeLogs(40);
        $this->makeLogs(3, ['event_type' => 'warning', 'module' => 'schedules', 'action' => 'schedules.publish', 'description' => 'Published the timetable']);

        $byType = $this->getJson('/api/admin/audit-logs?event_type=warning&per_page=10')->assertOk();
        $this->assertSame(3, $byType->json('meta.total'));
        $this->assertSame(3, $byType->json('summary.total'));

        $byModule = $this->getJson('/api/admin/audit-logs?module=schedules')->assertOk();
        $this->assertSame(3, $byModule->json('meta.total'));

        // Something only the last three rows say, far beyond the first page.
        $bySearch = $this->getJson('/api/admin/audit-logs?q=Published')->assertOk();
        $this->assertSame(3, $bySearch->json('meta.total'));

        // And the actor's name is searchable too.
        $byActor = $this->getJson('/api/admin/audit-logs?q='.urlencode($this->admin->full_name))->assertOk();
        $this->assertSame(43, $byActor->json('meta.total'));
    }

    public function test_the_page_size_is_bounded(): void
    {
        $this->makeLogs(3);

        $this->getJson('/api/admin/audit-logs?per_page=500')->assertStatus(422)->assertJsonValidationErrors('per_page');
        $this->getJson('/api/admin/audit-logs?event_type=nonsense')->assertStatus(422);
        $this->assertSame(25, $this->getJson('/api/admin/audit-logs')->json('meta.per_page'));
    }

    public function test_the_trail_stays_behind_its_permission(): void
    {
        Sanctum::actingAs(User::query()->whereHas('role', fn ($q) => $q->where('code', 'student'))->firstOrFail());

        $this->getJson('/api/admin/audit-logs')->assertStatus(403);
    }
}
