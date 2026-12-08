<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Phase 2 (system), part 3: backups kept on the server and restores
 * (plan schema §2: `backups`, `restores`).
 *
 * v1 recorded each one-click download in `system_backups` without keeping the
 * file. Those records move into `backups` as "legacy" entries (their archive
 * was downloaded, not kept, so they cannot be restored); the personal
 * settings exports it also logged there stay in the audit trail, where each
 * already has its own entry. `system_backups` is then dropped.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backups', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type', 20);
            // manual | scheduled | pre_restore | legacy
            $table->string('trigger', 20)->default('manual');
            $table->string('disk', 30)->default('local');
            $table->string('path', 500)->nullable();
            $table->string('file_name', 255);
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->char('checksum_sha256', 64)->nullable();
            $table->boolean('is_encrypted')->default(true);
            $table->string('status', 20);
            // Null = the scheduler took it.
            $table->foreignUuid('initiated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('meta')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index(['status', 'finished_at'], 'backups_status_idx');
        });

        Schema::create('restores', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('backup_id')->nullable()->constrained('backups')->nullOnDelete();
            // The copy of the system taken just before the restore.
            $table->foreignUuid('safety_backup_id')->nullable()->constrained('backups')->nullOnDelete();
            $table->string('status', 20);
            $table->foreignUuid('initiated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_2fa_at');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->text('notes')->nullable();
            $table->text('error')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
        });

        if (Schema::hasTable('system_backups')) {
            foreach (DB::table('system_backups')->where('backup_scope', 'full_system')->orderBy('created_at')->cursor() as $old) {
                $meta = json_decode((string) $old->metadata, true) ?: [];
                DB::table('backups')->insert([
                    'id' => $old->id,
                    'type' => 'database',
                    'trigger' => 'legacy',
                    'disk' => 'local',
                    'path' => null,
                    'file_name' => $old->file_name,
                    'size_bytes' => $meta['payload_size_bytes'] ?? null,
                    'checksum_sha256' => null,
                    'is_encrypted' => false,
                    'status' => 'completed',
                    'initiated_by' => DB::table('users')->where('id', $old->initiated_by_user_id)->exists() ? $old->initiated_by_user_id : null,
                    'meta' => json_encode([
                        'tables_count' => $meta['tables_count'] ?? null,
                        'rows_count' => $meta['rows_count'] ?? null,
                        'downloaded_only' => true,
                    ]),
                    'started_at' => $old->created_at,
                    'finished_at' => $old->created_at,
                    'created_at' => $old->created_at,
                    'updated_at' => $old->created_at,
                ]);
            }
            Schema::drop('system_backups');
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('system_backups')) {
            Schema::create('system_backups', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('initiated_by_user_id')->constrained('users')->cascadeOnDelete();
                $table->string('file_name', 255);
                $table->text('storage_path')->nullable();
                $table->string('backup_scope', 50)->default('user_settings');
                $table->string('status', 30)->default('completed');
                $table->json('metadata')->nullable();
                $table->timestamp('created_at')->useCurrent();
            });
        }
        Schema::dropIfExists('restores');
        Schema::dropIfExists('backups');
    }
};
