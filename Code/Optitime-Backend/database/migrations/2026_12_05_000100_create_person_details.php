<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * A person's own record, beyond their account: for a teacher now, and for
 * any person the university keeps (App\Support\People\PersonDetails). Who
 * they are (their parents' names as their papers give them, gender, birth,
 * nationality, their identity document), how they are reached (a second
 * telephone, a personal e-mail; the first telephone is the account's), where
 * home is, whom to call in an emergency, and when they joined the
 * university. A student's own record stays on `students`.
 *
 * Everything is optional: a person is added without it and completed later.
 * The document's number is kept encrypted with the application key beside a
 * keyed hash, as a student's is, so that two people cannot share one while
 * the number stays unreadable in the database, its backups and the trail.
 *
 * And every degree a teacher holds (App\Models\InstructorDegree): its level,
 * its field, where it was given and when. The highest of them is the
 * teacher's `highest_degree`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('person_details', function (Blueprint $table) {
            $table->foreignUuid('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $table->string('father_name', 100)->nullable();
            $table->string('mother_name', 100)->nullable();
            $table->string('gender', 10)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('place_of_birth', 120)->nullable();
            $table->char('nationality', 2)->nullable();
            $table->string('id_document_type', 20)->nullable();
            $table->text('id_document_number')->nullable();
            $table->string('id_document_hash', 64)->nullable()->unique();
            $table->string('second_phone', 25)->nullable();
            $table->string('personal_email', 190)->nullable();
            $table->char('address_country', 2)->nullable();
            $table->string('address_city', 80)->nullable();
            $table->string('address_line', 190)->nullable();
            $table->string('emergency_name', 150)->nullable();
            $table->string('emergency_relation', 20)->nullable();
            $table->string('emergency_phone', 25)->nullable();
            $table->date('joined_on')->nullable();
            $table->timestamps();
        });

        Schema::create('instructor_degrees', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('instructor_id')->constrained('instructors')->cascadeOnDelete();
            $table->string('level', 20);
            $table->string('field', 150)->nullable();
            $table->string('institution', 150);
            $table->char('country', 2)->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instructor_degrees');
        Schema::dropIfExists('person_details');
    }
};
