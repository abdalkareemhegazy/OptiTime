<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Phase 4 (curriculum), step 4: course equivalencies.
 *
 * Two courses are equivalent when passing one counts as passing the other:
 * an old course and the one that replaced it, or the same subject taught by
 * two departments. The plan's `course_equivalencies`:
 * - `course_id` and `equivalent_course_id`: passing the equivalent course
 *   counts for the course;
 * - `is_bidirectional`: and, when true, passing the course counts for the
 *   equivalent one as well;
 * - `notes`: the decision behind it.
 *
 * A pair is recorded once, whichever way round it is written: `pair_low` and
 * `pair_high` hold the two ids in a fixed order, and are unique together.
 * They are virtual columns, so the foreign keys on the two ids may still
 * cascade (a stored generated column would forbid that on MySQL).
 */
return new class extends Migration
{
    public function up(): void
    {
        $sqlite = Schema::getConnection()->getDriverName() === 'sqlite';
        $low = $sqlite ? 'min(course_id, equivalent_course_id)' : 'least(course_id, equivalent_course_id)';
        $high = $sqlite ? 'max(course_id, equivalent_course_id)' : 'greatest(course_id, equivalent_course_id)';

        Schema::create('course_equivalencies', function (Blueprint $table) use ($low, $high) {
            $table->uuid('id')->primary();
            $table->foreignUuid('course_id')->constrained('courses')->cascadeOnDelete();
            $table->foreignUuid('equivalent_course_id')->constrained('courses')->cascadeOnDelete();
            $table->boolean('is_bidirectional')->default(true);
            $table->text('notes')->nullable();
            $table->char('pair_low', 36)->virtualAs($low);
            $table->char('pair_high', 36)->virtualAs($high);
            $table->timestamps();

            $table->unique(['pair_low', 'pair_high'], 'course_equivalencies_pair_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_equivalencies');
    }
};
