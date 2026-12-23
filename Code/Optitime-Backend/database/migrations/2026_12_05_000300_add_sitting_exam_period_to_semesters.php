<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The exam period a term is sitting while it is in its exams phase.
 *
 * The exams phase was the finals' alone, and midterms and practicals were sat
 * during teaching with nothing on the term to say so. A term now enters the
 * exams phase for one of its periods, a midterm, the practicals, the finals or
 * make-ups, and comes back out to teaching (or to its grading, after
 * make-ups) when that period is over (App\Services\Calendar\TermMoves). This
 * column names the period; it is empty outside the exams phase.
 *
 * It has no foreign key: exam_periods already hangs off semesters with a
 * cascade, and a key back the other way would turn deleting a term into a
 * loop. A period removed while it is being sat empties the column, and the
 * phase then means the finals, as it did before. A term already in its exams
 * phase was sitting its finals: it is given its first final period.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('semesters', function (Blueprint $table) {
            $table->uuid('exam_period_id')->nullable()->after('status');
        });

        foreach (DB::table('semesters')->where('status', 'exams')->pluck('id') as $id) {
            $finals = DB::table('exam_periods')
                ->where('semester_id', $id)
                ->where('type', 'final')
                ->orderBy('starts_on')
                ->value('id');
            if ($finals !== null) {
                DB::table('semesters')->where('id', $id)->update(['exam_period_id' => $finals]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('semesters', function (Blueprint $table) {
            $table->dropColumn('exam_period_id');
        });
    }
};
