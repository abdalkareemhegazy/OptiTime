<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
 * The database follows the ERD (asked on 7 December 2026): the record a
 * teacher or a member of the staff has beyond their account is the ERD's
 * `employees`.
 *
 * It was `person_details`, one row per person. The ERD keeps the same facts
 * as an employee's file: gender, birth date, nationality, the identity
 * number (encrypted, beside a keyed hash), the address and whom to call in
 * an emergency, and the day they were hired. They are moved there under the
 * ERD's names: `date_of_birth` is `birth_date`, `joined_on` is `hire_date`,
 * the document's number and hash are `national_id_encrypted` and
 * `national_id_hash`, the address is one `address` (country, city, line) and
 * the emergency contact one `emergency_contact` (name, relation, phone). What
 * the ERD does not name stays beside them: the parents' names, the place of
 * birth, the kind of document, a second telephone and a personal e-mail.
 * The ERD's columns of work not built yet (the position, the manager, the
 * kind of employment, marital status, the bank account, the end of service)
 * are there and empty. A student's record stays on `students`.
 *
 * Rolled back, the records go back to `person_details`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->unique()->constrained('users')->cascadeOnDelete();
            // The positions are part of the staff's work, not built yet.
            $table->uuid('position_id')->nullable();
            $table->foreignUuid('manager_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->text('national_id_encrypted')->nullable();
            $table->char('national_id_hash', 64)->nullable()->unique();
            $table->string('employment_type', 20)->nullable();
            $table->date('hire_date')->nullable();
            $table->string('gender', 6)->nullable();
            $table->date('birth_date')->nullable();
            $table->char('nationality', 2)->nullable();
            $table->string('marital_status', 15)->nullable();
            // country, city, line
            $table->json('address')->nullable();
            // name, relation, phone
            $table->json('emergency_contact')->nullable();
            $table->text('bank_account_encrypted')->nullable();
            $table->string('status', 15)->nullable();
            $table->date('termination_date')->nullable();
            $table->text('termination_reason')->nullable();
            // Beyond the ERD.
            $table->string('father_name', 100)->nullable();
            $table->string('mother_name', 100)->nullable();
            $table->string('place_of_birth', 120)->nullable();
            $table->string('id_document_type', 20)->nullable();
            $table->string('second_phone', 25)->nullable();
            $table->string('personal_email', 190)->nullable();
            $table->timestamps();
        });

        DB::table('person_details')->orderBy('user_id')->chunkById(500, function ($records) {
            DB::table('employees')->insert($records->map(fn (object $record) => [
                'id' => (string) Str::uuid7(),
                'user_id' => $record->user_id,
                'national_id_encrypted' => $record->id_document_number,
                'national_id_hash' => $record->id_document_hash,
                'hire_date' => $record->joined_on,
                'gender' => $record->gender,
                'birth_date' => $record->date_of_birth,
                'nationality' => $record->nationality,
                'address' => self::json(['country' => $record->address_country, 'city' => $record->address_city, 'line' => $record->address_line]),
                'emergency_contact' => self::json(['name' => $record->emergency_name, 'relation' => $record->emergency_relation, 'phone' => $record->emergency_phone]),
                'father_name' => $record->father_name,
                'mother_name' => $record->mother_name,
                'place_of_birth' => $record->place_of_birth,
                'id_document_type' => $record->id_document_type,
                'second_phone' => $record->second_phone,
                'personal_email' => $record->personal_email,
                'created_at' => $record->created_at,
                'updated_at' => $record->updated_at,
            ])->all());
        }, 'user_id');

        Schema::dropIfExists('person_details');
    }

    public function down(): void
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

        DB::table('employees')->orderBy('id')->chunkById(500, function ($records) {
            DB::table('person_details')->insert($records->map(function (object $record) {
                $address = json_decode((string) $record->address, true) ?: [];
                $emergency = json_decode((string) $record->emergency_contact, true) ?: [];

                return [
                    'user_id' => $record->user_id,
                    'father_name' => $record->father_name,
                    'mother_name' => $record->mother_name,
                    'gender' => $record->gender,
                    'date_of_birth' => $record->birth_date,
                    'place_of_birth' => $record->place_of_birth,
                    'nationality' => $record->nationality,
                    'id_document_type' => $record->id_document_type,
                    'id_document_number' => $record->national_id_encrypted,
                    'id_document_hash' => $record->national_id_hash,
                    'second_phone' => $record->second_phone,
                    'personal_email' => $record->personal_email,
                    'address_country' => $address['country'] ?? null,
                    'address_city' => $address['city'] ?? null,
                    'address_line' => $address['line'] ?? null,
                    'emergency_name' => $emergency['name'] ?? null,
                    'emergency_relation' => $emergency['relation'] ?? null,
                    'emergency_phone' => $emergency['phone'] ?? null,
                    'joined_on' => $record->hire_date,
                    'created_at' => $record->created_at,
                    'updated_at' => $record->updated_at,
                ];
            })->all());
        });

        Schema::dropIfExists('employees');
    }

    /**
     * The parts of one value that are given, as JSON, or nothing when none is:
     * a part left out reads as nothing in SQL too (MySQL reads a JSON null as
     * the word "null").
     */
    private static function json(array $parts): ?string
    {
        $given = array_filter($parts, fn ($part) => $part !== null && $part !== '');

        return $given === [] ? null : json_encode($given, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
};
