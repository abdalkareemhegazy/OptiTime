<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Student extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'user_id', 'university_number', 'completed_hours', 'year_level', 'study_status',
    ];

    protected $casts = [
        'completed_hours' => 'integer',
        'year_level' => 'integer',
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

    /** Roster rows: the sessions this student sits on, and their marks. */
    public function sessionRows(): HasMany
    {
        return $this->hasMany(ScheduleSessionStudent::class, 'student_id', 'user_id');
    }
}
