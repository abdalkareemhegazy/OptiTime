<?php

namespace Tests\Feature\System;

use App\Models\LoginAttempt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MaintenanceTest extends TestCase
{
    use RefreshDatabase;
    use SystemTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSystemWorld();
    }

    public function test_switching_maintenance_on_asks_the_administrator_to_confirm(): void
    {
        $this->bearer($this->adminToken())->postJson('/api/admin/maintenance', ['mode' => 'on'])
            ->assertStatus(403)
            ->assertJsonPath('code', 'AUTH_STEP_UP_REQUIRED');
    }

    public function test_while_closed_only_the_maintainers_get_through(): void
    {
        $student = $this->tokenFor('student');
        $admin = $this->adminToken(true);

        $this->bearer($admin)->postJson('/api/admin/maintenance', [
            'mode' => 'on',
            'ends_at' => now()->addHour()->toIso8601String(),
            'message_ar' => 'تحديث النظام',
            'message_en' => 'System update',
        ])->assertOk()->assertJsonPath('active', true);

        $blocked = $this->bearer($student)->getJson('/api/auth/me')->assertStatus(503);
        $blocked->assertJsonPath('code', 'GEN_MAINTENANCE')->assertJsonPath('details.message_en', 'System update');
        $this->assertGreaterThan(3500, (int) $blocked->headers->get('Retry-After'));

        // The people doing the maintenance keep working.
        $this->bearer($admin)->getJson('/api/auth/me')->assertOk();
        $this->bearer($admin)->getJson('/api/admin/users')->assertOk();

        // The public probes and the status stay open.
        $this->getJson('/api/health')->assertOk();
        $this->getJson('/api/system/status')->assertOk()->assertJsonPath('maintenance.active', true);
    }

    public function test_signing_in_during_maintenance_is_refused_after_the_password_is_checked(): void
    {
        $this->bearer($this->adminToken(true))->postJson('/api/admin/maintenance', ['mode' => 'on'])->assertOk();
        $student = $this->makeUser('student', ['email' => 'student@example.edu']);

        $this->signIn($student->email, 'not-the-password-1')->assertStatus(401);
        $this->signIn($student->email)->assertStatus(503)->assertJsonPath('code', 'GEN_MAINTENANCE');
        $this->assertTrue(LoginAttempt::query()->where('failure_reason', 'maintenance')->exists());

        // The administrator can still sign in to finish the work.
        $this->signIn($this->admin->email)->assertOk();
    }

    public function test_an_announced_window_opens_and_closes_by_itself(): void
    {
        $admin = $this->adminToken(true);
        $student = $this->tokenFor('student');
        $starts = now()->addHours(2);

        $this->bearer($admin)->postJson('/api/admin/maintenance', [
            'mode' => 'window',
            'starts_at' => $starts->toIso8601String(),
            'ends_at' => $starts->copy()->addHour()->toIso8601String(),
        ])->assertOk()->assertJsonPath('active', false)->assertJsonPath('scheduled', true);

        $this->bearer($student)->getJson('/api/auth/me')->assertOk();

        $this->travelTo($starts->copy()->addMinutes(5));
        $this->bearer($student)->getJson('/api/auth/me')->assertStatus(503);

        $this->travelTo($starts->copy()->addMinutes(65));
        $this->bearer($student)->getJson('/api/auth/me')->assertOk();
    }

    public function test_switching_it_off_opens_the_system_again(): void
    {
        $admin = $this->adminToken(true);
        $student = $this->tokenFor('student');
        $this->bearer($admin)->postJson('/api/admin/maintenance', ['mode' => 'on'])->assertOk();
        $this->bearer($student)->getJson('/api/auth/me')->assertStatus(503);

        $this->bearer($admin)->postJson('/api/admin/maintenance', ['mode' => 'off'])->assertOk()->assertJsonPath('active', false);
        $this->bearer($student)->getJson('/api/auth/me')->assertOk();
    }

    public function test_a_window_must_end_after_it_starts_and_in_the_future(): void
    {
        $admin = $this->adminToken(true);
        $this->bearer($admin)->postJson('/api/admin/maintenance', [
            'mode' => 'window',
            'starts_at' => now()->addHours(3)->toIso8601String(),
            'ends_at' => now()->addHours(2)->toIso8601String(),
        ])->assertStatus(422)->assertJsonValidationErrors('ends_at');

        $this->bearer($admin)->postJson('/api/admin/maintenance', [
            'mode' => 'on',
            'ends_at' => now()->subHour()->toIso8601String(),
        ])->assertStatus(422)->assertJsonValidationErrors('ends_at');

        $this->bearer($admin)->postJson('/api/admin/maintenance', ['mode' => 'window'])
            ->assertStatus(422)->assertJsonValidationErrors('starts_at');
    }
}
