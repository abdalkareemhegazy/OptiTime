<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * How much of the trail an administrator has not seen.
 *
 * The trail recorded everything and told nobody. This is what lets a badge
 * carry a number, and what decides whether anything is worth a toast.
 */
class AuditNewCountTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->admin = User::query()->whereHas('role', fn ($q) => $q->where('code', 'admin'))->firstOrFail();
        AuditLog::query()->delete();
    }

    private function entry(string $eventType, string $action, ?string $at = null): AuditLog
    {
        $row = AuditLog::query()->create([
            'actor_user_id' => $this->admin->id,
            'event_type' => $eventType,
            'module' => 'rooms',
            'action' => $action,
        ]);
        if ($at !== null) {
            // created_at is not fillable — a trail entry cannot be backdated
            // through the model, which is the point of it.
            AuditLog::query()->whereKey($row->id)->update(['created_at' => $at]);
        }

        return $row;
    }

    public function test_without_a_mark_it_answers_zero_rather_than_the_whole_trail(): void
    {
        Sanctum::actingAs($this->admin);
        $this->entry('success', 'rooms.create');
        $this->entry('warning', 'rooms.delete');

        $response = $this->getJson('/api/admin/audit-logs/new-count')->assertOk();

        // A first look settles the mark; it does not shout about everything
        // that ever happened.
        $this->assertSame(0, $response->json('count'));
        $this->assertNotEmpty($response->json('latest_at'), 'but it says where to start counting from');
    }

    public function test_it_counts_only_what_arrived_after_the_mark(): void
    {
        Sanctum::actingAs($this->admin);
        $this->entry('success', 'rooms.create', now()->subHours(3)->toDateTimeString());
        $mark = now()->subHour()->toDateTimeString();
        $this->entry('success', 'rooms.update');
        $this->entry('warning', 'rooms.delete');
        $this->entry('error', 'schedule.failed');

        $response = $this->getJson('/api/admin/audit-logs/new-count?since='.urlencode($mark))->assertOk();

        $this->assertSame(3, $response->json('count'));
        // Only these two are worth interrupting somebody for.
        $this->assertSame(1, $response->json('warning'));
        $this->assertSame(1, $response->json('error'));
    }

    public function test_nothing_new_is_nothing_to_say(): void
    {
        Sanctum::actingAs($this->admin);
        $this->entry('success', 'rooms.create', now()->subDay()->toDateTimeString());

        $response = $this->getJson('/api/admin/audit-logs/new-count?since='.urlencode(now()->toDateTimeString()))
            ->assertOk();

        $this->assertSame(0, $response->json('count'));
        $this->assertSame(0, $response->json('warning'));
        $this->assertSame(0, $response->json('error'));
    }

    public function test_a_mark_that_is_not_a_date_is_refused(): void
    {
        Sanctum::actingAs($this->admin);

        $this->getJson('/api/admin/audit-logs/new-count?since=whenever')
            ->assertStatus(422)
            ->assertJsonValidationErrors('since');
    }

    public function test_it_stays_behind_the_same_permission_as_the_trail(): void
    {
        Sanctum::actingAs(User::query()->whereHas('role', fn ($q) => $q->where('code', 'student'))->firstOrFail());

        $this->getJson('/api/admin/audit-logs/new-count')->assertStatus(403);
    }
}
