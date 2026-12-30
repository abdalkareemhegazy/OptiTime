<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Phase 6 (scheduling), step 9, part 3, continued: a teacher's absence from
 * one lecture (an apology on the coordinator's Requests page) covered by a
 * substitute instead of calling the lecture off.
 *
 * - `substitutions.lecture_request_id`: the apology a substitute stands in
 *   for, beside `leave_request_id` for a leave. A plain indexed column, read
 *   by, so no key.
 *
 * The apology itself gains no column: one covered by a substitute is stored
 * with the status `covered` (pending, approved, covered, rejected), so every
 * reader that calls a lecture off for an approved apology leaves it held.
 *
 * Checked first, so it can be run again. Rolled back, the column goes.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('substitutions') || Schema::hasColumn('substitutions', 'lecture_request_id')) {
            return;
        }
        Schema::table('substitutions', function (Blueprint $table) {
            $table->uuid('lecture_request_id')->nullable()->after('leave_request_id')->index();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('substitutions') || ! Schema::hasColumn('substitutions', 'lecture_request_id')) {
            return;
        }
        Schema::table('substitutions', function (Blueprint $table) {
            $table->dropIndex(['lecture_request_id']);
            $table->dropColumn('lecture_request_id');
        });
    }
};
