<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Student extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'user_id', 'program_id', 'university_number', 'completed_hours', 'year_level', 'study_status',
        // The student's own record (App\Support\Students\StudentDetails). The
        // identity document is written by StudentDetails::fill only, with its hash.
        'gender', 'date_of_birth', 'place_of_birth', 'nationality', 'residency',
        'address_country', 'address_city', 'address_line',
        'guardian_name', 'guardian_relation', 'guardian_phone',
        'certificate_type', 'certificate_year', 'certificate_score', 'certificate_score_max',
        'certificate_country', 'certificate_institution',
    ];

    protected $casts = [
        'completed_hours' => 'integer',
        'year_level' => 'integer',
        'date_of_birth' => 'date:Y-m-d',
        'certificate_year' => 'integer',
        'certificate_score' => 'decimal:2',
        'certificate_score_max' => 'decimal:2',
        'id_document_number' => 'encrypted',
    ];

    /**
     * Personal data never leaves with the model by accident: the session
     * payload and any other place that serialises a student get none of it.
     * The students screen sends what it needs explicitly (StudentDetails::present).
     */
    protected $hidden = [
        'gender', 'date_of_birth', 'place_of_birth', 'nationality', 'residency',
        'id_document_type', 'id_document_number', 'id_document_hash',
        'address_country', 'address_city', 'address_line',
        'guardian_name', 'guardian_relation', 'guardian_phone',
        'certificate_type', 'certificate_year', 'certificate_score', 'certificate_score_max',
        'certificate_country', 'certificate_institution',
    ];

    protected static function booted(): void
    {
        // A student signs in with their university number as well as their
        // e-mail, and is a student account wherever the account was made
        // (the students screen, registration, a seeder).
        static::saved(function (self $student): void {
            $user = $student->user()->first();
            if (! $user) {
                return;
            }

            $number = trim((string) $student->university_number);
            $changes = [];
            if ($user->user_type !== 'student') {
                $changes['user_type'] = 'student';
            }
            if ($number !== '' && $user->username !== $number
                && User::query()->where('username', $number)->whereKeyNot($user->id)->doesntExist()) {
                $changes['username'] = $number;
            }
            if ($changes !== []) {
                $user->forceFill($changes)->saveQuietly();
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** The degree they are reading for, under their department. */
    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }
}
