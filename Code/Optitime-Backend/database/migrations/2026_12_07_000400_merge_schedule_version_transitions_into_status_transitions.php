<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The database follows the ERD (asked on 7 December 2026): a timetable
 * version's history joins every other record's.
 *
 * The ERD keeps the status changes of anything with a status in one table,
 * `status_transitions`, and names the timetable's version among them. A
 * version's moves (made, cloned, submitted, returned, approved, published,
 * archived) had a table of their own; they are rows of that one now, the
 * version as their subject and the note as their comment, each keeping its
 * id and its time.
 *
 * Rolled back, they go back to their own table.
 */
return new class extends Migration
{
    private const SUBJECT = 'App\Models\SemesterSchedulePlan';

    public function up(): void
    {
        DB::table('schedule_version_transitions')->orderBy('id')->chunkById(500, function ($moves) {
            DB::table('status_transitions')->insert($moves->map(fn (object $move) => [
                'id' => $move->id,
                'subject_type' => self::SUBJECT,
                'subject_id' => $move->schedule_plan_id,
                'from_status' => $move->from_status,
                'to_status' => $move->to_status,
                'action' => $move->action,
                'actor_id' => $move->actor_id,
                'comment' => $move->note,
                'meta' => $move->meta,
                'created_at' => $move->created_at,
            ])->all());
        });

        Schema::dropIfExists('schedule_version_transitions');
    }

    public function down(): void
    {
        Schema::create('schedule_version_transitions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('schedule_plan_id')->constrained('semester_schedule_plans')->cascadeOnDelete();
            $table->string('action', 20);
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['schedule_plan_id', 'created_at'], 'schedule_version_transitions_version_index');
        });

        $versions = DB::table('semester_schedule_plans')->pluck('id')->flip();
        DB::table('status_transitions')->where('subject_type', self::SUBJECT)->orderBy('id')->chunkById(500, function ($moves) use ($versions) {
            DB::table('schedule_version_transitions')->insert($moves
                ->filter(fn (object $move) => isset($versions[$move->subject_id]))
                ->map(fn (object $move) => [
                    'id' => $move->id,
                    'schedule_plan_id' => $move->subject_id,
                    'action' => $move->action,
                    'from_status' => $move->from_status,
                    'to_status' => $move->to_status,
                    'actor_id' => $move->actor_id,
                    'note' => $move->comment,
                    'meta' => $move->meta,
                    'created_at' => $move->created_at,
                ])->values()->all());
        });
        DB::table('status_transitions')->where('subject_type', self::SUBJECT)->delete();
    }
};
