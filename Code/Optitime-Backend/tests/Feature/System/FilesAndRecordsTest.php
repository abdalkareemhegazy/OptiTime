<?php

namespace Tests\Feature\System;

use App\Models\Concerns\HasStatusTransitions;
use App\Models\StatusTransition;
use App\Models\StoredFile;
use App\Services\System\FileStorageService;
use App\Services\System\NumberSequenceService;
use App\Services\System\SettingsService;
use App\Support\StateMachine\StateMachine;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FilesAndRecordsTest extends TestCase
{
    use RefreshDatabase;
    use SystemTestHelpers;

    /** The smallest valid PNG: one transparent pixel. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->setUpSystemWorld();
    }

    public function test_an_upload_is_kept_and_served_only_through_a_signed_link(): void
    {
        $token = $this->tokenFor('student');
        $upload = UploadedFile::fake()->createWithContent('صورة الهوية.png', base64_decode(self::PNG));

        $file = $this->bearer($token)->post('/api/files', ['file' => $upload])->assertCreated();
        $this->assertSame('صورة الهوية.png', $file->json('original_name'));
        $this->assertSame('image/png', $file->json('mime_type'));

        $stored = StoredFile::query()->findOrFail($file->json('id'));
        Storage::disk('local')->assertExists($stored->path);
        $this->assertSame(hash('sha256', base64_decode(self::PNG)), $stored->checksum_sha256);

        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $this->get($file->json('url'))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get('/api/files/'.$stored->id.'/download')->assertStatus(403);
    }

    public function test_uploads_are_checked_by_extension_content_and_size(): void
    {
        $token = $this->tokenFor('student');

        $this->bearer($token)->post('/api/files', ['file' => UploadedFile::fake()->createWithContent('tool.exe', 'MZ...')], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('code', 'GEN_FILE_REJECTED')->assertJsonPath('details.reason', 'extension');

        // A program renamed to look like a picture.
        $this->bearer($token)->post('/api/files', ['file' => UploadedFile::fake()->createWithContent('photo.png', "MZ\x90\x00 not an image at all")], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('details.reason', 'content');

        app(SettingsService::class)->update('files', ['files.max_upload_mb' => 1], $this->admin);
        $this->bearer($token)->post('/api/files', ['file' => UploadedFile::fake()->create('big.pdf', 2048, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('details.reason', 'size');
    }

    public function test_a_file_is_visible_to_its_uploader_only_and_its_bytes_go_after_thirty_days(): void
    {
        $owner = $this->tokenFor('student');
        $id = $this->bearer($owner)->post('/api/files', ['file' => UploadedFile::fake()->createWithContent('a.png', base64_decode(self::PNG))])->json('id');

        $this->bearer($this->tokenFor('student'))->getJson('/api/files/'.$id)->assertStatus(404);
        $this->bearer($owner)->getJson('/api/files/'.$id)->assertOk();

        $this->bearer($owner)->deleteJson('/api/files/'.$id)->assertOk();
        $path = StoredFile::withTrashed()->findOrFail($id)->path;
        Storage::disk('local')->assertExists($path);

        $this->travel(31)->days();
        $this->assertSame(1, app(FileStorageService::class)->purgeDeleted(30));
        Storage::disk('local')->assertMissing($path);
    }

    public function test_document_numbers_count_up_per_kind_and_year(): void
    {
        $numbers = app(NumberSequenceService::class);
        $this->assertSame('INV-2026-000001', $numbers->next('invoice', '2026'));
        $this->assertSame('INV-2026-000002', $numbers->next('invoice', '2026'));
        $this->assertSame('RCP-2026-000001', $numbers->next('receipt', '2026'));
        $this->assertSame('INV-2027-000001', $numbers->next('invoice', '2027'));
        $this->assertSame('EMP-000001', $numbers->next('employee', 'all'));
    }

    public function test_status_changes_are_checked_and_remembered(): void
    {
        Schema::create('test_documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('status', 20);
            $table->timestamps();
        });
        $document = TestDocument::query()->create(['status' => 'draft']);

        $document->transitionTo('submitted', 'submit', $this->admin, 'Ready');
        $this->assertSame('submitted', $document->fresh()->status);

        try {
            $document->transitionTo('draft', 'reopen');
            $this->fail('A move the machine does not allow went through.');
        } catch (\App\Exceptions\BusinessRuleException $e) {
            $this->assertSame('GEN_INVALID_TRANSITION', $e->errorCode);
        }

        $log = StatusTransition::query()->where('subject_id', $document->id)->get();
        $this->assertCount(1, $log);
        $this->assertSame(['draft', 'submitted', 'submit', 'Ready'], [$log[0]->from_status, $log[0]->to_status, $log[0]->action, $log[0]->comment]);
        // The log is append-only.
        $this->assertFalse($log[0]->delete());
    }
}

class TestDocumentMachine extends StateMachine
{
    protected array $transitions = [
        'draft' => ['submitted'],
        'submitted' => ['approved', 'returned'],
        'returned' => ['submitted'],
        'approved' => [],
    ];
}

class TestDocument extends Model
{
    use HasStatusTransitions;
    use HasUuids;

    protected $table = 'test_documents';

    protected $fillable = ['status'];

    public function stateMachine(): StateMachine
    {
        return new TestDocumentMachine;
    }
}
