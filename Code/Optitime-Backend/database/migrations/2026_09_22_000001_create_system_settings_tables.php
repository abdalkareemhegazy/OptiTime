<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Phase 2 (system), part 1: system settings, health history and the database
 * queue table (plan schema §2: `system_settings`, `health_check_results`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('system_settings', function (Blueprint $table) {
            $table->string('key', 100)->primary();
            $table->string('group', 40);
            // A missing row means "the default"; a stored null means "empty on purpose".
            $table->json('value')->nullable();
            $table->string('type', 20);
            $table->boolean('is_public')->default(false);
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('group', 'system_settings_group_idx');
        });

        Schema::create('health_check_results', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('check_name', 60);
            $table->string('status', 20);
            $table->string('message', 120)->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['check_name', 'created_at'], 'health_results_check_idx');
            $table->index('created_at', 'health_results_time_idx');
        });

        // For QUEUE_CONNECTION=database; unused while the queue runs inline.
        if (! Schema::hasTable('jobs')) {
            Schema::create('jobs', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('queue')->index();
                $table->longText('payload');
                $table->unsignedTinyInteger('attempts');
                $table->unsignedInteger('reserved_at')->nullable();
                $table->unsignedInteger('available_at');
                $table->unsignedInteger('created_at');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('health_check_results');
        Schema::dropIfExists('system_settings');
        // `jobs` is left: another part of the application may have made it.
    }
};
