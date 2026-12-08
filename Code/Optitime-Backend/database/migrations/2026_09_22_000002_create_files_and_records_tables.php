<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Phase 2 (system), part 2: stored files, the status-change log and document
 * number sequences (plan schema §2: `files`, `status_transitions`,
 * `number_sequences`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('files', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('disk', 20)->default('local');
            $table->string('path', 500);
            $table->string('original_name', 255);
            $table->string('extension', 10);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size_bytes');
            $table->char('checksum_sha256', 64);
            // What the file belongs to (a request, an application, …); null while unattached.
            $table->string('fileable_type', 100)->nullable();
            $table->uuid('fileable_id')->nullable();
            $table->string('collection', 50)->default('attachment');
            $table->string('visibility', 20)->default('private');
            // No virus scanner here yet: uploads are marked "skipped", generated files "clean".
            $table->string('scan_status', 20)->default('pending');
            $table->foreignUuid('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['fileable_type', 'fileable_id'], 'files_fileable_idx');
            $table->index(['collection', 'created_at'], 'files_collection_idx');
        });

        Schema::create('status_transitions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('subject_type', 100);
            $table->uuid('subject_id');
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->string('action', 40);
            // Null = the system did it.
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('comment')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['subject_type', 'subject_id', 'created_at'], 'status_transitions_subject_idx');
        });

        Schema::create('number_sequences', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('key', 40);
            // A year such as 2026, or "all" for a number that never restarts.
            $table->string('period', 10);
            $table->string('prefix', 10);
            $table->unsignedBigInteger('last_value')->default(0);
            $table->unsignedSmallInteger('padding')->default(6);
            $table->timestamps();

            $table->unique(['key', 'period'], 'number_sequences_key_period_uniq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('number_sequences');
        Schema::dropIfExists('status_transitions');
        Schema::dropIfExists('files');
    }
};
