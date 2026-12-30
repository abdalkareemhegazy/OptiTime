<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Phase 6 (scheduling), step 7: a generation run's own figures, kept beside
 * its job, so a coordinator's runs can be listed and compared without reading
 * back the weeks they made — what it was asked (the college or department,
 * what was built again, a hard rule let bend), what it is doing while it runs
 * (its movement, the best penalty found yet), and what it came to (the
 * penalty, the lectures placed, left and bent, its course in brief).
 *
 * Every column is new and empty until a run fills it; runs before it keep
 * their progress and their week as they were.
 */
return new class extends Migration
{
    /** @return array<string, callable(Blueprint): mixed> each new column, and how it is added */
    private function columns(): array
    {
        return [
            'faculty_id' => fn (Blueprint $table) => $table->uuid('faculty_id')->nullable()->after('semester_id'),
            'department_id' => fn (Blueprint $table) => $table->uuid('department_id')->nullable()->after('faculty_id'),
            'mode' => fn (Blueprint $table) => $table->string('mode', 20)->nullable()->after('algorithm'),
            'relaxed_rule' => fn (Blueprint $table) => $table->string('relaxed_rule', 40)->nullable()->after('mode'),
            'phase' => fn (Blueprint $table) => $table->string('phase', 20)->nullable()->after('progress'),
            'best_objective' => fn (Blueprint $table) => $table->decimal('best_objective', 18, 3)->nullable()->after('phase'),
            'objective_value' => fn (Blueprint $table) => $table->decimal('objective_value', 18, 3)->nullable()->after('best_objective'),
            'hard_violations' => fn (Blueprint $table) => $table->unsignedInteger('hard_violations')->nullable()->after('objective_value'),
            'placed_count' => fn (Blueprint $table) => $table->unsignedInteger('placed_count')->nullable()->after('hard_violations'),
            'unplaced_count' => fn (Blueprint $table) => $table->unsignedInteger('unplaced_count')->nullable()->after('placed_count'),
            'bent_count' => fn (Blueprint $table) => $table->unsignedInteger('bent_count')->nullable()->after('unplaced_count'),
            'stats' => fn (Blueprint $table) => $table->json('stats')->nullable()->after('result_payload'),
        ];
    }

    public function up(): void
    {
        // Each column is checked first, so the migration can be run again.
        $missing = array_filter(
            $this->columns(),
            fn (string $column) => ! Schema::hasColumn('schedule_generation_jobs', $column),
            ARRAY_FILTER_USE_KEY,
        );
        if ($missing !== []) {
            Schema::table('schedule_generation_jobs', function (Blueprint $table) use ($missing) {
                foreach ($missing as $add) {
                    $add($table);
                }
            });
        }
    }

    public function down(): void
    {
        $present = array_values(array_filter(
            array_keys($this->columns()),
            fn (string $column) => Schema::hasColumn('schedule_generation_jobs', $column),
        ));
        if ($present !== []) {
            Schema::table('schedule_generation_jobs', function (Blueprint $table) use ($present) {
                $table->dropColumn($present);
            });
        }
    }
};
