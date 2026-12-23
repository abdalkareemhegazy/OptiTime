<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
 * Grading schemes (plan schema §5: `grading_schemes`, `grading_scale_items`;
 * proposal: "grading scales configurable per programme").
 *
 * The letter a mark earns used to be written into the mark sheet's code: A+
 * from 95, A from 90, and so on to F below 60. That scale becomes the default
 * scheme here, letter for letter, so every mark already entered keeps its
 * letter. A scheme also gives each letter its grade points (out of
 * `max_points`), whether it passes, counts in the GPA and earns the course's
 * hours, and carries the special codes a transcript uses (withdrawn,
 * incomplete, pass/fail, denied for absence, exempted).
 *
 * A programme may name its own scheme; one that names none uses the default.
 * "Only one default" is held by a generated column under a unique index, as
 * "only one current semester" is (roadmap §2).
 */
return new class extends Migration
{
    /** The scale the mark sheet used: [letter, from, to, points, ar, en]. */
    private const LETTERS = [
        ['A+', 95, 100, 4.00, 'ممتاز مرتفع', 'Excellent+'],
        ['A', 90, 94.99, 3.75, 'ممتاز', 'Excellent'],
        ['B+', 85, 89.99, 3.50, 'جيد جدًا مرتفع', 'Very good+'],
        ['B', 80, 84.99, 3.00, 'جيد جدًا', 'Very good'],
        ['C+', 75, 79.99, 2.50, 'جيد مرتفع', 'Good+'],
        ['C', 70, 74.99, 2.00, 'جيد', 'Good'],
        ['D+', 65, 69.99, 1.50, 'مقبول مرتفع', 'Pass+'],
        ['D', 60, 64.99, 1.00, 'مقبول', 'Pass'],
        ['F', 0, 59.99, 0.00, 'راسب', 'Fail'],
    ];

    /** [letter, ar, en, passing, in GPA, earns hours, points] */
    private const SPECIAL = [
        ['W', 'منسحب', 'Withdrawn', false, false, false, null],
        ['I', 'غير مكتمل', 'Incomplete', false, false, false, null],
        ['P', 'ناجح', 'Pass', true, false, true, null],
        ['NP', 'غير ناجح', 'No pass', false, false, false, null],
        ['FA', 'محروم', 'Denied (absence)', false, true, false, 0.00],
        ['EX', 'معفى', 'Exempted', true, false, true, null],
    ];

    public function up(): void
    {
        Schema::create('grading_schemes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name_ar', 100);
            $table->string('name_en', 100);
            $table->decimal('max_points', 3, 2)->default(4.00);
            $table->decimal('pass_mark', 5, 2)->default(50);
            $table->boolean('is_default')->default(false);
            // 1 on the default scheme, NULL elsewhere: one default at most.
            $table->tinyInteger('default_key')->nullable()->virtualAs('case when is_default = 1 then 1 end');
            $table->timestamps();
            $table->unique('default_key');
        });

        Schema::create('grading_scale_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('grading_scheme_id')->constrained('grading_schemes')->cascadeOnDelete();
            $table->string('letter', 3);
            // NULL for a special code, which no mark reaches.
            $table->decimal('min_mark', 5, 2)->nullable();
            $table->decimal('max_mark', 5, 2)->nullable();
            $table->decimal('grade_points', 3, 2)->nullable();
            $table->string('description_ar', 50)->nullable();
            $table->string('description_en', 50)->nullable();
            $table->boolean('is_passing');
            $table->boolean('counts_in_gpa');
            $table->boolean('counts_as_earned');
            $table->boolean('is_special')->default(false);
            $table->unsignedSmallInteger('sort');
            $table->unique(['grading_scheme_id', 'letter']);
        });

        Schema::table('programs', function (Blueprint $table) {
            // NULL: the default scheme. A scheme in use is not deleted (the controller refuses).
            $table->foreignUuid('grading_scheme_id')->nullable()->after('level_thresholds')
                ->constrained('grading_schemes')->nullOnDelete();
        });

        $now = now();
        $id = (string) Str::uuid();
        DB::table('grading_schemes')->insert([
            'id' => $id,
            'name_ar' => 'سلّم الدرجات المعتمد',
            'name_en' => 'Standard grading scale',
            'max_points' => 4.00,
            // The mark sheet has always failed a total below 60.
            'pass_mark' => 60,
            'is_default' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $sort = 0;
        foreach (self::LETTERS as [$letter, $from, $to, $points, $ar, $en]) {
            DB::table('grading_scale_items')->insert([
                'id' => (string) Str::uuid(),
                'grading_scheme_id' => $id,
                'letter' => $letter,
                'min_mark' => $from,
                'max_mark' => $to,
                'grade_points' => $points,
                'description_ar' => $ar,
                'description_en' => $en,
                'is_passing' => $from >= 60,
                'counts_in_gpa' => true,
                'counts_as_earned' => $from >= 60,
                'is_special' => false,
                'sort' => ++$sort,
            ]);
        }
        foreach (self::SPECIAL as [$letter, $ar, $en, $passing, $gpa, $earned, $points]) {
            DB::table('grading_scale_items')->insert([
                'id' => (string) Str::uuid(),
                'grading_scheme_id' => $id,
                'letter' => $letter,
                'min_mark' => null,
                'max_mark' => null,
                'grade_points' => $points,
                'description_ar' => $ar,
                'description_en' => $en,
                'is_passing' => $passing,
                'counts_in_gpa' => $gpa,
                'counts_as_earned' => $earned,
                'is_special' => true,
                'sort' => ++$sort,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('programs', function (Blueprint $table) {
            $table->dropForeign(['grading_scheme_id']);
            $table->dropColumn('grading_scheme_id');
        });
        Schema::dropIfExists('grading_scale_items');
        Schema::dropIfExists('grading_schemes');
    }
};
