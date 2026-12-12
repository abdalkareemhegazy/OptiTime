<?php

namespace Tests\Feature\System;

use App\Services\System\MaintenanceMode;
use App\Services\System\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;
    use SystemTestHelpers;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->setUpSystemWorld();
    }

    public function test_a_caller_reading_json_still_gets_json(): void
    {
        $this->getJson('/api/nowhere')->assertStatus(404)->assertJsonPath('code', 'GEN_NOT_FOUND');
    }

    public function test_a_link_opened_in_a_browser_answers_with_a_page(): void
    {
        $token = $this->tokenFor('student');
        $url = $this->bearer($token)
            ->post('/api/files', ['file' => UploadedFile::fake()->createWithContent('a.png', base64_decode(self::PNG))])
            ->assertCreated()
            ->json('url');

        $this->flushHeaders();
        $this->app['auth']->forgetGuards();

        // The same link with its signature removed: a person, not a caller.
        $broken = strtok($url, '?');
        $response = $this->get($broken, ['Accept' => 'text/html,application/xhtml+xml', 'Accept-Language' => 'ar'])
            ->assertStatus(403);

        $response->assertSee('OptiTime', false);
        $response->assertSee('لا صلاحية لفتح هذا', false);
        $response->assertSee('GEN_FORBIDDEN', false);
        $this->assertStringContainsString('dir="rtl"', $response->getContent());
        $this->assertStringNotContainsString('{"message"', $response->getContent());
    }

    public function test_the_page_follows_the_language_the_browser_asks_for(): void
    {
        $this->get('/no-such-page', ['Accept' => 'text/html', 'Accept-Language' => 'en-GB,en'])
            ->assertStatus(404)
            ->assertSee('We could not find this address', false);
    }

    public function test_the_page_names_the_institution_once_it_is_set(): void
    {
        app(SettingsService::class)->update('app', ['app.institution_name_ar' => 'جامعة الاختبار'], $this->admin);

        $this->get('/no-such-page', ['Accept' => 'text/html', 'Accept-Language' => 'ar'])
            ->assertStatus(404)
            ->assertSee('جامعة الاختبار', false);
    }

    public function test_maintenance_can_be_switched_from_the_command_line(): void
    {
        $this->artisan('system:maintenance status')->expectsOutput('Open.')->assertSuccessful();
        // Signed in before the doors close; signing in afterwards is refused too.
        $student = $this->tokenFor('student');

        $this->artisan('system:maintenance on --minutes=30 --ar=صيانة --en=Maintenance')->assertSuccessful();
        $this->assertTrue(app(MaintenanceMode::class)->isActive());
        $this->assertSame('صيانة', app(SettingsService::class)->get('maintenance.message_ar'));
        $this->bearer($student)->getJson('/api/auth/me')->assertStatus(503);

        $this->artisan('system:maintenance off')->assertSuccessful();
        $this->assertFalse(app(MaintenanceMode::class)->isActive());
        $this->artisan('system:maintenance sideways')->assertFailed();
    }
}
