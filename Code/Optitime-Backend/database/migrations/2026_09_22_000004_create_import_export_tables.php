<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Phase 2 (system), part 4: the import and export centres
 * (plan schema §2: `imports`, `exports`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('imports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('number', 30)->unique();
            $table->string('type', 40);
            $table->foreignUuid('file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->string('status', 30)->default('uploaded');
            $table->json('headers')->nullable();
            $table->json('column_mapping')->nullable();
            $table->json('options')->nullable();
            $table->unsignedInteger('total_rows')->nullable();
            $table->unsignedInteger('valid_rows')->nullable();
            $table->unsignedInteger('imported_rows')->nullable();
            $table->unsignedInteger('updated_rows')->nullable();
            $table->unsignedInteger('skipped_rows')->nullable();
            $table->unsignedInteger('failed_rows')->nullable();
            // Row number, column and problem code for each bad cell (at most 1000).
            $table->json('errors')->nullable();
            $table->string('context_type', 100)->nullable();
            $table->uuid('context_id')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['created_by', 'created_at'], 'imports_creator_idx');
        });

        Schema::create('exports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('number', 30)->unique();
            $table->string('type', 60);
            $table->string('format', 10);
            $table->json('params')->nullable();
            $table->string('status', 20)->default('queued');
            $table->foreignUuid('file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->unsignedInteger('rows_count')->nullable();
            $table->text('error')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['created_by', 'created_at'], 'exports_creator_idx');
            $table->index(['status', 'expires_at'], 'exports_expiry_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exports');
        Schema::dropIfExists('imports');
    }
};
