<?php

namespace Tests\Feature\System;

use App\Models\ApiKey;
use App\Models\Integration;
use App\Services\Integrations\ApiKeyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Talking to systems outside this one: the keys they call in with, and the
 * servers this one calls out to.
 */
class IntegrationsTest extends TestCase
{
    use RefreshDatabase;
    use SystemTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSystemWorld();
    }

    public function test_a_key_is_shown_once_and_stored_only_as_a_hash(): void
    {
        $token = $this->adminToken();

        $made = $this->bearer($token)->postJson('/api/admin/api-keys', [
            'name' => 'Door readers',
            'scopes' => ['attendance.push', 'lookups.read'],
        ])->assertCreated();

        $secret = $made->json('secret');
        $this->assertStringStartsWith('ot_', $secret);

        $row = ApiKey::query()->firstOrFail();
        $this->assertSame(hash('sha256', $secret), $row->key_hash);
        // The text of the key is nowhere but in that one answer.
        $this->assertStringNotContainsString($secret, json_encode(ApiKeyService::toArray($row)));

        $listed = $this->bearer($token)->getJson('/api/admin/api-keys')->assertOk();
        $this->assertSame('Door readers', $listed->json('keys.0.name'));
        $this->assertArrayNotHasKey('secret', $listed->json('keys.0'));
        // Enough of it to tell one key from another, and no more.
        $this->assertSame(substr($secret, 0, 11), $listed->json('keys.0.key_prefix'));
    }

    public function test_a_key_opens_only_what_its_scopes_allow(): void
    {
        $withScope = ApiKeyService::issue('Reader A', ['lookups.read']);
        $withoutScope = ApiKeyService::issue('Reader B', ['attendance.push']);

        $this->withHeader('X-Api-Key', $withScope['secret'])
            ->getJson('/api/integration/ping')
            ->assertOk()
            ->assertJsonPath('key', 'Reader A');

        $this->withHeader('X-Api-Key', $withoutScope['secret'])
            ->getJson('/api/integration/ping')
            ->assertStatus(401);

        // And the call is remembered, which is the first thing asked when a
        // device goes quiet.
        $this->assertNotNull($withScope['model']->fresh()->last_used_at);
        $this->assertNull($withoutScope['model']->fresh()->last_used_at);
    }

    public function test_a_revoked_or_expired_key_is_refused(): void
    {
        $revoked = ApiKeyService::issue('Old reader', ['lookups.read']);
        $revoked['model']->forceFill(['revoked_at' => now()])->save();

        $expired = ApiKeyService::issue('Lapsed reader', ['lookups.read']);
        $expired['model']->forceFill(['expires_at' => now()->subDay()])->save();

        foreach ([$revoked, $expired] as $key) {
            $this->withHeader('X-Api-Key', $key['secret'])
                ->getJson('/api/integration/ping')
                ->assertStatus(401);
        }

        $this->getJson('/api/integration/ping')->assertStatus(401);
        $this->withHeader('X-Api-Key', 'ot_not-a-real-key')
            ->getJson('/api/integration/ping')
            ->assertStatus(401);
    }

    public function test_a_key_can_be_held_to_a_list_of_addresses(): void
    {
        $issued = ApiKeyService::issue('Fixed reader', ['lookups.read'], ['203.0.113.7']);

        $this->withHeader('X-Api-Key', $issued['secret'])
            ->getJson('/api/integration/ping')
            ->assertStatus(401);

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
            ->withHeader('X-Api-Key', $issued['secret'])
            ->getJson('/api/integration/ping')
            ->assertOk();
    }

    public function test_revoking_keeps_the_key_in_the_list(): void
    {
        $token = $this->adminToken();
        $made = $this->bearer($token)->postJson('/api/admin/api-keys', [
            'name' => 'Temporary',
            'scopes' => ['lookups.read'],
        ])->assertCreated();

        $id = $made->json('key.id');
        $this->bearer($token)->deleteJson('/api/admin/api-keys/'.$id)->assertOk();

        $listed = $this->bearer($token)->getJson('/api/admin/api-keys')->assertOk();
        $this->assertCount(1, $listed->json('keys'));
        $this->assertFalse($listed->json('keys.0.is_usable'));
        $this->assertNotNull($listed->json('keys.0.revoked_at'));
    }

    public function test_only_the_permission_holder_may_manage_keys(): void
    {
        $coordinator = $this->tokenFor('coordinator', ['email' => 'coord@example.edu']);

        $this->bearer($coordinator)->getJson('/api/admin/api-keys')->assertStatus(403);
        $this->bearer($coordinator)->postJson('/api/admin/api-keys', [
            'name' => 'Nope',
            'scopes' => ['lookups.read'],
        ])->assertStatus(403);
    }

    public function test_an_integration_never_gives_its_secrets_back(): void
    {
        $token = $this->adminToken();

        $this->bearer($token)->putJson('/api/admin/integrations/sms', [
            'driver' => 'http',
            'is_enabled' => true,
            'config' => ['endpoint' => 'https://sms.example.edu/send', 'token' => 'super-secret'],
        ])->assertOk();

        $shown = $this->bearer($token)->getJson('/api/admin/integrations/sms')->assertOk();
        // The screen learns that the token is set, not what it is.
        $this->assertSame(['is_set' => true], $shown->json('config.token'));
        $this->assertStringNotContainsString('super-secret', $shown->getContent());

        // And what is stored is not readable without the application key.
        $stored = Integration::query()->findOrFail('sms');
        $this->assertStringNotContainsString('super-secret', (string) $stored->config_encrypted);
        $this->assertSame('super-secret', $stored->config()['token']);
    }

    public function test_saving_without_touching_a_secret_keeps_it(): void
    {
        $token = $this->adminToken();
        $this->bearer($token)->putJson('/api/admin/integrations/sms', [
            'driver' => 'http',
            'is_enabled' => true,
            'config' => ['endpoint' => 'https://sms.example.edu/send', 'token' => 'first-token'],
        ])->assertOk();

        // The screen sends back what it was shown, which for a secret is nothing.
        $this->bearer($token)->putJson('/api/admin/integrations/sms', [
            'driver' => 'http',
            'is_enabled' => true,
            'config' => ['endpoint' => 'https://sms.example.edu/v2', 'token' => null],
        ])->assertOk();

        $stored = Integration::query()->findOrFail('sms')->config();
        $this->assertSame('https://sms.example.edu/v2', $stored['endpoint']);
        $this->assertSame('first-token', $stored['token'], 'the password survived a save');
    }

    public function test_an_integration_may_not_be_switched_on_half_filled(): void
    {
        $token = $this->adminToken();

        $this->bearer($token)->putJson('/api/admin/integrations/sms', [
            'driver' => 'http',
            'is_enabled' => true,
            'config' => ['endpoint' => 'https://sms.example.edu/send'],
        ])->assertStatus(422);

        // Switched off it may be a work in progress.
        $this->bearer($token)->putJson('/api/admin/integrations/sms', [
            'driver' => 'http',
            'is_enabled' => false,
            'config' => ['endpoint' => 'https://sms.example.edu/send'],
        ])->assertOk();
    }

    public function test_an_unknown_integration_or_driver_is_refused(): void
    {
        $token = $this->adminToken();

        $this->bearer($token)->getJson('/api/admin/integrations/telepathy')->assertStatus(404);
        $this->bearer($token)->putJson('/api/admin/integrations/mail', [
            'driver' => 'carrier-pigeon',
            'is_enabled' => false,
        ])->assertStatus(422);
    }

    public function test_a_test_run_is_remembered_with_its_answer(): void
    {
        $token = $this->adminToken();

        // The log driver sends nothing, so the test is honest and offline.
        $this->bearer($token)->putJson('/api/admin/integrations/mail', [
            'driver' => 'log',
            'is_enabled' => true,
            'config' => [
                'host' => 'localhost',
                'port' => 25,
                'from_address' => 'timetable@example.edu',
            ],
        ])->assertOk();

        $tried = $this->bearer($token)->postJson('/api/admin/integrations/mail/test')->assertOk();
        $this->assertSame('ok', $tried->json('result'));
        $this->assertNotNull($tried->json('integration.last_tested_at'));
        $this->assertSame('ok', Integration::query()->findOrFail('mail')->last_test_result);
    }

    public function test_testing_one_that_was_never_set_up_says_so(): void
    {
        $this->bearer($this->adminToken())
            ->postJson('/api/admin/integrations/biometric/test')
            ->assertStatus(422)
            ->assertJsonPath('result', 'failed');
    }
}
