<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Rules that belong to one thing rather than to the whole university.
 *
 * The settings screen already holds the rules everybody obeys — the working
 * day, the breaks, no two lectures in one room. What it could not say was
 * "this teacher gives at most four hours a day", "this room is closed on
 * Thursday afternoons", or "this department would rather teach in the
 * morning". Each of those is the same kind of rule with something attached to
 * it, so they are one table with a scope, and each may be a wall (hard) or a
 * preference the solver weighs (soft).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scheduling_constraints', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // global | faculty | department | instructor | room | course
            $table->string('scope_type', 20);
            // Null only for 'global'; a uuid of the thing otherwise. Kept
            // loose on purpose: one column cannot carry a foreign key to six
            // different tables, and a rule whose thing is deleted is cleaned
            // up by the service rather than by the database.
            $table->uuid('scope_id')->nullable();
            $table->string('rule_key', 60);
            // The rule's own settings: hours, a window, a list of days.
            $table->json('value');
            $table->boolean('is_hard')->default(false);
            $table->unsignedSmallInteger('weight')->default(1);
            $table->boolean('is_active')->default(true);
            $table->uuid('created_by')->nullable();
            $table->timestamps();

            // The solver asks "what applies to this thing?", the screen asks
            // "what is there, in order".
            $table->index(['scope_type', 'scope_id'], 'sched_constraints_scope_idx');
            $table->index(['rule_key', 'is_active'], 'sched_constraints_rule_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduling_constraints');
    }
};
