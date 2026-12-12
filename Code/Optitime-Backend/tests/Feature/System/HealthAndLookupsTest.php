<?php

namespace Tests\Feature\System;

use App\Models\HealthCheckResult;
use App\Services\System\HealthChecker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class HealthAndLookupsTest extends TestCase
{
    use RefreshDatabase;
    use SystemTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSystemWorld();
    }

    public function test_the_public_probes_answer_without_signing_in_and_say_nothing_more(): void
    {
        $this->getJson('/api/health')->assertOk()->assertExactJson(['status' => 'ok']);
        $this->getJson('/api/ready')->assertOk()->assertExactJson(['status' => 'ok']);
    }

    public function test_an_interface_on_another_origin_can_read_the_answer_headers(): void
    {
        // Without these the screens could not name a download, tell which
        // language an error came in, or say when to try again.
        $exposed = (string) $this->getJson('/api/system/status', ['Origin' => 'http://localhost:5173'])
            ->assertOk()
            ->headers->get('Access-Control-Expose-Headers');

        foreach (['Content-Disposition', 'Content-Language', 'Retry-After', 'ETag'] as $header) {
            $this->assertStringContainsStringIgnoringCase($header, $exposed);
        }
    }

    public function test_the_health_screen_runs_every_check(): void
    {
        $response = $this->bearer($this->adminToken())->getJson('/api/admin/health')->assertOk();

        $checks = collect($response->json('checks'))->keyBy('name');
        $this->assertSame(HealthChecker::CHECKS, $checks->keys()->all());
        $this->assertSame('ok', $checks['database']['status']);
        $this->assertSame('ok', $checks['cache']['status']);
        // No scheduler has run in a test, and no backup was ever taken.
        $this->assertSame('never', $checks['scheduler']['code']);
        $this->assertSame('never', $checks['backups']['code']);
        $this->assertSame('warning', $response->json('status'));

        Cache::put(HealthChecker::SCHEDULER_HEARTBEAT, now()->timestamp);
        $again = $this->bearer($this->adminToken())->getJson('/api/admin/health')->assertOk();
        $this->assertSame('ok', collect($again->json('checks'))->firstWhere('name', 'scheduler')['status']);
    }

    public function test_results_are_kept_for_thirty_days(): void
    {
        HealthCheckResult::query()->create(['check_name' => 'database', 'status' => 'failed', 'message' => 'error', 'created_at' => now()->subDays(31)]);

        $this->artisan('system:health-check');

        $this->assertSame(count(HealthChecker::CHECKS), HealthCheckResult::query()->count());
        $history = $this->bearer($this->adminToken())->postJson('/api/admin/health/run')->assertOk()->json('history');
        $this->assertSame(0, $history['database']['failed']);
        $this->assertSame(2, $history['backups']['warning']);
        $this->assertSame('never', $history['backups']['last_problem']);
    }

    public function test_failed_background_jobs_are_listed_and_can_be_forgotten(): void
    {
        $uuid = (string) Str::uuid();
        DB::table('failed_jobs')->insert([
            'uuid' => $uuid,
            'connection' => 'database',
            'queue' => 'default',
            'payload' => json_encode(['displayName' => 'App\\Jobs\\SendDigest', 'attempts' => 3]),
            'exception' => "RuntimeException: The mail server refused the message\n#0 stack",
            'failed_at' => now(),
        ]);
        $token = $this->adminToken();

        $failed = $this->bearer($token)->getJson('/api/admin/queues')->assertOk()->json('failed.0');
        $this->assertSame('SendDigest', $failed['job']);
        $this->assertSame('RuntimeException', $failed['exception']);
        $this->assertStringNotContainsString('#0', $failed['detail']);

        $this->bearer($token)->postJson('/api/admin/queues/retry', ['ids' => ['nope']])->assertStatus(404);
        $this->bearer($token)->postJson('/api/admin/queues/forget', ['ids' => [$uuid]])->assertOk()->assertJsonPath('forgotten', 1);
        $this->assertSame(0, DB::table('failed_jobs')->count());
    }

    public function test_only_the_system_permission_reaches_health_and_queues(): void
    {
        $token = $this->tokenFor('coordinator');
        $this->bearer($token)->getJson('/api/admin/health')->assertStatus(403);
        $this->bearer($token)->getJson('/api/admin/queues')->assertStatus(403);
    }

    public function test_lookups_answer_with_an_etag_and_not_modified(): void
    {
        $token = $this->tokenFor('student');
        $first = $this->bearer($token)->getJson('/api/lookups')->assertOk();
        $etag = $first->headers->get('ETag');
        $this->assertNotEmpty($etag);
        $this->assertSame('CE', $first->json('departments.0.code'));

        $this->bearer($token)->withHeader('If-None-Match', $etag)->get('/api/lookups')->assertStatus(304);

        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/lookups')->assertStatus(401);
    }
}
