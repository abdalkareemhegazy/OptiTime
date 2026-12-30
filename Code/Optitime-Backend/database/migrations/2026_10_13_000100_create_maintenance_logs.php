<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
 * Phase 5 (resources), step 3: maintenance.
 *
 * A report of a fault on a room or on one unit of equipment, from its
 * reporting to its resolution. A report that blocks use takes its room or
 * unit out of use from when it starts until the last such report on it is
 * closed; the room's own status carries that, so the timetable, the
 * coordinator's board and the notifications already react to it.
 *
 * Rooms and units already under maintenance get a report each, so that
 * every room or unit out of use for maintenance has one to close.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenance_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // MNT-2026-0001: what people quote on the phone.
            $table->string('reference', 20)->unique();
            // One of the two, never both.
            $table->foreignUuid('room_id')->nullable()->constrained('rooms')->nullOnDelete();
            $table->foreignUuid('equipment_id')->nullable()->constrained('equipment')->nullOnDelete();
            // room | equipment, kept with the label below.
            $table->string('target_type', 10);
            // "ENG-101 · Room 101" or "PRJ-0007 · Projector", kept so that the
            // history stays readable after the room or unit is deleted.
            $table->string('target_label', 200);
            $table->string('category', 20)->default('other');
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('priority', 10)->default('normal');
            $table->string('status', 20)->default('open');
            $table->boolean('blocks_usage')->default(false);
            // The status the room or unit had before this report took it out
            // of use; set only on the report holding it, restored when the
            // last blocking report on it closes.
            $table->string('previous_status', 30)->nullable();
            // When the report takes effect (none: at once), and when the room
            // or unit is expected back.
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('expected_until')->nullable();
            // Who does the work: often a technician or a contractor with no
            // account here.
            $table->string('assignee', 150)->nullable();
            $table->foreignUuid('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('taken_at')->nullable();
            $table->foreignUuid('taken_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('resolved_at')->nullable();
            $table->foreignUuid('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('resolution_notes')->nullable();
            $table->timestamps();
            $table->index(['status', 'priority']);
            $table->index(['blocks_usage', 'status', 'starts_at']);
        });

        $this->reportWhatIsAlreadyUnderMaintenance();
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_logs');
    }

    /**
     * One report in progress for each room and unit already under
     * maintenance, holding it: resolving the report brings it back.
     */
    private function reportWhatIsAlreadyUnderMaintenance(): void
    {
        $now = now();
        $year = $now->year;
        $number = 0;
        // Every row names both columns, so the rows insert together. (A full
        // closure, not an arrow one: the count has to carry from row to row.)
        $row = function (array $target) use ($year, &$number, $now) {
            return $target + [
                'room_id' => null,
                'equipment_id' => null,
                'id' => (string) Str::uuid(),
                'reference' => sprintf('MNT-%d-%04d', $year, ++$number),
                'category' => 'other',
                'title' => 'صيانة قائمة قبل سجل البلاغات — Under maintenance before reports were kept',
                'priority' => 'normal',
                'status' => 'in_progress',
                'blocks_usage' => true,
                'previous_status' => 'available',
                'taken_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        };

        $rows = [];
        foreach (DB::table('rooms')->where('status', 'maintenance')->orderBy('code')->get(['id', 'code', 'name_ar', 'name_en']) as $room) {
            $rows[] = $row([
                'target_type' => 'room',
                'room_id' => $room->id,
                'target_label' => mb_substr(trim(($room->code ? $room->code.' · ' : '').($room->name_ar ?: $room->name_en)), 0, 200),
            ]);
        }
        foreach (DB::table('equipment')->where('status', 'maintenance')->orderBy('asset_tag')->get(['id', 'asset_tag', 'name_ar', 'name_en']) as $unit) {
            $rows[] = $row([
                'target_type' => 'equipment',
                'equipment_id' => $unit->id,
                'target_label' => mb_substr(trim($unit->asset_tag.' · '.($unit->name_ar ?: $unit->name_en)), 0, 200),
            ]);
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('maintenance_logs')->insert($chunk);
        }
    }
};
