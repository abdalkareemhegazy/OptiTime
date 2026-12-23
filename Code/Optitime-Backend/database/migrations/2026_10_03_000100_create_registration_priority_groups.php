<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Registration priority groups (plan schema: `registration_priority_groups`,
 * "opening registration in slices to spread the peak").
 *
 * Registration does not open for everyone at once. The students expected to
 * graduate go first, then the fifth year, the fourth, and so on down: each
 * group has the moment it may begin, inside the term's registration window.
 * A student belongs to the first group, in order, whose conditions they meet
 * (App\Services\Calendar\RegistrationPriority); `criteria` holds those
 * conditions as JSON, the plan's jsonb.
 *
 * `opens_at` is a moment every group has, so it is a DATETIME: a TIMESTAMP
 * that is NOT NULL needs a default MariaDB accepts (error 1067). It is kept
 * in UTC, as the windows are. `announced_at` records when the group's
 * students were told their turn had come.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registration_priority_groups', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('semester_id')->constrained('semesters')->cascadeOnDelete();
            // 1 opens first.
            $table->unsignedSmallInteger('priority');
            $table->string('name_ar', 100);
            $table->string('name_en', 100);
            // {"expected_graduation": true, "max_remaining_hours": 18}, {"levels": [5]},
            // {"min_completed_hours": 96}, or several at once; {} is everyone left.
            $table->json('criteria');
            $table->dateTime('opens_at');
            $table->timestamp('announced_at')->nullable();
            $table->timestamps();
            $table->index(['semester_id', 'priority']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('registration_priority_groups');
    }
};
