<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The founding administrator, marked so it cannot be removed.
 *
 * Roles and permissions already carry `is_system` for the same reason: parts of
 * the application look them up by code and would break if one were deleted. An
 * installation has the same need for at least one account — the "last active
 * administrator" rule protects whichever admin happens to be last, which is not
 * the same as protecting the account the installation was set up with. A second
 * admin created and then both demoted leaves nobody able to sign in.
 *
 * The column is deliberately absent from the model's fillable list, so no API
 * request can set or clear it: only a seeder or a migration decides.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_protected')->default(false)->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_protected');
        });
    }
};
