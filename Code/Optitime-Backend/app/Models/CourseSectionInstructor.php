<?php

namespace App\Models;

use App\Observers\SectionAssignmentNotificationObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A teacher on a section (Phase 6, step 4: with a role and a load share).
 *
 * The primary teacher carries the section's lectures: every lecture placed
 * for the section hangs off this row. Co-instructors and assistants are on
 * the same lectures, kept free for them by the engines and shown in their
 * week. The load share is how much of the section's weekly hours counts
 * towards the teacher's load: 1 in full, 0.5 for half.
 */
#[ObservedBy([SectionAssignmentNotificationObserver::class])]
class CourseSectionInstructor extends Model
{
    use HasUuids;

    protected $table = 'course_section_instructors';

    public $incrementing = false;

    protected $keyType = 'string';

    const UPDATED_AT = null;

    public const ROLES = ['primary', 'co_instructor', 'assistant'];

    protected $fillable = ['section_id', 'instructor_id', 'role', 'load_share'];

    protected $casts = [
        'load_share' => 'float',
    ];

    protected static function booted(): void
    {
        // Added without a role (the courses screen, a seeder), a teacher is the
        // primary one when the section has none yet, else a co-instructor.
        static::creating(function (CourseSectionInstructor $assignment) {
            if ($assignment->role !== null) {
                return;
            }
            $hasPrimary = self::query()
                ->where('section_id', $assignment->section_id)
                ->where('role', 'primary')
                ->exists();
            $assignment->role = $hasPrimary ? 'co_instructor' : 'primary';
        });
    }

    /**
     * Gives a section whose primary teacher left a new one: the longest
     * standing of those still on it. Does nothing before the migration, or
     * when the section has a primary teacher or no teacher at all.
     */
    public static function ensurePrimary(string $sectionId): void
    {
        $assignments = self::query()
            ->where('section_id', $sectionId)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
        if ($assignments->isEmpty() || $assignments->contains('role', 'primary')) {
            return;
        }
        $assignments->first()->update(['role' => 'primary']);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(CourseSection::class, 'section_id');
    }

    public function instructor(): BelongsTo
    {
        return $this->belongsTo(Instructor::class);
    }

    public function scheduleSessions(): HasMany
    {
        return $this->hasMany(ScheduleSession::class, 'section_instructor_id');
    }
}
