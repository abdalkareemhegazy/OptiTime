<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
 * The database follows the ERD (asked on 7 December 2026): a teacher's
 * degrees are kept on the teacher.
 *
 * The ERD gives a teacher their `highest_degree` only. The file keeps every
 * degree they hold (its level, field, institution, country and year), always
 * written as one whole list, so the list is a column of `instructors` now,
 * `degrees`, in place of the table `instructor_degrees`. Each keeps its id.
 *
 * Rolled back, the degrees go back to their own table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('instructors', function (Blueprint $table) {
            // [{id, level, field, institution, country, year}], beyond the ERD.
            $table->json('degrees')->nullable()->after('highest_degree');
        });

        $byTeacher = [];
        foreach (DB::table('instructor_degrees')->orderBy('created_at')->orderBy('id')->get() as $degree) {
            $byTeacher[$degree->instructor_id][] = [
                'id' => $degree->id,
                'level' => $degree->level,
                'field' => $degree->field,
                'institution' => $degree->institution,
                'country' => $degree->country,
                'year' => $degree->year === null ? null : (int) $degree->year,
            ];
        }
        foreach ($byTeacher as $teacher => $degrees) {
            DB::table('instructors')->where('id', $teacher)->update([
                'degrees' => json_encode($degrees, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
        }

        Schema::dropIfExists('instructor_degrees');
    }

    public function down(): void
    {
        Schema::create('instructor_degrees', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('instructor_id')->constrained('instructors')->cascadeOnDelete();
            $table->string('level', 20);
            $table->string('field', 150)->nullable();
            $table->string('institution', 150);
            $table->char('country', 2)->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->timestamps();
        });

        $now = now();
        foreach (DB::table('instructors')->whereNotNull('degrees')->get(['id', 'degrees']) as $teacher) {
            $rows = array_map(fn (array $degree) => [
                'id' => $degree['id'] ?? (string) Str::uuid7(),
                'instructor_id' => $teacher->id,
                'level' => $degree['level'],
                'field' => $degree['field'] ?? null,
                'institution' => (string) ($degree['institution'] ?? ''),
                'country' => $degree['country'] ?? null,
                'year' => $degree['year'] ?? null,
                'created_at' => $now,
                'updated_at' => $now,
            ], json_decode((string) $teacher->degrees, true) ?: []);
            if ($rows !== []) {
                DB::table('instructor_degrees')->insert($rows);
            }
        }

        Schema::table('instructors', function (Blueprint $table) {
            $table->dropColumn('degrees');
        });
    }
};
