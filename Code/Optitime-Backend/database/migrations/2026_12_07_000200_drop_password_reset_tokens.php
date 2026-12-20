<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The database follows the ERD (asked on 7 December 2026): a table the ERD
 * does not have goes, or finds its place in one the ERD has.
 *
 * `password_reset_tokens` is Laravel's own table for reset links. A forgotten
 * password is reset here with a one-time code kept in `auth_otps`, which the
 * ERD has, so nothing has read or written this table. Rolled back, it comes
 * back empty, as Laravel made it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('password_reset_tokens');
    }

    public function down(): void
    {
        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
    }
};
