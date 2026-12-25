<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * A student's own record (Phase 7, brought forward): gender, date and place of
 * birth, nationality, local or international, an identity document, the home
 * address, a guardian to call, and the certificate they were admitted on (its
 * kind, year, score and scale, country and school).
 *
 * Every column is optional and starts empty; nothing already there changes.
 * Students already enrolled are completed on the students screen or through
 * the import. The identity document's number is written encrypted with the
 * application key (App\Support\Students\StudentDetails), beside a keyed hash
 * that keeps two students from sharing one document.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'gender', 'date_of_birth', 'place_of_birth', 'nationality', 'residency',
        'id_document_type', 'id_document_number', 'id_document_hash',
        'address_country', 'address_city', 'address_line',
        'guardian_name', 'guardian_relation', 'guardian_phone',
        'certificate_type', 'certificate_year', 'certificate_score', 'certificate_score_max',
        'certificate_country', 'certificate_institution',
    ];

    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->string('gender', 6)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('place_of_birth', 120)->nullable();
            $table->char('nationality', 2)->nullable();
            $table->string('residency', 15)->nullable();

            $table->string('id_document_type', 15)->nullable();
            $table->text('id_document_number')->nullable();
            $table->char('id_document_hash', 64)->nullable();

            $table->char('address_country', 2)->nullable();
            $table->string('address_city', 80)->nullable();
            $table->string('address_line', 190)->nullable();

            $table->string('guardian_name', 150)->nullable();
            $table->string('guardian_relation', 15)->nullable();
            $table->string('guardian_phone', 20)->nullable();

            $table->string('certificate_type', 30)->nullable();
            $table->unsignedSmallInteger('certificate_year')->nullable();
            $table->decimal('certificate_score', 8, 2)->nullable();
            $table->decimal('certificate_score_max', 8, 2)->nullable();
            $table->char('certificate_country', 2)->nullable();
            $table->string('certificate_institution', 150)->nullable();

            $table->unique('id_document_hash', 'students_id_document_hash_unique');
            $table->index('residency', 'students_residency_index');
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropUnique('students_id_document_hash_unique');
            $table->dropIndex('students_residency_index');
        });
        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn(self::COLUMNS);
        });
    }
};
