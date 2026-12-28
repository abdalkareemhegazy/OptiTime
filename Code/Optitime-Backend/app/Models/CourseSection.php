<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A section of a course in a term (Phase 6, step 4; v1's sections served
 * every term): its component (theory, lab or tutorial) and number, the
 * theory section a lab or tutorial is tied to, its seats, how it is taught
 * (in person, online or blended, and in which language), who may take it
 * (programmes, years, gender), where it stands (planned, open, closed or
 * cancelled), and its teachers, each with a role and a load share.
 *
 * `section_type` stays the kind of room it needs (`room` or `lab`), which
 * the engines and every v1 screen read; it follows the component.
 */
class CourseSection extends Model
{
    use HasUuids;

    protected $table = 'course_sections';

    public $incrementing = false;

    protected $keyType = 'string';

    public const COMPONENTS = ['theory', 'lab', 'tutorial'];

    public const STATUSES = ['planned', 'open', 'closed', 'cancelled'];

    /** The statuses set by hand; a section is cancelled and restored on its own. */
    public const SETTABLE_STATUSES = ['planned', 'open', 'closed'];

    public const DELIVERY_MODES = ['in_person', 'online', 'blended'];

    public const LANGUAGES = ['ar', 'en'];

    public const GENDERS = ['male', 'female'];

    /** Seats a section may have. */
    public const MAX_CAPACITY = 1000;

    protected $fillable = [
        'course_id', 'section_name', 'section_type', 'capacity',
        // How this section's week is shaped; null leaves it to the course's
        // weekly hours and the default lecture length.
        'meetings_per_week', 'meeting_minutes',
        'semester_id', 'course_offering_id', 'component', 'section_number', 'parent_section_id',
        'delivery_mode', 'language', 'restrictions', 'status', 'cancelled_reason', 'notes',
    ];

    protected $casts = [
        'restrictions' => 'array',
        'capacity' => 'integer',
    ];

    /**
     * The status a section starts in, from where its term stands: planned
     * while the term is planned and timetabled, open during registration,
     * closed after (as the step 4 migration set the sections it moved).
     */
    public static function statusForTerm(?Semester $term): string
    {
        $phase = $term?->status instanceof \BackedEnum ? $term->status->value : (string) ($term?->status ?? 'planning');

        return match ($phase) {
            'planning', 'scheduling' => 'planned',
            'registration' => 'open',
            default => 'closed',
        };
    }

    /** The kind of room a component needs. */
    public static function roomTypeFor(string $component): string
    {
        return $component === 'lab' ? 'lab' : 'room';
    }

    /** The next free number for a component in a course's term: 01, 02… for theory, L1… for labs, T1… for tutorials. */
    public static function nextNumber(string $courseId, ?string $semesterId, string $component): string
    {
        $taken = self::query()
            ->where('course_id', $courseId)
            ->where('semester_id', $semesterId)
            ->where('component', $component)
            ->pluck('section_number')
            ->map(fn ($n) => (string) $n)
            ->all();
        for ($n = 1; ; $n++) {
            $number = match ($component) {
                'lab' => 'L'.$n,
                'tutorial' => 'T'.$n,
                default => str_pad((string) $n, 2, '0', STR_PAD_LEFT),
            };
            if (! in_array($number, $taken, true)) {
                return $number;
            }
        }
    }

    /**
     * A course's category follows its sections: a lab section on a
     * theoretical course, or a classroom one on a practical course, makes it
     * mixed. The course screen checks the category it is given; this keeps
     * every other way a section is made (the section endpoints, imports,
     * seeders) from leaving the two at odds.
     */
    protected static function booted(): void
    {
        static::creating(function (CourseSection $section) {
            // Made the v1 way (a course and a kind of room), it still lands in a term.
            $section->component ??= $section->section_type === 'lab' ? 'lab' : 'theory';
            if ($section->course_offering_id !== null && $section->semester_id === null) {
                $section->semester_id = CourseOffering::query()->whereKey($section->course_offering_id)->value('semester_id');
            }
            $section->semester_id ??= Semester::query()->where('is_active', true)->value('id');
            if ($section->status === null && $section->semester_id !== null) {
                $section->status = self::statusForTerm(Semester::query()->find($section->semester_id));
            }
            if ($section->course_offering_id === null && $section->semester_id !== null) {
                $section->course_offering_id = CourseOffering::query()
                    ->where('course_id', $section->course_id)
                    ->where('semester_id', $section->semester_id)
                    ->value('id');
            }
            $section->section_number ??= self::nextNumber((string) $section->course_id, $section->semester_id, $section->component);
        });

        // The component and the kind of room move together: whichever was
        // changed decides the other (the courses screen still switches a
        // section between classroom and lab).
        static::saving(function (CourseSection $section) {
            if ($section->isDirty('component') && $section->component !== null) {
                $section->section_type = self::roomTypeFor((string) $section->component);
            } elseif ($section->isDirty('section_type')) {
                $section->component = match (true) {
                    $section->section_type === 'lab' => 'lab',
                    $section->component === 'tutorial' => 'tutorial',
                    default => 'theory',
                };
            }
        });

        static::saved(function (CourseSection $section) {
            $course = Course::query()->find($section->course_id);
            if ($course && ! in_array((string) $section->section_type, Course::sectionTypesFor((string) $course->category), true)) {
                $course->forceFill(['category' => 'mixed'])->saveQuietly();
            }
        });
    }

    /** The sections of one term (all of a course's before the migration, as v1 had them). */
    public function scopeInTerm(Builder $query, ?string $semesterId): Builder
    {
        return $query->where('course_sections.semester_id', $semesterId);
    }

    /** Sections that are taught: not cancelled. */
    public function scopeLive(Builder $query): Builder
    {
        return $query->where('course_sections.status', '!=', 'cancelled');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    public function offering(): BelongsTo
    {
        return $this->belongsTo(CourseOffering::class, 'course_offering_id');
    }

    /** The theory section a lab or tutorial is tied to. */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_section_id');
    }

    /** The labs and tutorials tied to this section. */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_section_id');
    }

    public function sectionInstructors(): HasMany
    {
        return $this->hasMany(CourseSectionInstructor::class, 'section_id');
    }

    public function instructors()
    {
        return $this->belongsToMany(Instructor::class, 'course_section_instructors', 'section_id', 'instructor_id');
    }
}
