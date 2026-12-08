<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A make-up request says when, for how long and where.
 *
 * A request carried a date and a note and nothing else, so a make-up reached
 * the coordinator as "some time on the 14th" and every one of them turned into
 * a conversation. With lectures of any length there is not even a standard
 * slot to assume. The teacher now proposes a start and an end — the lecture's
 * own length unless they choose otherwise — and, if they want one, a room.
 * An apology says why in one of a few words, so they can be counted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lecture_requests', function (Blueprint $table): void {
            $table->time('requested_start')->nullable()->after('requested_date');
            $table->time('requested_end')->nullable()->after('requested_start');
            // Checked against the rooms table by the controller: SQLite cannot
            // add a foreign key to an existing table, and the tests run on it.
            $table->uuid('requested_room_id')->nullable()->after('requested_end');
            $table->string('reason_code', 40)->nullable()->after('note');
        });
    }

    public function down(): void
    {
        Schema::table('lecture_requests', function (Blueprint $table): void {
            $table->dropColumn(['requested_start', 'requested_end', 'requested_room_id', 'reason_code']);
        });
    }
};
