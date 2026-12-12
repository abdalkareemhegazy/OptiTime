<?php

namespace Tests\Feature\System;

use App\Models\Export;
use App\Models\Room;
use App\Support\Spreadsheet\SpreadsheetReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExportTest extends TestCase
{
    use RefreshDatabase;
    use SystemTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->setUpSystemWorld();
    }

    public function test_a_list_is_exported_in_the_readers_language_and_fetched_through_a_signed_link(): void
    {
        $this->makeUser('coordinator', ['full_name' => 'منسق الجداول', 'email' => 'coord@example.edu']);
        $token = $this->adminToken();

        $export = $this->bearer($token)->withHeader('Accept-Language', 'ar')
            ->postJson('/api/exports', ['type' => 'users', 'format' => 'xlsx'])
            ->assertCreated()
            ->assertJsonPath('status', Export::READY);
        $this->assertSame(2, $export->json('rows_count'));
        $this->assertStringStartsWith('EXP-', $export->json('number'));

        $link = $this->bearer($token)->getJson('/api/exports/'.$export->json('id').'/download')->assertOk()->json('url');
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $file = $this->get($link)->assertOk();

        $path = tempnam(sys_get_temp_dir(), 'e').'.xlsx';
        file_put_contents($path, $file->streamedContent());
        $rows = SpreadsheetReader::read($path, 'xlsx');
        $this->assertSame('الاسم', $rows[0][0]);
        $this->assertContains('منسق الجداول', array_column(array_slice($rows, 1), 0));
    }

    public function test_csv_cells_that_look_like_formulas_are_neutralised(): void
    {
        Room::query()->create(['name_ar' => '=HYPERLINK("x")', 'name_en' => 'Room', 'type' => 'class', 'capacity' => 30]);
        $token = $this->adminToken();

        $id = $this->bearer($token)->postJson('/api/exports', ['type' => 'rooms', 'format' => 'csv'])->assertCreated()->json('id');
        $link = $this->bearer($token)->getJson("/api/exports/$id/download")->json('url');
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $csv = $this->get($link)->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
    }

    public function test_only_lists_the_account_can_see_are_exported(): void
    {
        $coordinator = $this->tokenFor('coordinator');

        $types = collect($this->bearer($coordinator)->getJson('/api/exports/types')->assertOk()->json())->pluck('type')->all();
        $this->assertContains('rooms', $types);
        $this->assertNotContains('users', $types);
        $this->bearer($coordinator)->postJson('/api/exports', ['type' => 'users'])->assertStatus(403);
    }

    public function test_an_export_expires_after_the_keeping_period(): void
    {
        $token = $this->adminToken();
        $id = $this->bearer($token)->postJson('/api/exports', ['type' => 'rooms'])->assertCreated()->json('id');
        $path = Export::query()->findOrFail($id)->file->path;

        $this->travel(25)->hours();
        $token = $this->adminToken();
        $this->bearer($token)->getJson('/api/exports')->assertOk()->assertJsonPath('0.status', Export::EXPIRED);
        $this->bearer($token)->getJson("/api/exports/$id/download")->assertStatus(410)->assertJsonPath('code', 'EXP_EXPIRED');
        $this->assertTrue(Storage::disk('local')->exists($path), 'The bytes stay until the daily prune, like any deleted file.');
    }

    public function test_nobody_sees_another_accounts_exports(): void
    {
        $id = $this->bearer($this->adminToken())->postJson('/api/exports', ['type' => 'rooms'])->assertCreated()->json('id');
        $this->bearer($this->tokenFor('coordinator'))->getJson("/api/exports/$id/download")->assertStatus(404);
    }
}
