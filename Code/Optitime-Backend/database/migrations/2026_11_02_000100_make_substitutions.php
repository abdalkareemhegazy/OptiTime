<?php

use App\Authorization\PermissionNames;
use App\Authorization\RbacCatalogue;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
 * Phase 6 (scheduling), step 9, part 3: substitutes for an approved leave.
 *
 * - `class_sessions.planned_instructor_id`: the teacher a sitting was planned
 *   with (its lecture's), beside `instructor_id`, who teaches it: a
 *   substitute once one is confirmed. The same pair as the rooms. Copied to
 *   read by, so no key (the bulk-insert rule).
 * - `leave_requests` (the plan's table, HR's): a teacher's leave, asked for
 *   and decided by the head of their department or their dean. HR's own
 *   approval, leave types and balances arrive with its phase (P17).
 * - `substitutions` (the plan's table): a sitting that needs someone else to
 *   teach it, the teacher proposed, confirmed. One that is not cancelled per
 *   sitting, held by a unique generated column (the plan's partial index).
 * - The permissions: `hr.self` (a teacher's own leave), `hr.leaves.approve_team`
 *   (deciding the leave of one's teachers: deans and heads),
 *   `substitutions.manage` (the coordinator) and `substitutions.view` (deans,
 *   heads, academic affairs).
 *
 * Every part is checked first, so it can be run again. Rolled back, the
 * tables, the column and the permissions go.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('class_sessions') && ! Schema::hasColumn('class_sessions', 'planned_instructor_id')) {
            Schema::table('class_sessions', function (Blueprint $table) {
                $table->uuid('planned_instructor_id')->nullable()->after('instructor_id');
            });
            DB::table('class_sessions')->update(['planned_instructor_id' => DB::raw('instructor_id')]);
        }

        if (! Schema::hasTable('leave_requests')) {
            Schema::create('leave_requests', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
                // The person's teaching record, when they teach: their sittings are what a leave touches.
                $table->foreignUuid('instructor_id')->nullable()->constrained('instructors')->nullOnDelete();
                // annual | sick | official | conference | personal | other (P17 brings leave_types).
                $table->string('type', 20);
                $table->date('starts_on');
                $table->date('ends_on');
                $table->text('reason')->nullable();
                // A colleague the teacher suggests to stand in (the plan's substitute_employee_id).
                $table->foreignUuid('suggested_substitute_id')->nullable()->constrained('instructors')->nullOnDelete();
                // pending_manager | approved | rejected | cancelled (draft and pending_hr come with HR).
                $table->string('status', 20)->default('pending_manager');
                $table->foreignUuid('manager_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('manager_decided_at')->nullable();
                $table->text('manager_comment')->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->foreignUuid('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
                // The lectures it touched when it was asked for and when it was decided.
                $table->unsignedSmallInteger('affects_sessions_count')->default(0);
                $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['user_id', 'status']);
                $table->index(['starts_on', 'ends_on']);
                $table->index(['status', 'starts_on']);
            });
        }

        if (! Schema::hasTable('substitutions')) {
            Schema::create('substitutions', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('class_session_id')->constrained('class_sessions')->cascadeOnDelete();
                $table->foreignUuid('original_instructor_id')->nullable()->constrained('instructors')->nullOnDelete();
                $table->foreignUuid('substitute_instructor_id')->nullable()->constrained('instructors')->nullOnDelete();
                $table->foreignUuid('leave_request_id')->nullable()->constrained('leave_requests')->nullOnDelete();
                $table->text('reason')->nullable();
                // proposed | confirmed | cancelled; proposed with nobody yet is a sitting waiting for one.
                $table->string('status', 15)->default('proposed');
                $table->timestamp('proposed_at')->nullable();
                $table->foreignUuid('proposed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('confirmed_at')->nullable();
                $table->foreignUuid('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('cancelled_at')->nullable();
                $table->foreignUuid('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
                // coordinator | leave_cancelled | not_needed | called_off | sitting_changed | replaced
                $table->string('cancel_reason', 20)->nullable();
                $table->text('cancel_note')->nullable();
                // When the substitute was told of the proposal, and of the confirmation.
                $table->timestamp('proposal_notified_at')->nullable();
                $table->timestamp('notified_at')->nullable();
                $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                // The sitting while this is not cancelled, else NULL: one standing per sitting.
                $table->uuid('active_session_id')->nullable()
                    ->virtualAs("case when status <> 'cancelled' then class_session_id end");

                $table->unique('active_session_id');
                $table->index(['status', 'class_session_id']);
                $table->index('substitute_instructor_id');
                $table->index('leave_request_id');
            });
        }

        $this->grant('hr.self', 'hr', 'self', ['instructor']);
        $this->grant('hr.leaves.approve_team', 'hr', 'approve_team', ['dean', 'department_head']);
        $this->grant('substitutions.manage', 'substitutions', 'manage', ['coordinator']);
        $this->grant('substitutions.view', 'substitutions', 'view', ['coordinator', 'dean', 'department_head', 'academics_officer']);
    }

    public function down(): void
    {
        Schema::dropIfExists('substitutions');
        Schema::dropIfExists('leave_requests');
        if (Schema::hasTable('class_sessions') && Schema::hasColumn('class_sessions', 'planned_instructor_id')) {
            Schema::table('class_sessions', function (Blueprint $table) {
                $table->dropColumn('planned_instructor_id');
            });
        }
        foreach (['hr.self', 'hr.leaves.approve_team', 'substitutions.manage', 'substitutions.view'] as $code) {
            $id = DB::table('permissions')->where('code', $code)->value('id');
            if ($id) {
                DB::table('role_permissions')->where('permission_id', $id)->delete();
                DB::table('permissions')->where('id', $id)->delete();
            }
        }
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
