<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * There is no standard lecture length any more.
 *
 * `slot_minutes` held one: the length every lecture was cut to, whatever its
 * course actually needed. A three-hour course came out as three separate
 * hours, a ninety-minute lab was rounded to the nearest slot, and the week was
 * a grid of identical boxes. A lecture is now as long as its section says it
 * is, and the day is measured by `step_minutes` — the times a lecture may
 * start at — so the column has nothing left to say.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('schedule_settings', 'slot_minutes')) {
            return;
        }

        Schema::table('schedule_settings', function (Blueprint $table): void {
            $table->dropColumn('slot_minutes');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('schedule_settings', 'slot_minutes')) {
            return;
        }

        Schema::table('schedule_settings', function (Blueprint $table): void {
            $table->integer('slot_minutes')->default(60)->after('day_end');
        });
    }
};
