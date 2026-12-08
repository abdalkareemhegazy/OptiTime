<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The shape of each teaching day.
 *
 * The plan calls this the period grid, and in a system of fixed blocks it
 * would be exactly that: period one, period two, each the same length. Here a
 * lecture is as long as it needs to be, so a row of fixed periods would undo
 * that. What a university actually needs to say is *when* each day is open —
 * that Thursday ends at noon, that the evening session runs 17:00 to 21:00,
 * that Tuesday afternoon belongs to the labs — and lectures then sit anywhere
 * inside those stretches at whatever length they are.
 *
 * So a row here is one open stretch of one day. A day with no rows is open
 * from the first hour to the last, which is what every installation had
 * before this table existed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('time_slots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // sun … sat, spelled as the study-days table spells them.
            $table->string('day_value', 10);
            $table->time('starts_at');
            $table->time('ends_at');
            // standard | lab | evening — what the stretch is for. A label the
            // screens show; it narrows nothing on its own.
            $table->string('kind', 20)->default('standard');
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->index(['day_value', 'is_active'], 'time_slots_day_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('time_slots');
    }
};
