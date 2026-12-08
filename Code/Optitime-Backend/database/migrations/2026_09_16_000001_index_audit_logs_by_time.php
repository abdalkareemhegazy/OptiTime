<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The audit trail is read by time, and was not indexed by it.
 *
 * Every page of the trail orders by created_at, the summary counts what has
 * happened today, and the badge asks how much has arrived since the
 * administrator last looked. The table is append-only and grows without end,
 * so each of those was a full scan that got slower every day.
 *
 * Adding an index only: nothing is dropped here, so there is no index another
 * constraint could be leaning on.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->index('created_at', 'audit_logs_created_at_idx');
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex('audit_logs_created_at_idx');
        });
    }
};
