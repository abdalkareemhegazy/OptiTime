<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The institution's administrative side: the presidency, the offices and
 * directorates under it — registration, examinations, finance, human
 * resources, the library — as a tree, each unit under the one it reports to.
 *
 * A unit names its manager, the person its staff report to (the "direct
 * manager" a leave request goes to first, once leave arrives with human
 * resources). Staff accounts are placed in a unit the way teachers are placed
 * in a department; an account may have both, since a teacher can also serve
 * an office.
 *
 * Beyond the plan's columns a unit says where it is (a building from the
 * campuses screen) and how to reach it (an e-mail and a phone), because the
 * first thing anybody wants from a list of offices is where to find one.
 *
 * Nothing existed before, so nothing is converted; `down()` removes both.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('administrative_units', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('parent_id')->nullable();
            $table->string('code', 20)->unique();
            $table->string('name_ar', 150);
            $table->string('name_en', 150);
            $table->foreignUuid('manager_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->string('email', 190)->nullable();
            $table->string('phone', 30)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['parent_id', 'is_active']);
        });

        // A unit with units under it is never deleted (the API refuses first);
        // the key keeps the database from ever holding an orphan either.
        Schema::table('administrative_units', function (Blueprint $table) {
            $table->foreign('parent_id')->references('id')->on('administrative_units')->restrictOnDelete();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignUuid('administrative_unit_id')->nullable()->after('department_id')
                ->constrained('administrative_units')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('administrative_unit_id');
        });
        Schema::dropIfExists('administrative_units');
    }
};
