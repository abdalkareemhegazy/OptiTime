<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * A person's calendar subscription (proposal: "export it as .ics to subscribe
 * in their personal calendar").
 *
 * A calendar application fetches a subscription by its address alone, with no
 * sign-in, so the address carries a secret. Only the secret's hash is kept,
 * as for API keys: the address is shown once when it is made, and a lost one
 * is replaced, which stops the old one working. One per account.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calendar_feeds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->unique()->constrained('users')->cascadeOnDelete();
            // sha256 of the secret in the address.
            $table->string('token_hash', 64)->unique();
            // The secret's first characters, so the screen can say which address is live.
            $table->string('token_prefix', 8);
            // Whether the address also carries the person's own lectures.
            $table->boolean('with_lectures')->default(true);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calendar_feeds');
    }
};
