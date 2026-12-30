<?php

use App\Authorization\PermissionNames;
use App\Authorization\RbacCatalogue;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
 * Phase 6 (scheduling), step 9, part 2: a lecture changed on its date.
 *
 * - `session_changes` (the plan's table): every change to a dated sitting,
 *   whoever made it — called off, moved to another time, moved to another
 *   room, made up, given back — with the values before and after, the
 *   reason, where it came from (the coordinator, a teacher's apology or
 *   make-up, a problem with the room, a request for another room), when it
 *   was decided and when the people concerned were told. A change taken back
 *   (a request withdrawn, a move undone) is kept, marked void.
 * - `lecture_requests.class_session_id` and `maintenance_logs.class_session_id`:
 *   the sitting a teacher's request or room report is about (the plan's
 *   "re-pointed at class_sessions"), filled in for the ones already there.
 * - `class_sessions.manage` (new): changing a sitting, for the coordinator.
 *
 * Every part is checked first, so the migration can be run again. Rolled
 * back, the table, the two columns and the permission go.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('session_changes')) {
            Schema::create('session_changes', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('class_session_id')->constrained('class_sessions')->cascadeOnDelete();
                // cancellation | time_change | room_change | makeup_created | reinstated
                $table->string('type', 20);
                // coordinator | apology | makeup | room_problem | resource_request
                $table->string('source', 20);
                $table->uuid('source_id')->nullable();
                $table->json('old_values')->nullable();
                $table->json('new_values')->nullable();
                $table->text('reason')->nullable();
                $table->timestamp('decided_at');
                $table->timestamp('notified_at')->nullable();
                $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('voided_at')->nullable();
                $table->foreignUuid('voided_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['class_session_id', 'decided_at']);
                $table->index(['source', 'source_id']);
            });
        }

        foreach (['lecture_requests', 'maintenance_logs'] as $table) {
            if (! Schema::hasColumn($table, 'class_session_id')) {
                Schema::table($table, function (Blueprint $blueprint) {
                    $blueprint->foreignUuid('class_session_id')->nullable()->after('schedule_session_id')
                        ->constrained('class_sessions')->nullOnDelete();
                });
            }
        }
        $this->point('lecture_requests', 'requested_date');
        $this->point('maintenance_logs', 'session_date');

        $this->grant('class_sessions.manage', 'class_sessions', 'manage', ['coordinator']);

        // The terms laid already are laid again by the next build (the scheduler,
        // within the minute), which keeps what was decided about them as changes.
        if (Schema::hasTable('class_session_builds')) {
            $today = now()->toDateString();
            DB::table('class_session_builds')
                ->whereNotNull('built_at')
                ->where(fn ($q) => $q->whereNull('stale_from')->orWhere('stale_from', '>', $today))
                ->update(['stale_from' => $today, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        foreach (['lecture_requests', 'maintenance_logs'] as $table) {
            if (Schema::hasColumn($table, 'class_session_id')) {
                Schema::table($table, function (Blueprint $blueprint) {
                    $blueprint->dropConstrainedForeignId('class_session_id');
                });
            }
        }
        Schema::dropIfExists('session_changes');

        $id = DB::table('permissions')->where('code', 'class_sessions.manage')->value('id');
        if ($id) {
            DB::table('role_permissions')->where('permission_id', $id)->delete();
            DB::table('permissions')->where('id', $id)->delete();
        }
    }

    /** The sitting each request or report already there is about: its lecture on its date. */
    private function point(string $table, string $dateColumn): void
    {
        if (! Schema::hasTable('class_sessions')) {
            return;
        }
        DB::table($table)
            ->whereNull('class_session_id')
            ->whereNotNull('schedule_session_id')
            ->whereNotNull($dateColumn)
            ->orderBy('id')
            ->chunkById(500, function ($rows) use ($table, $dateColumn) {
                foreach ($rows as $row) {
                    $key = $row->schedule_session_id.'|'.substr((string) $row->{$dateColumn}, 0, 10);
                    $sitting = DB::table('class_sessions')->where('regular_key', $key)->value('id');
                    if ($sitting !== null) {
                        DB::table($table)->where('id', $row->id)->update(['class_session_id' => $sitting]);
                    }
                }
            });
    }

    /** @param  list<string>  $roles */
    private function grant(string $code, string $module, string $action, array $roles): void
    {
        $now = now();
        $id = DB::table('permissions')->where('code', $code)->value('id');
        if (! $id) {
            [$nameAr, $nameEn] = PermissionNames::for($code);
            $id = (string) Str::uuid();
            DB::table('permissions')->insert([
                'id' => $id, 'code' => $code, 'module' => $module, 'action' => $action,
                'name_ar' => $nameAr, 'name_en' => $nameEn, 'description' => 'scheduling: '.$code,
                'is_system' => true, 'is_sensitive' => in_array($code, RbacCatalogue::SENSITIVE, true), 'created_at' => $now,
            ]);
        }
        foreach ($roles as $roleCode) {
            $roleId = DB::table('roles')->where('code', $roleCode)->value('id');
            if ($roleId) {
                DB::table('role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $id, 'granted_at' => $now]);
            }
        }
    }
};
