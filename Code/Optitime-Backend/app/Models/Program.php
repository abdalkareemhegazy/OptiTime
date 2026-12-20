<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A degree a department awards, and what it takes to earn it.
 *
 * `level_thresholds` are the completed hours at which each year of study
 * begins, lowest first and starting at nought: [0, 33, 66, 99] is a four-year
 * programme where a student with 70 hours is in their third year. The number
 * of thresholds is the number of years a student is counted in.
 */
class Program extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public const DEGREE_LEVELS = ['diploma', 'bachelor', 'master', 'phd'];

    /** The code's first part for each degree: BSC-SE, MSC-SE. */
    public const CODE_PREFIXES = [
        'diploma' => 'DIP',
        'bachelor' => 'BSC',
        'master' => 'MSC',
        'phd' => 'PHD',
    ];

    /** Letters, digits and dashes, starting with a letter or digit. */
    public const CODE_PATTERN = '/^[A-Z0-9][A-Z0-9-]*$/';

    public const MAX_HOURS = 400;

    public const MAX_SEMESTERS = 30;

    public const MAX_LEVELS = 12;

    protected $fillable = [
        'department_id', 'code', 'name_ar', 'name_en', 'degree_level',
        'total_credit_hours', 'duration_semesters', 'max_duration_semesters',
        'level_thresholds', 'grading_scheme_id', 'is_active',
    ];

    protected $casts = [
        'total_credit_hours' => 'integer',
        'duration_semesters' => 'integer',
        'max_duration_semesters' => 'integer',
        'level_thresholds' => 'array',
        'is_active' => 'boolean',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** Its grading scheme; none means the default. */
    public function gradingScheme(): BelongsTo
    {
        return $this->belongsTo(GradingScheme::class);
    }

    /** Its study plans: drafts, the active one for each admission year, and retired ones. */
    public function studyPlans(): HasMany
    {
        return $this->hasMany(StudyPlan::class);
    }

    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }

    /** The year of study a student with these completed hours is in. */
    public function levelFor(int $hours): int
    {
        return self::levelFrom($this->level_thresholds ?? [0], $hours);
    }

    /** @param  array<int, int|string>  $thresholds */
    public static function levelFrom(array $thresholds, int $hours): int
    {
        $level = 0;
        foreach ($thresholds as $threshold) {
            if ($hours >= (int) $threshold) {
                $level++;
            }
        }

        return max(1, $level);
    }

    /**
     * The years spread evenly over the hours: 132 hours in four years begin
     * at 0, 33, 66 and 99.
     *
     * @return list<int>
     */
    public static function evenThresholds(int $hours, int $years): array
    {
        $years = max(1, min(self::MAX_LEVELS, $years));
        $thresholds = [];
        for ($year = 0; $year < $years; $year++) {
            $thresholds[] = (int) round($hours * $year / $years);
        }

        return $thresholds;
    }

    /**
     * Why a set of thresholds cannot be used, or null when it can: it starts
     * at nought, rises, and stays below the programme's hours.
     *
     * @param  mixed  $thresholds
     */
    public static function thresholdsProblem($thresholds, int $totalHours): ?string
    {
        if (! is_array($thresholds) || $thresholds === [] || ! array_is_list($thresholds)) {
            return 'shape';
        }
        if (count($thresholds) > self::MAX_LEVELS) {
            return 'too_many';
        }
        $previous = null;
        foreach ($thresholds as $index => $value) {
            if (! is_int($value) && ! (is_string($value) && ctype_digit($value))) {
                return 'shape';
            }
            $value = (int) $value;
            if ($index === 0 && $value !== 0) {
                return 'first_not_zero';
            }
            if ($previous !== null && $value <= $previous) {
                return 'not_rising';
            }
            if ($index > 0 && $value >= $totalHours) {
                return 'beyond_total';
            }
            $previous = $value;
        }

        return null;
    }

    /**
     * The programme a student of this department is put in when none is
     * named: the department's only open programme. With several open, or
     * none, the choice is left to a person.
     */
    public static function soleOpenFor(?string $departmentId): ?self
    {
        if (! $departmentId) {
            return null;
        }
        $open = self::query()->where('department_id', $departmentId)->where('is_active', true)->limit(2)->get();

        return $open->count() === 1 ? $open->first() : null;
    }

    /** A code of the usual shape (BSC-SE), numbered when something already uses it. */
    public static function suggestCode(string $degreeLevel, string $departmentCode, ?string $ignoreId = null): string
    {
        $prefix = self::CODE_PREFIXES[$degreeLevel] ?? 'BSC';
        $letters = preg_replace('/[^A-Z0-9]/', '', strtoupper($departmentCode)) ?: 'DEPT';
        $base = substr($prefix.'-'.$letters, 0, 18);
        $code = $base;
        for ($n = 2; self::query()->where('code', $code)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists(); $n++) {
            $code = $base.$n;
        }

        return $code;
    }
}
