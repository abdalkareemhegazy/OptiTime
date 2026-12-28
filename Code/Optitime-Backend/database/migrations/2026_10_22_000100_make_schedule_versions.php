<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
 * Phase 6 (scheduling), step 5: a term's timetables are numbered versions
 * with a workflow.
 *
 * v1's `semester_schedule_plans` were drafts and published plans, and every
 * screen read the newest published plan of a term. The plan's
 * `schedule_versions` are kept on that table: a name and a number within the
 * term and its scope (the whole institution, or one faculty), how the version
 * came about (generated, by hand, cloned, and from which), its status (draft,
 * submitted, returned, approved, published, archived), the checklist last run
 * on it and its counts, an edit counter that refuses a save made from a stale
 * screen, and who submitted, reviewed, approved, published and archived it,
 * and when. Two tables join it: comments pinned to its lectures, and the
 * history of its moves from one status to another.
 *
 * The data moves so that nobody's week changes:
 * - each term and scope's plans are numbered in the order they were made;
 * - a plan made by the generator is "generated", any other "by hand";
 * - of a term's published plans, the newest stays published (as every screen
 *   read it) and the others are archived: they were published, and were
 *   replaced;
 * - any status v1 did not know becomes a draft;
 * - each plan's history starts with its making, its publishing and its
 *   archiving, at the times they happened.
 *
 * Rolled back, the archived plans are published again (the newest is read,
 * as before), the submitted, returned and approved ones are drafts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('semester_schedule_plans', function (Blueprint $table) {
            $table->string('name', 150)->nullable()->after('faculty_id');
            $table->unsignedSmallInteger('version_no')->default(0)->after('name');
            $table->string('source', 15)->default('manual')->after('version_no');
            $table->foreignUuid('cloned_from_id')->nullable()->after('source')
                ->constrained('semester_schedule_plans')->nullOnDelete();
            $table->decimal('quality_score', 5, 2)->nullable();
            $table->unsignedInteger('hard_conflicts_count')->default(0);
            $table->unsignedInteger('soft_conflicts_count')->default(0);
            $table->unsignedInteger('lock_version')->default(0);
            $table->json('checklist')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignUuid('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignUuid('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->foreignUuid('archived_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('archived_at')->nullable();
            $table->index(['semester_id', 'faculty_id', 'status'], 'schedule_versions_scope_status_index');
        });

        Schema::create('schedule_comments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('schedule_plan_id')->constrained('semester_schedule_plans')->cascadeOnDelete();
            // The lecture it is pinned to; none for a remark on the whole version.
            $table->foreignUuid('schedule_session_id')->nullable()->constrained('schedule_sessions')->nullOnDelete();
            $table->foreignUuid('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->boolean('is_resolved')->default(false);
            $table->foreignUuid('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['schedule_plan_id', 'is_resolved'], 'schedule_comments_version_open_index');
        });

        Schema::create('schedule_version_transitions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('schedule_plan_id')->constrained('semester_schedule_plans')->cascadeOnDelete();
            // created, cloned, submitted, withdrawn, returned, approved, published, archived.
            $table->string('action', 20);
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['schedule_plan_id', 'created_at'], 'schedule_version_transitions_version_index');
        });

        $this->versionTheExistingPlans();
    }

    public function down(): void
    {
        // What was published stays readable as v1 read it: the newest published plan of a term.
        DB::table('semester_schedule_plans')->where('status', 'archived')->update(['status' => 'published']);
        DB::table('semester_schedule_plans')->whereIn('status', ['submitted', 'returned', 'approved', 'generating'])->update(['status' => 'draft']);

        Schema::dropIfExists('schedule_version_transitions');
        Schema::dropIfExists('schedule_comments');

        // MySQL and MariaDB let the term's foreign key lean on the scope index,
        // dropping the index it had of its own: it gets that one back first, or
        // the scope index cannot go.
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true) && ! Schema::hasIndex('semester_schedule_plans', ['semester_id'])) {
            Schema::table('semester_schedule_plans', function (Blueprint $table) {
                $table->index('semester_id', 'semester_schedule_plans_semester_id_foreign');
            });
        }
        if (Schema::hasIndex('semester_schedule_plans', 'schedule_versions_scope_status_index')) {
            Schema::table('semester_schedule_plans', function (Blueprint $table) {
                $table->dropIndex('schedule_versions_scope_status_index');
            });
        }

        // Each step is checked first, so a rollback stopped half way can be run again.
        $keyed = collect(Schema::getForeignKeys('semester_schedule_plans'))->flatMap(fn (array $key) => $key['columns'])->all();
        $people = array_values(array_intersect(['cloned_from_id', 'created_by', 'submitted_by', 'reviewed_by', 'approved_by', 'published_by', 'archived_by'], $keyed));
        if ($people !== []) {
            Schema::table('semester_schedule_plans', function (Blueprint $table) use ($people) {
                foreach ($people as $column) {
                    $table->dropForeign([$column]);
                }
            });
        }
        $columns = array_values(array_filter([
            'name', 'version_no', 'source', 'cloned_from_id', 'quality_score', 'hard_conflicts_count',
            'soft_conflicts_count', 'lock_version', 'checklist', 'checked_at', 'created_by', 'submitted_by',
            'submitted_at', 'reviewed_by', 'reviewed_at', 'approved_by', 'approved_at', 'published_by',
            'published_at', 'archived_by', 'archived_at',
        ], fn (string $column) => Schema::hasColumn('semester_schedule_plans', $column)));
        if ($columns !== []) {
            Schema::table('semester_schedule_plans', function (Blueprint $table) use ($columns) {
                $table->dropColumn($columns);
            });
        }
    }

    /** Numbers, sources, statuses and the start of each plan's history. */
    private function versionTheExistingPlans(): void
    {
        $plans = DB::table('semester_schedule_plans')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['id', 'semester_id', 'faculty_id', 'status', 'selected_algorithm', 'generated_at', 'created_at', 'updated_at']);
        if ($plans->isEmpty()) {
            return;
        }

        // The plan each term's screens read: its newest published one.
        $inForce = [];
        foreach ($plans as $plan) {
            if ($plan->status === 'published') {
                $inForce[(string) $plan->semester_id] = (string) $plan->id;
            }
        }
        $publishedAt = fn (object $plan): string => (string) ($plan->updated_at ?? $plan->created_at ?? Carbon::now());

        $next = [];
        $history = [];
        foreach ($plans as $plan) {
            $scope = $plan->semester_id.'|'.($plan->faculty_id ?? '');
            $next[$scope] = ($next[$scope] ?? 0) + 1;
            $made = (string) ($plan->created_at ?? Carbon::now());

            $fields = [
                'version_no' => $next[$scope],
                'source' => $plan->selected_algorithm !== null || $plan->generated_at !== null ? 'generated' : 'manual',
            ];
            $history[] = ['plan' => $plan->id, 'action' => 'created', 'from' => null, 'to' => 'draft', 'at' => $made];

            if ($plan->status === 'published') {
                $fields['published_at'] = $publishedAt($plan);
                $history[] = ['plan' => $plan->id, 'action' => 'published', 'from' => 'draft', 'to' => 'published', 'at' => $fields['published_at']];
                if (($inForce[(string) $plan->semester_id] ?? null) !== (string) $plan->id) {
                    // Replaced by the newer one every screen read.
                    $newer = $plans->firstWhere('id', $inForce[(string) $plan->semester_id]);
                    $fields['status'] = 'archived';
                    $fields['archived_at'] = $newer !== null ? $publishedAt($newer) : (string) Carbon::now();
                    $history[] = ['plan' => $plan->id, 'action' => 'archived', 'from' => 'published', 'to' => 'archived', 'at' => $fields['archived_at']];
                }
            } elseif ($plan->status !== 'draft') {
                $fields['status'] = 'draft';
            }

            DB::table('semester_schedule_plans')->where('id', $plan->id)->update($fields);
        }

        foreach (array_chunk($history, 200) as $chunk) {
            DB::table('schedule_version_transitions')->insert(array_map(fn (array $row) => [
                'id' => (string) Str::uuid(),
                'schedule_plan_id' => $row['plan'],
                'action' => $row['action'],
                'from_status' => $row['from'],
                'to_status' => $row['to'],
                'actor_id' => null,
                'note' => null,
                'meta' => null,
                'created_at' => $row['at'],
            ], $chunk));
        }
    }
};
