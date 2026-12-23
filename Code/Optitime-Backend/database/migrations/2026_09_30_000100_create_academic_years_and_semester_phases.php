<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
 * Phase 3 (organization and calendar), step 5: academic years, and a
 * semester's days and phases (plan schema §4: `academic_years`, `semesters`).
 *
 * The semesters already written keep everything they had and gain the rest:
 *
 *  - the academic year they named in text ("2025-2026") becomes a row,
 *    "2025/2026", running from 1 September to 31 August, widened to hold
 *    every semester that names it (a year that cannot be read is taken from
 *    the semester's first day);
 *  - the kind of term follows the month it starts in (fall from August,
 *    spring from December, summer from May);
 *  - the one name becomes two: kept in its own language, and written for
 *    the other from the kind and the year;
 *  - the teaching weeks are the whole term, and their number is counted;
 *    exam days are left for academic affairs to set;
 *  - the phase comes from the days and from what the term holds: over is
 *    closed; running is in progress once a timetable is published (else
 *    scheduling, or planning with nothing in it); ahead is registration,
 *    scheduling or planning the same way. Each is written to
 *    status_transitions as where the semester stood when phases began.
 *
 * Only one semester may be current, now held by a unique index. Where several
 * were switched on, the one the weekly screens already used — the latest to
 * start — stays current and the others are switched off. Its year becomes the
 * current year.
 */
return new class extends Migration
{
    private const NAMES_AR = ['fall' => 'الفصل الأول', 'spring' => 'الفصل الثاني', 'summer' => 'الفصل الصيفي'];

    private const NAMES_EN = ['fall' => 'Fall', 'spring' => 'Spring', 'summer' => 'Summer'];

    public function up(): void
    {
        Schema::create('academic_years', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 9)->unique();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->boolean('is_current')->default(false);
            // 1 for the current year, NULL for every other: one current year,
            // held by the database (NULLs never collide in a unique index).
            $table->tinyInteger('current_key')->nullable()->virtualAs('case when is_current = 1 then 1 end');
            $table->timestamps();
            $table->unique('current_key');
        });

        Schema::table('semesters', function (Blueprint $table) {
            $table->foreignUuid('academic_year_id')->nullable()->after('id')->constrained('academic_years')->restrictOnDelete();
            $table->string('type', 10)->nullable()->after('academic_year_id');
            $table->string('name_ar', 150)->nullable()->after('code');
            $table->string('name_en', 150)->nullable()->after('name_ar');
            $table->date('classes_start_date')->nullable()->after('end_date');
            $table->date('classes_end_date')->nullable()->after('classes_start_date');
            $table->date('exams_start_date')->nullable()->after('classes_end_date');
            $table->date('exams_end_date')->nullable()->after('exams_start_date');
            $table->unsignedSmallInteger('weeks_count')->nullable()->after('exams_end_date');
            $table->string('status', 20)->default('planning')->after('weeks_count');
            $table->index('status');
        });

        $this->fillSemesters();

        // A new semester used to be born current. With one current semester
        // at a time, it is born not current. (SQLite cannot change a default;
        // the model sets it there.)
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE semesters ALTER COLUMN is_active SET DEFAULT 0');
        }

        Schema::table('semesters', function (Blueprint $table) {
            $table->tinyInteger('current_key')->nullable()->virtualAs('case when is_active = 1 then 1 end');
            $table->unique('current_key');
        });

        Schema::table('semesters', function (Blueprint $table) {
            $table->dropUnique(['academic_year', 'code']);
        });
        Schema::table('semesters', function (Blueprint $table) {
            $table->dropColumn(['name', 'academic_year']);
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE semesters ALTER COLUMN is_active SET DEFAULT 1');
        }

        Schema::table('semesters', function (Blueprint $table) {
            $table->string('name', 150)->nullable()->after('code');
            $table->string('academic_year', 20)->nullable()->after('name');
        });

        foreach (DB::table('semesters as s')->leftJoin('academic_years as y', 'y.id', '=', 's.academic_year_id')
            ->select('s.id', 's.name_ar', 's.name_en', 'y.code as year_code')->get() as $row) {
            DB::table('semesters')->where('id', $row->id)->update([
                'name' => $row->name_ar ?: ($row->name_en ?: ''),
                'academic_year' => str_replace('/', '-', (string) $row->year_code),
            ]);
        }

        Schema::table('semesters', function (Blueprint $table) {
            $table->dropUnique(['current_key']);
            $table->dropIndex(['status']);
        });
        Schema::table('semesters', function (Blueprint $table) {
            $table->dropForeign(['academic_year_id']);
            $table->dropColumn([
                'current_key', 'academic_year_id', 'type', 'name_ar', 'name_en',
                'classes_start_date', 'classes_end_date', 'exams_start_date', 'exams_end_date',
                'weeks_count', 'status',
            ]);
        });
        Schema::table('semesters', function (Blueprint $table) {
            $table->unique(['academic_year', 'code']);
        });

        DB::table('status_transitions')->where('subject_type', 'App\\Models\\Semester')->delete();
        Schema::dropIfExists('academic_years');
    }

    private function fillSemesters(): void
    {
        $today = now()->toDateString();
        $now = now();
        $rows = DB::table('semesters')->orderBy('start_date')->get();
        if ($rows->isEmpty()) {
            return;
        }

        // One current semester: the latest to start among those switched on.
        $current = $rows->where('is_active', true)->sortByDesc('start_date')->first();
        DB::table('semesters')->where('is_active', true)
            ->when($current, fn ($q) => $q->where('id', '!=', $current->id))
            ->update(['is_active' => false]);

        $published = DB::table('semester_schedule_plans')->where('status', 'published')
            ->distinct()->pluck('semester_id')->map(fn ($id) => (string) $id)->all();
        $planned = DB::table('semester_schedule_plans')
            ->distinct()->pluck('semester_id')->map(fn ($id) => (string) $id)->all();
        $offered = DB::table('course_offerings')
            ->distinct()->pluck('semester_id')->map(fn ($id) => (string) $id)->all();

        // The years first, each wide enough for the semesters that name it.
        $years = [];
        $yearOf = [];
        foreach ($rows as $row) {
            $code = $this->yearCode((string) $row->academic_year, (string) $row->start_date);
            $yearOf[$row->id] = $code;
            $first = (int) substr($code, 0, 4);
            $years[$code] ??= ['starts_on' => sprintf('%d-09-01', $first), 'ends_on' => sprintf('%d-08-31', $first + 1)];
            $years[$code]['starts_on'] = min($years[$code]['starts_on'], substr((string) $row->start_date, 0, 10));
            $years[$code]['ends_on'] = max($years[$code]['ends_on'], substr((string) $row->end_date, 0, 10));
        }

        $yearIds = [];
        foreach ($years as $code => $range) {
            $yearIds[$code] = (string) Str::uuid();
            DB::table('academic_years')->insert([
                'id' => $yearIds[$code],
                'code' => $code,
                'starts_on' => $range['starts_on'],
                'ends_on' => $range['ends_on'],
                'is_current' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
        if ($current) {
            DB::table('academic_years')->where('id', $yearIds[$yearOf[$current->id]])->update(['is_current' => true]);
        }

        foreach ($rows as $row) {
            $id = (string) $row->id;
            $start = substr((string) $row->start_date, 0, 10);
            $end = substr((string) $row->end_date, 0, 10);
            $type = $this->typeFor($start);
            $name = trim((string) $row->name);
            $arabic = preg_match('/\p{Arabic}/u', $name) === 1;
            $status = $this->statusFor($start, $end, $today, in_array($id, $published, true), in_array($id, $planned, true) || in_array($id, $offered, true));

            DB::table('semesters')->where('id', $id)->update([
                'academic_year_id' => $yearIds[$yearOf[$row->id]],
                'type' => $type,
                'name_ar' => $arabic && $name !== '' ? $name : self::NAMES_AR[$type].' '.$yearOf[$row->id],
                'name_en' => ! $arabic && $name !== '' ? $name : self::NAMES_EN[$type].' '.substr($start, 0, 4),
                'classes_start_date' => $start,
                'classes_end_date' => $end,
                'weeks_count' => max(1, (int) ceil((CarbonImmutable::parse($start)->diffInDays(CarbonImmutable::parse($end)) + 1) / 7)),
                'status' => $status,
            ]);

            DB::table('status_transitions')->insert([
                'id' => (string) Str::uuid(),
                'subject_type' => 'App\\Models\\Semester',
                'subject_id' => $id,
                'from_status' => null,
                'to_status' => $status,
                'action' => 'semesters.phases_introduced',
                'actor_id' => null,
                'comment' => null,
                'meta' => json_encode(['source' => 'migration']),
                'created_at' => $now,
            ]);
        }
    }

    /** "2025-2026" → "2025/2026"; otherwise the September-to-August year of the first day. */
    private function yearCode(string $text, string $start): string
    {
        if (preg_match('/^\s*(\d{4})\s*[\/\-–_ ]\s*(\d{2}|\d{4})\s*$/u', $text, $m) === 1) {
            $first = (int) $m[1];
            $second = strlen($m[2]) === 2 ? (int) (substr($m[1], 0, 2).$m[2]) : (int) $m[2];
            if ($second === $first + 1) {
                return sprintf('%d/%d', $first, $second);
            }
        }
        $day = CarbonImmutable::parse($start);
        $first = $day->month >= 9 ? $day->year : $day->year - 1;

        return sprintf('%d/%d', $first, $first + 1);
    }

    private function typeFor(string $start): string
    {
        $month = CarbonImmutable::parse($start)->month;

        return match (true) {
            $month >= 8 && $month <= 11 => 'fall',
            $month === 12 || $month <= 4 => 'spring',
            default => 'summer',
        };
    }

    private function statusFor(string $start, string $end, string $today, bool $published, bool $hasContent): string
    {
        if ($end < $today) {
            return 'closed';
        }
        if ($start <= $today) {
            return $published ? 'in_progress' : ($hasContent ? 'scheduling' : 'planning');
        }

        return $published ? 'registration' : ($hasContent ? 'scheduling' : 'planning');
    }
};
