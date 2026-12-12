<?php

namespace Tests\Feature\System;

use App\Models\AuditLog;
use App\Models\Backup;
use App\Models\Faculty;
use App\Models\Restore;
use App\Services\System\BackupService;
use App\Services\System\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class BackupTest extends TestCase
{
    use RefreshDatabase;
    use SystemTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->setUpSystemWorld();
    }

    public function test_a_backup_is_kept_encrypted_and_downloads_as_a_zip_after_confirming(): void
    {
        $token = $this->adminToken();
        $created = $this->bearer($token)->postJson('/api/admin/backups', ['type' => 'database'])->assertCreated();
        $backup = Backup::query()->findOrFail($created->json('id'));

        $this->assertSame(Backup::COMPLETED, $backup->status);
        $this->assertTrue($backup->is_encrypted);
        $stored = Storage::disk('local')->get($backup->path);
        $this->assertStringStartsNotWith('PK', $stored, 'The archive on the server is encrypted.');
        $this->assertSame(hash('sha256', $stored), $backup->checksum_sha256);
        $this->assertGreaterThan(0, $created->json('meta.rows_count'));

        $this->bearer($token)->get('/api/admin/backups/'.$backup->id.'/download')->assertStatus(403);

        $download = $this->bearer($this->adminToken(true))->get('/api/admin/backups/'.$backup->id.'/download')->assertOk();
        $zip = $this->openZip($download->getContent());
        $manifest = json_decode($zip->getFromName('manifest.json'), true);
        $this->assertSame('optitime-backup', $manifest['format']);
        $this->assertSame(1, $manifest['tables']['faculties']);
        $this->assertStringContainsString('root@example.edu', (string) $zip->getFromName('data/users.jsonl'));
        $zip->close();

        $this->assertTrue(AuditLog::query()->where('action', 'backups.download')->exists());
    }

    public function test_a_restore_needs_maintenance_mode_and_confirmation(): void
    {
        $backup = app(BackupService::class)->create('database', $this->admin);

        $this->bearer($this->adminToken())->postJson('/api/admin/backups/'.$backup->id.'/restore')
            ->assertStatus(403)->assertJsonPath('code', 'AUTH_STEP_UP_REQUIRED');

        $this->bearer($this->adminToken(true))->postJson('/api/admin/backups/'.$backup->id.'/restore')
            ->assertStatus(409)->assertJsonPath('code', 'SYS_MAINTENANCE_REQUIRED');
    }

    public function test_a_restore_brings_the_data_back_and_keeps_the_trail_and_the_switch(): void
    {
        $backup = app(BackupService::class)->create('full', $this->admin);

        // Changes made after the backup.
        $this->faculty->update(['name_en' => 'Renamed']);
        Faculty::query()->create(['code' => 'NEW', 'name_ar' => 'كلية جديدة', 'name_en' => 'New faculty']);
        $token = $this->adminToken(true);
        $this->bearer($token)->postJson('/api/admin/maintenance', ['mode' => 'on'])->assertOk();
        $trailBefore = AuditLog::query()->count();

        $result = $this->bearer($token)->postJson('/api/admin/backups/'.$backup->id.'/restore', ['notes' => 'Undo the rename'])
            ->assertOk()
            ->assertJsonPath('status', Restore::COMPLETED);

        $this->assertSame('Engineering', $this->faculty->fresh()->name_en);
        $this->assertFalse(Faculty::query()->where('code', 'NEW')->exists());
        // The safety copy of the state just before, the trail, and maintenance all survive.
        $safety = Backup::query()->findOrFail($result->json('safety_backup_id'));
        $this->assertSame('pre_restore', $safety->trigger);
        $this->assertGreaterThanOrEqual($trailBefore, AuditLog::query()->count());
        $this->assertTrue(app(\App\Services\System\MaintenanceMode::class)->isActive());
        // The administrator's own device keeps working.
        $this->bearer($token)->getJson('/api/auth/me')->assertOk();
        $this->assertTrue(AuditLog::query()->where('action', 'backups.restore')->exists());
    }

    public function test_an_altered_archive_is_refused(): void
    {
        $backup = app(BackupService::class)->create('database', $this->admin);
        Storage::disk('local')->put($backup->path, 'tampered');
        $token = $this->adminToken(true);
        $this->bearer($token)->postJson('/api/admin/maintenance', ['mode' => 'on'])->assertOk();

        $this->bearer($token)->postJson('/api/admin/backups/'.$backup->id.'/restore')
            ->assertStatus(422)->assertJsonPath('code', 'SYS_BACKUP_DAMAGED');
        $this->bearer($token)->get('/api/admin/backups/'.$backup->id.'/download')
            ->assertStatus(422);
    }

    public function test_only_the_newest_backups_are_kept(): void
    {
        app(SettingsService::class)->update('backups', ['backups.keep_last' => 2], $this->admin);
        $service = app(BackupService::class);
        $first = $service->create('database', $this->admin);
        $this->travel(1)->minutes();
        $service->create('database', $this->admin);
        $this->travel(1)->minutes();
        $service->create('database', $this->admin);

        $this->assertSame(2, Backup::query()->count());
        $this->assertNull(Backup::query()->find($first->id));
        Storage::disk('local')->assertMissing($first->path);
    }

    public function test_the_scheduled_backup_follows_the_setting(): void
    {
        $this->artisan('backups:scheduled')->assertSuccessful();
        $this->assertSame(0, Backup::query()->count());

        app(SettingsService::class)->update('backups', ['backups.schedule' => 'daily', 'backups.encrypt' => false], $this->admin);
        $this->artisan('backups:scheduled')->assertSuccessful();
        $this->artisan('backups:scheduled')->assertSuccessful();
        $this->assertSame(1, Backup::query()->where('trigger', 'scheduled')->count());
        $this->assertFalse(Backup::query()->firstOrFail()->is_encrypted);
        $this->assertStringStartsWith('PK', Storage::disk('local')->get(Backup::query()->firstOrFail()->path));

        $this->travel(25)->hours();
        $this->artisan('backups:scheduled')->assertSuccessful();
        $this->assertSame(2, Backup::query()->where('trigger', 'scheduled')->count());
    }

    public function test_a_role_without_the_permission_cannot_reach_backups(): void
    {
        $token = $this->tokenFor('coordinator');
        $this->bearer($token)->getJson('/api/admin/backups')->assertStatus(403);
        $this->bearer($token)->postJson('/api/admin/backups')->assertStatus(403);
    }

    private function openZip(string $bytes): ZipArchive
    {
        $path = tempnam(sys_get_temp_dir(), 'zip');
        file_put_contents($path, $bytes);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path) === true);

        return $zip;
    }
}
