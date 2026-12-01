<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The account fields the v2 identity module works with.
 *
 * `full_name` stays the Arabic name every screen already shows; `name_en` sits
 * beside it. `status` replaces the single on/off switch with the five states an
 * account can really be in, and `is_active` is kept as its derived shadow so the
 * checks that read it keep working (the model keeps the two in step).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('name_en', 150)->nullable()->after('full_name');
            $table->string('phone', 20)->nullable()->after('email');
            $table->string('username', 50)->nullable()->unique()->after('phone');
            $table->string('user_type', 20)->default('staff')->after('username');
            $table->string('status', 30)->default('active')->after('user_type');
            $table->string('locale', 5)->default('ar')->after('status');
            $table->string('theme', 10)->default('system')->after('locale');
            $table->boolean('must_change_password')->default(false)->after('password_updated_at');
            $table->text('two_factor_secret')->nullable()->after('must_change_password');
            $table->text('two_factor_recovery_codes')->nullable()->after('two_factor_secret');
            $table->timestamp('two_factor_confirmed_at')->nullable()->after('two_factor_recovery_codes');
            $table->timestamp('email_verified_at')->nullable()->after('two_factor_confirmed_at');
            $table->string('last_login_ip', 45)->nullable()->after('last_login_at');
            $table->unsignedSmallInteger('failed_login_attempts')->default(0)->after('last_login_ip');
            $table->timestamp('locked_until')->nullable()->after('failed_login_attempts');

            $table->index(['user_type', 'status'], 'users_type_status_idx');
        });

        // Who is a student is already known from the students table; everyone
        // else signs in as staff.
        $studentIds = DB::table('students')->pluck('user_id')->all();
        if ($studentIds !== []) {
            foreach (array_chunk($studentIds, 500) as $chunk) {
                DB::table('users')->whereIn('id', $chunk)->update(['user_type' => 'student']);
            }
        }

        DB::table('users')->where('is_active', false)->update(['status' => 'inactive']);

        // A student signs in with their university number as well as their
        // e-mail, so it becomes their username.
        foreach (DB::table('students')->select(['user_id', 'university_number'])->get() as $row) {
            $number = trim((string) $row->university_number);
            if ($number === '' || DB::table('users')->where('username', $number)->exists()) {
                continue;
            }
            DB::table('users')->where('id', $row->user_id)->update(['username' => $number]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('users_type_status_idx');
            $table->dropUnique(['username']);
            $table->dropColumn([
                'name_en', 'phone', 'username', 'user_type', 'status', 'locale', 'theme',
                'must_change_password', 'two_factor_secret', 'two_factor_recovery_codes',
                'two_factor_confirmed_at', 'email_verified_at', 'last_login_ip',
                'failed_login_attempts', 'locked_until',
            ]);
        });
    }
};
