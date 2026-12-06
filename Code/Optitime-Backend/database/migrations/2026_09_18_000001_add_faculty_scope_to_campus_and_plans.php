<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which college a room, a piece of equipment or a timetable belongs to.
 *
 * Until now the campus was one undivided pool and a generated week always
 * covered the whole institution, so a coordinator could neither ask for one
 * faculty's timetable nor see that faculty's rooms on their own.
 *
 * The column is nullable everywhere and that is the point: null means shared.
 * A lecture hall used by everyone, a projector from the central store and a
 * timetable covering the whole university all keep null, which is what every
 * existing row becomes, so nothing that works today changes meaning.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['rooms', 'resources'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->foreignUuid('faculty_id')->nullable()->after('type')
                    ->constrained('faculties')->nullOnDelete();
            });
        }

        Schema::table('semester_schedule_plans', function (Blueprint $table) {
            // The scope the plan was generated under. A plan for one faculty is
            // complete when that faculty's sessions are placed, not when the
            // whole university's are.
            $table->foreignUuid('faculty_id')->nullable()->after('semester_id')
                ->constrained('faculties')->nullOnDelete();
        });
    }

    public function down(): void
    {
        foreach (['rooms', 'resources', 'semester_schedule_plans'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('faculty_id');
            });
        }
    }
};
