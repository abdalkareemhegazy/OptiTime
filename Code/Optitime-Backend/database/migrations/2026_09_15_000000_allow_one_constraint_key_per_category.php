<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One rule key can be both a wall and a preference.
 *
 * "Max daily lectures" is the clearest case: the number is a cap the solver can
 * either enforce outright (hard) or merely lean towards (soft, with a weight),
 * and it reads both rows. The unique index covered only (setting, key), so the
 * two rows could not coexist and saving the full set of rules failed with a
 * database error. The category belongs in the key.
 */
return new class extends Migration
{
    public function up(): void
    {
        /*
         * The order matters on MySQL. The foreign key on schedule_setting_id
         * needs an index leading with that column, and ssc_setting_key_uniq was
         * the index doing that job — dropping it first leaves the key
         * unsupported and the statement is refused outright (error 1553). The
         * replacement leads with the same column, so it is put in place first
         * and takes the job over; only then can the old one go.
         *
         * Two separate calls, so these are two statements in that order rather
         * than one ALTER the driver is free to arrange as it likes.
         */
        Schema::table('schedule_setting_constraints', function (Blueprint $table) {
            $table->unique(
                ['schedule_setting_id', 'category', 'constraint_key'],
                'ssc_setting_cat_key_uniq'
            );
        });

        Schema::table('schedule_setting_constraints', function (Blueprint $table) {
            $table->dropUnique('ssc_setting_key_uniq');
        });
    }

    public function down(): void
    {
        /*
         * The same order in reverse. Note that going back is only possible
         * while no rule key is stored under two categories — which is the very
         * thing this migration exists to allow — so a rollback after the rules
         * have been saved will refuse the narrower index, as it should.
         */
        Schema::table('schedule_setting_constraints', function (Blueprint $table) {
            $table->unique(['schedule_setting_id', 'constraint_key'], 'ssc_setting_key_uniq');
        });

        Schema::table('schedule_setting_constraints', function (Blueprint $table) {
            $table->dropUnique('ssc_setting_cat_key_uniq');
        });
    }
};
