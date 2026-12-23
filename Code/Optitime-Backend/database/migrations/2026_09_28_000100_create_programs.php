<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Academic programmes: what a student is enrolled in, under a department.
 *
 * The faculty used to stand for the programme — its `graduation_hours` and
 * `studying_level` were the hours and years of every degree it taught — so two
 * departments of one faculty could not differ, and no faculty could offer a
 * diploma beside a bachelor's. A programme now carries them itself: its degree,
 * the hours it takes, how many semesters it normally lasts and the most a
 * student may stay, and the hours at which each year of study begins.
 *
 * Nothing is lost on the way. Every department gets one bachelor's programme
 * made from its faculty's numbers, and every student is placed in the
 * programme of their department. The faculty keeps its two numbers as the
 * starting point for new programmes. `down()` removes the programmes and the
 * link; the faculties are not touched in either direction.
 */
return new class extends Migration
{
    /** What StudentBodySeeder already assumed of a faculty that said nothing. */
    private const DEFAULT_HOURS = 132;

    private const DEFAULT_YEARS = 4;

    public function up(): void
    {
        Schema::create('programs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('department_id')->constrained('departments')->cascadeOnDelete();
            $table->string('code', 20)->unique();
            $table->string('name_ar', 200);
            $table->string('name_en', 200);
            // diploma | bachelor | master | phd
            $table->string('degree_level', 20)->default('bachelor');
            $table->unsignedSmallInteger('total_credit_hours');
            $table->unsignedTinyInteger('duration_semesters');
            $table->unsignedTinyInteger('max_duration_semesters');
            // The completed hours at which each year of study begins: [0, 33, 66, 99].
            $table->json('level_thresholds');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['department_id', 'is_active']);
        });

        Schema::table('students', function (Blueprint $table) {
            // A programme is only deleted once nobody is in it; should its
            // department go, its students keep their record and lose the link.
            $table->foreignUuid('program_id')->nullable()->after('user_id')
                ->constrained('programs')->nullOnDelete();
        });

        $this->programmePerDepartment();
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropConstrainedForeignId('program_id');
        });
        Schema::dropIfExists('programs');
    }

    private function programmePerDepartment(): void
    {
        $faculties = DB::table('faculties')->get(['id', 'graduation_hours', 'studying_level'])->keyBy('id');
        $taken = [];
        $now = now();

        foreach (DB::table('departments')->orderBy('code')->get(['id', 'faculty_id', 'code', 'name_ar', 'name_en']) as $department) {
            $faculty = $faculties->get($department->faculty_id);
            $hours = min(400, (int) ($faculty->graduation_hours ?? 0) ?: self::DEFAULT_HOURS);
            $years = max(1, min(10, (int) ($faculty->studying_level ?? 0) ?: self::DEFAULT_YEARS));
            $semesters = $years * 2;

            $id = (string) Str::uuid();
            DB::table('programs')->insert([
                'id' => $id,
                'department_id' => $department->id,
                'code' => $this->freeCode('BSC-'.$this->letters((string) $department->code), $taken),
                'name_ar' => 'بكالوريوس '.trim((string) $department->name_ar),
                'name_en' => 'Bachelor of '.trim((string) $department->name_en),
                'degree_level' => 'bachelor',
                'total_credit_hours' => $hours,
                'duration_semesters' => $semesters,
                // Half as long again as the plan, as most regulations allow.
                'max_duration_semesters' => (int) ceil($semesters * 1.5),
                'level_thresholds' => json_encode($this->evenThresholds($hours, $years)),
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('students')
                ->whereIn('user_id', DB::table('users')->select('id')->where('department_id', $department->id))
                ->update(['program_id' => $id]);
        }
    }

    /** @return list<int> */
    private function evenThresholds(int $hours, int $years): array
    {
        $thresholds = [];
        for ($year = 0; $year < $years; $year++) {
            $thresholds[] = (int) round($hours * $year / $years);
        }

        return $thresholds;
    }

    private function letters(string $code): string
    {
        return preg_replace('/[^A-Z0-9]/', '', strtoupper($code)) ?: 'DEPT';
    }

    /** @param  array<string, true>  $taken */
    private function freeCode(string $base, array &$taken): string
    {
        $base = substr($base, 0, 18);
        $code = $base;
        for ($n = 2; isset($taken[$code]) || DB::table('programs')->where('code', $code)->exists(); $n++) {
            $code = $base.$n;
        }
        $taken[$code] = true;

        return $code;
    }
};
