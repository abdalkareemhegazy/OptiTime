<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Phase 6 (scheduling), step 2: availability for each term.
 *
 * A teacher's week was one grid for all time. It now belongs to a term: each
 * teacher gives it for the term being planned, saves it as a draft and
 * submits it, and whoever builds the timetable follows who has and reminds
 * who has not. A closed time can say why.
 *
 * The grids already given are kept: each becomes the current term's, and
 * counts as submitted, since it is what the timetable has been following.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('instructor_availability_profiles', function (Blueprint $table) {
            $table->foreignUuid('semester_id')->nullable()->after('instructor_id')->constrained('semesters')->cascadeOnDelete();
            // draft: saved, not yet handed in; submitted: handed in. A change after submitting makes it a draft again.
            $table->string('status', 15)->default('draft')->after('semester_id');
            $table->timestamp('submitted_at')->nullable()->after('status');
            $table->foreignUuid('submitted_by')->nullable()->after('submitted_at')->constrained('users')->nullOnDelete();
        });
        Schema::table('instructor_availability_profiles', function (Blueprint $table) {
            // One grid a teacher a term. The new key leads with the teacher, so it
            // serves the teacher's foreign key and the old key can go.
            $table->unique(['instructor_id', 'semester_id'], 'instructor_avail_profile_term_unique');
            $table->index(['semester_id', 'status'], 'instructor_avail_profile_term_status_index');
        });
        Schema::table('instructor_availability_profiles', function (Blueprint $table) {
            $table->dropUnique('instructor_availability_profiles_instructor_id_unique');
        });

        Schema::table('instructor_availability_cells', function (Blueprint $table) {
            // Why a time is closed: a reason from the list, and a few words of the teacher's own.
            $table->string('reason_code', 30)->nullable()->after('status');
            $table->string('reason', 150)->nullable()->after('reason_code');
        });

        Schema::create('instructor_availability_reminders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('semester_id')->constrained('semesters')->cascadeOnDelete();
            $table->foreignUuid('instructor_id')->constrained('instructors')->cascadeOnDelete();
            // Who sent it; none when the scheduler did, as the window was about to close.
            $table->foreignUuid('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('automatic')->default(false);
            $table->timestamp('created_at')->nullable();
            $table->index(['semester_id', 'instructor_id'], 'instructor_avail_reminder_term_index');
        });

        // The grids already given become the current term's, as handed in.
        $termId = $this->currentTerm();
        if ($termId !== null) {
            DB::table('instructor_availability_profiles')->whereNull('semester_id')->update([
                'semester_id' => $termId,
                'status' => 'submitted',
                'submitted_at' => DB::raw("COALESCE(updated_at, created_at, '".now()->toDateTimeString()."')"),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('instructor_availability_reminders');

        // One grid a teacher again: the current term's, else the latest term's.
        $keep = [];
        $rows = DB::table('instructor_availability_profiles as p')
            ->leftJoin('semesters as s', 's.id', '=', 'p.semester_id')
            ->orderByDesc('s.is_active')
            ->orderByDesc('s.start_date')
            ->orderByDesc('p.updated_at')
            ->get(['p.id', 'p.instructor_id']);
        foreach ($rows as $row) {
            $keep[(string) $row->instructor_id] ??= (string) $row->id;
        }
        $others = DB::table('instructor_availability_profiles')->whereNotIn('id', array_values($keep) ?: [''])->pluck('id');
        DB::table('instructor_availability_cells')->whereIn('availability_profile_id', $others)->delete();
        DB::table('instructor_availability_profiles')->whereIn('id', $others)->delete();

        Schema::table('instructor_availability_cells', function (Blueprint $table) {
            $table->dropColumn(['reason_code', 'reason']);
        });

        Schema::table('instructor_availability_profiles', function (Blueprint $table) {
            $table->unique('instructor_id');
        });
        Schema::table('instructor_availability_profiles', function (Blueprint $table) {
            $table->dropForeign(['semester_id']);
            $table->dropForeign(['submitted_by']);
        });
        Schema::table('instructor_availability_profiles', function (Blueprint $table) {
            $table->dropUnique('instructor_avail_profile_term_unique');
            $table->dropIndex('instructor_avail_profile_term_status_index');
        });
        Schema::table('instructor_availability_profiles', function (Blueprint $table) {
            $table->dropColumn(['semester_id', 'status', 'submitted_at', 'submitted_by']);
        });
    }

    /** The term the grids already given are for: the current one, else the nearest that is still open, else the latest. */
    private function currentTerm(): ?string
    {
        $id = DB::table('semesters')->where('is_active', true)->where('status', '!=', 'closed')->value('id')
            ?? DB::table('semesters')->where('status', '!=', 'closed')->orderBy('start_date')->value('id')
            ?? DB::table('semesters')->orderByDesc('start_date')->value('id');

        return $id !== null ? (string) $id : null;
    }
};
