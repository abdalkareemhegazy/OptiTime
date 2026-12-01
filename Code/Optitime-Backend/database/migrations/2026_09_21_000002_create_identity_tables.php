<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Scoped roles, sign-in history, password history and device sessions.
 *
 * Until now an account had exactly one role and that role applied everywhere.
 * `user_roles` lets one person hold several (an instructor who also heads a
 * department), each limited to the whole institution, one faculty or one
 * department, and optionally to a period (an acting dean). `users.role_id`
 * stays as the role the account opens in; every account keeps an assignment
 * row for it, which this migration creates for the accounts that exist.
 */
return new class extends Migration
{
    /** v1 role codes that the plan names differently. */
    private const RENAMED_ROLES = [
        'management' => 'executive',
        'exams' => 'exam_officer',
    ];

    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->string('scope_level', 20)->default('global')->after('description');
            $table->boolean('requires_two_factor')->default(false)->after('scope_level');
        });

        Schema::table('permissions', function (Blueprint $table) {
            $table->string('name_ar', 150)->nullable()->after('action');
            $table->string('name_en', 150)->nullable()->after('name_ar');
            $table->boolean('is_sensitive')->default(false)->after('description');
        });

        Schema::create('user_roles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('role_id')->constrained('roles')->cascadeOnDelete();
            $table->string('scope_type', 20)->default('global');
            // A faculty or a department, depending on scope_type; no foreign key
            // because it points at one of two tables.
            $table->uuid('scope_id')->nullable();
            // scope_type + scope_id in one non-null column, so the unique index
            // below also holds for global assignments (NULLs never collide).
            $table->string('scope_key', 60);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->foreignUuid('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'role_id', 'scope_key'], 'user_roles_assignment_uniq');
            $table->index(['role_id', 'scope_type', 'scope_id'], 'user_roles_role_scope_idx');
        });

        Schema::create('password_histories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('password_hash', 255);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'created_at'], 'password_histories_user_idx');
        });

        Schema::create('login_attempts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('identifier', 191);
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('ip', 45);
            $table->string('user_agent', 255)->nullable();
            $table->boolean('succeeded');
            $table->string('failure_reason', 40)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['identifier', 'created_at'], 'login_attempts_identifier_idx');
            $table->index(['ip', 'created_at'], 'login_attempts_ip_idx');
            $table->index(['user_id', 'created_at'], 'login_attempts_user_idx');
        });

        // Each Sanctum token is one signed-in device: the sessions screen lists
        // them and can end one, and an impersonation token says who started it.
        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->string('ip_address', 45)->nullable()->after('abilities');
            $table->string('user_agent', 255)->nullable()->after('ip_address');
            $table->uuid('impersonator_id')->nullable()->after('user_agent');
        });

        foreach (self::RENAMED_ROLES as $old => $new) {
            if (DB::table('roles')->where('code', $new)->doesntExist()) {
                DB::table('roles')->where('code', $old)->update(['code' => $new]);
            }
        }

        $now = now();
        foreach (DB::table('users')->select(['id', 'role_id'])->orderBy('id')->cursor() as $user) {
            if (! $user->role_id) {
                continue;
            }
            DB::table('user_roles')->insert([
                'id' => (string) Str::uuid(),
                'user_id' => $user->id,
                'role_id' => $user->role_id,
                'scope_type' => 'global',
                'scope_id' => null,
                'scope_key' => 'global',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        foreach (self::RENAMED_ROLES as $old => $new) {
            if (DB::table('roles')->where('code', $old)->doesntExist()) {
                DB::table('roles')->where('code', $new)->update(['code' => $old]);
            }
        }

        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->dropColumn(['ip_address', 'user_agent', 'impersonator_id']);
        });
        Schema::dropIfExists('login_attempts');
        Schema::dropIfExists('password_histories');
        Schema::dropIfExists('user_roles');
        Schema::table('permissions', function (Blueprint $table) {
            $table->dropColumn(['name_ar', 'name_en', 'is_sensitive']);
        });
        Schema::table('roles', function (Blueprint $table) {
            $table->dropColumn(['scope_level', 'requires_two_factor']);
        });
    }
};
