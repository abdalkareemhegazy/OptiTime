<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
 * What happens to a unit of equipment over its life, as an asset register
 * keeps it:
 * - which device it is and what it cost: its maker and model, who supplied
 *   it on which invoice, its price, how many years it is meant to last, and,
 *   once it leaves service, when and why;
 * - equipment_loans: who it was handed to, when they said they received it,
 *   until when it is theirs (no date: kept until it is asked for), when it
 *   came back, and in what state;
 * - equipment_events: where it moved, and each change of its state, with who
 *   did it and why;
 * - equipment_counts and their lines: a stock-take, room by room, and what
 *   was found of everything that should be there.
 *
 * A unit is "in use" only while it is lent, so one marked so by hand becomes
 * a loan to somebody not recorded, for whoever keeps the equipment to name or
 * take back. A unit nobody could find in a stock-take is "missing", and keeps
 * the last room it was known to be in.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'manufacturer', 'model', 'supplier', 'invoice_number', 'price', 'currency', 'life_years',
        'counted_on', 'retired_on', 'retired_reason',
    ];

    public function up(): void
    {
        Schema::table('equipment', function (Blueprint $table) {
            $table->string('manufacturer', 100)->nullable()->after('serial_number');
            $table->string('model', 100)->nullable()->after('manufacturer');
            $table->string('supplier', 150)->nullable()->after('model');
            $table->string('invoice_number', 60)->nullable()->after('supplier');
            // Of one unit, in the money it was paid in (ISO 4217).
            $table->decimal('price', 14, 2)->nullable()->after('invoice_number');
            $table->char('currency', 3)->nullable()->after('price');
            $table->unsignedTinyInteger('life_years')->nullable()->after('warranty_until');
            // The last stock-take it was found in.
            $table->date('counted_on')->nullable()->after('life_years');
            $table->date('retired_on')->nullable()->after('counted_on');
            $table->string('retired_reason', 20)->nullable()->after('retired_on');
        });

        Schema::create('equipment_loans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('equipment_id')->constrained('equipment')->cascadeOnDelete();
            $table->foreignUuid('borrower_id')->nullable()->constrained('users')->nullOnDelete();
            // As it was said then: all there is of somebody with no account.
            $table->string('borrower_name', 150);
            $table->string('borrower_contact', 100)->nullable();
            $table->string('purpose', 300)->nullable();
            $table->timestamp('taken_at')->useCurrent();
            // When its borrower said, from their own account, that they received it.
            $table->timestamp('confirmed_at')->nullable();
            // None: theirs until it is asked for.
            $table->date('due_on')->nullable();
            $table->timestamp('returned_at')->nullable();
            // available (in good order), out_of_service (broken) or missing (lost while it was theirs).
            $table->string('returned_as', 20)->nullable();
            $table->string('return_note', 300)->nullable();
            $table->foreignUuid('given_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('reminded_on')->nullable();
            $table->timestamps();
            $table->index(['equipment_id', 'returned_at']);
            $table->index(['returned_at', 'due_on']);
        });

        Schema::create('equipment_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('equipment_id')->constrained('equipment')->cascadeOnDelete();
            $table->string('kind', 12);
            $table->foreignUuid('from_room_id')->nullable()->constrained('rooms')->nullOnDelete();
            $table->foreignUuid('to_room_id')->nullable()->constrained('rooms')->nullOnDelete();
            // The rooms' codes then, read when the room itself is gone; none: the store.
            $table->string('from_place', 40)->nullable();
            $table->string('to_place', 40)->nullable();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            // Of a loan extended: the day it was due back, and the new one; none: no day.
            $table->date('due_from')->nullable();
            $table->date('due_to')->nullable();
            $table->string('reason', 20)->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignUuid('made_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['equipment_id', 'created_at']);
        });

        Schema::create('equipment_counts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('reference', 20)->unique();
            // all, faculty (what belongs to it) or building (what is kept in it).
            $table->string('scope', 10)->default('all');
            $table->foreignUuid('faculty_id')->nullable()->constrained('faculties')->nullOnDelete();
            $table->foreignUuid('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->string('status', 10)->default('open');
            $table->string('note', 500)->nullable();
            $table->foreignUuid('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('opened_at')->useCurrent();
            $table->foreignUuid('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            // What it came to, kept once it is closed.
            $table->unsignedInteger('expected')->default(0);
            $table->unsignedInteger('found')->default(0);
            $table->unsignedInteger('elsewhere')->default(0);
            $table->unsignedInteger('away')->default(0);
            $table->unsignedInteger('missing')->default(0);
            $table->timestamps();
        });

        Schema::create('equipment_count_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('equipment_count_id')->constrained('equipment_counts')->cascadeOnDelete();
            $table->foreignUuid('equipment_id')->nullable()->constrained('equipment')->nullOnDelete();
            $table->string('asset_tag', 30);
            // None: the store.
            $table->foreignUuid('expected_room_id')->nullable()->constrained('rooms')->nullOnDelete();
            // Found by a stock-take that does not look for it: of another building or faculty.
            $table->boolean('unexpected')->default(false);
            // found, away (lent or in repair when it closed) or missing; none yet: not looked for.
            $table->string('result', 10)->nullable();
            $table->foreignUuid('found_room_id')->nullable()->constrained('rooms')->nullOnDelete();
            $table->foreignUuid('counted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('counted_at')->nullable();
            $table->unique(['equipment_count_id', 'equipment_id'], 'equipment_count_lines_unit_unique');
        });

        $this->lendWhatWasMarkedInUse();
    }

    public function down(): void
    {
        foreach (['equipment_count_lines', 'equipment_counts', 'equipment_events', 'equipment_loans'] as $table) {
            Schema::dropIfExists($table);
        }
        DB::table('equipment')->where('status', 'missing')->update(['status' => 'out_of_service']);
        Schema::table('equipment', fn (Blueprint $table) => $table->dropColumn(self::COLUMNS));
    }

    /** Marked "in use" by hand, or so before a report took it: with somebody, and nobody wrote down who. */
    private function lendWhatWasMarkedInUse(): void
    {
        $lent = DB::table('equipment')->where('status', 'in_use')->pluck('updated_at', 'id')
            ->union(DB::table('equipment')->join('maintenance_logs', 'maintenance_logs.equipment_id', '=', 'equipment.id')
                ->where('equipment.status', 'maintenance')->where('maintenance_logs.previous_status', 'in_use')
                ->pluck('equipment.updated_at', 'equipment.id'));
        $now = now();
        $rows = $lent->map(fn ($since, string $id) => [
            'id' => (string) Str::uuid7(),
            'equipment_id' => $id,
            'borrower_name' => 'غير مسجّل',
            'taken_at' => $since ?? $now,
            'created_at' => $now,
            'updated_at' => $now,
        ])->values();
        foreach ($rows->chunk(500) as $chunk) {
            DB::table('equipment_loans')->insert($chunk->all());
        }
    }
};
