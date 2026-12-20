<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A teacher's or a staff member's own record beyond their account (the ERD's
 * `employees`; read and written through App\Support\People\PersonDetails):
 * who they are, how they are reached, where home is, whom to call, and when
 * they were hired. The identity number is written by PersonDetails::fill
 * only, encrypted, with its hash. The ERD's columns of work not built yet
 * (position, manager, kind of employment, marital status, bank account, end
 * of service) stay empty.
 */
class Employee extends Model
{
    use HasUuids;

    protected $fillable = [
        'user_id', 'gender', 'birth_date', 'nationality', 'hire_date', 'address', 'emergency_contact',
        'father_name', 'mother_name', 'place_of_birth', 'second_phone', 'personal_email',
    ];

    protected $casts = [
        'birth_date' => 'date:Y-m-d',
        'hire_date' => 'date:Y-m-d',
        'termination_date' => 'date:Y-m-d',
        'address' => 'array',
        'emergency_contact' => 'array',
        'national_id_encrypted' => 'encrypted',
        'bank_account_encrypted' => 'encrypted',
    ];

    protected $hidden = ['national_id_encrypted', 'national_id_hash', 'bank_account_encrypted'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
