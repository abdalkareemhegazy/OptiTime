<?php

namespace Tests\Feature\System;

use App\Models\AuditLog;
use App\Models\SystemSetting;
use App\Services\System\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;
    use SystemTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSystemWorld();
    }

    public function test_the_settings_screen_lists_every_group_with_defaults(): void
    {
        $response = $this->bearer($this->adminToken())->getJson('/api/admin/settings')->assertOk();

        $groups = collect($response->json('groups'))->keyBy('group');
        $this->assertSame(['app', 'security', 'scheduling', 'files', 'backups', 'exports'], $groups->keys()->all());
        $attempts = collect($groups['security']['settings'])->firstWhere('key', 'security.max_login_attempts');
        $this->assertSame(5, $attempts['value']);
        $this->assertTrue($attempts['is_default']);
        $this->assertSame(3, $attempts['min']);
        $this->assertTrue($groups['security']['step_up']);
        $this->assertFalse($groups['app']['step_up']);
    }

    public function test_saving_a_group_keeps_the_values_and_who_changed_them(): void
    {
        $token = $this->adminToken();
        $response = $this->bearer($token)->putJson('/api/admin/settings/app', ['values' => [
            'app.institution_name_ar' => 'جامعة الاختبار',
            'app.default_locale' => 'en',
        ]])->assertOk();

        $this->assertEqualsCanonicalizing(['app.institution_name_ar', 'app.default_locale'], $response->json('changed'));
        $name = collect($response->json('settings'))->firstWhere('key', 'app.institution_name_ar');
        $this->assertSame('جامعة الاختبار', $name['value']);
        $this->assertFalse($name['is_default']);
        $this->assertSame($this->admin->id, $name['updated_by']['id']);
        $this->assertSame('en', app(SettingsService::class)->get('app.default_locale'));

        $entry = AuditLog::query()->where('action', 'settings.update')->firstOrFail();
        $this->assertSame('app', $entry->target_id);
    }

    public function test_security_settings_ask_the_editor_to_confirm_who_they_are(): void
    {
        $this->bearer($this->adminToken())
            ->putJson('/api/admin/settings/security', ['values' => ['security.lockout_minutes' => 30]])
            ->assertStatus(403)
            ->assertJsonPath('code', 'AUTH_STEP_UP_REQUIRED');

        $this->bearer($this->adminToken(true))
            ->putJson('/api/admin/settings/security', ['values' => ['security.lockout_minutes' => 30]])
            ->assertOk();
        $this->assertSame(30, SettingsService::value('security.lockout_minutes'));
    }

    public function test_values_outside_the_limits_or_the_group_are_refused(): void
    {
        $token = $this->adminToken(true);
        $this->bearer($token)
            ->putJson('/api/admin/settings/security', ['values' => ['security.max_login_attempts' => 1]])
            ->assertStatus(422)
            ->assertJsonValidationErrors('values.security.max_login_attempts');

        $this->bearer($token)
            ->putJson('/api/admin/settings/app', ['values' => ['security.max_login_attempts' => 5]])
            ->assertStatus(422);

        $this->bearer($token)
            ->putJson('/api/admin/settings/files', ['values' => ['files.allowed_extensions' => ['pdf', 'exe']]])
            ->assertStatus(422);

        // Maintenance has its own screen.
        $this->bearer($token)->getJson('/api/admin/settings/maintenance')->assertStatus(404);
        $this->assertSame(0, SystemSetting::query()->count());
    }

    public function test_the_lockout_follows_the_setting(): void
    {
        $this->bearer($this->adminToken(true))
            ->putJson('/api/admin/settings/security', ['values' => ['security.max_login_attempts' => 3]])
            ->assertOk();
        $user = $this->makeUser('student');

        $this->signIn($user->email, 'wrong-password-1')->assertStatus(401);
        $this->signIn($user->email, 'wrong-password-1')->assertStatus(401)->assertJsonPath('details.attempts_left', 1);
        $this->signIn($user->email, 'wrong-password-1')->assertStatus(423)->assertJsonPath('code', 'AUTH_ACCOUNT_LOCKED');
    }

    public function test_the_password_rule_follows_the_setting(): void
    {
        $token = $this->adminToken(true);
        $this->bearer($token)
            ->putJson('/api/admin/settings/security', ['values' => ['security.password_min_length' => 12]])
            ->assertOk();

        $this->bearer($token)->postJson('/api/admin/users', [
            'full_name' => 'موظف جديد',
            'email' => 'new.staff@example.edu',
            'password' => 'short-pass1',
            'role_id' => $this->role('coordinator')->id,
        ])->assertStatus(422)->assertJsonValidationErrors('password');

        $status = $this->getJson('/api/system/status')->assertOk();
        $this->assertSame(12, $status->json('settings')['security.password_min_length']);
    }

    public function test_reset_puts_the_defaults_back(): void
    {
        $token = $this->adminToken();
        $this->bearer($token)->putJson('/api/admin/settings/exports', ['values' => ['exports.keep_hours' => 72]])->assertOk();
        $this->bearer($token)->postJson('/api/admin/settings/exports/reset')->assertOk()->assertJsonPath('changed', ['exports.keep_hours']);

        $this->assertSame(24, SettingsService::value('exports.keep_hours'));
        $this->assertSame(0, SystemSetting::query()->count());
    }

    public function test_roles_without_the_permission_cannot_read_or_change_settings(): void
    {
        $token = $this->tokenFor('coordinator');
        $this->bearer($token)->getJson('/api/admin/settings')->assertStatus(403);
        $this->bearer($token)->putJson('/api/admin/settings/app', ['values' => ['app.default_locale' => 'en']])->assertStatus(403);
    }

    public function test_the_public_status_shows_only_public_settings(): void
    {
        $settings = $this->getJson('/api/system/status')->assertOk()->json('settings');

        $this->assertArrayHasKey('app.institution_name_ar', $settings);
        $this->assertArrayHasKey('security.password_min_length', $settings);
        $this->assertArrayNotHasKey('security.max_login_attempts', $settings);
        $this->assertArrayNotHasKey('backups.schedule', $settings);
    }
}
