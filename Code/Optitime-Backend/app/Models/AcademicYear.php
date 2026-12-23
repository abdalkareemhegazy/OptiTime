<?php

namespace App\Models;

use App\Support\Calendar\TermCalendar;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * An academic year, "2026/2027" (plan: `academic_years`).
 *
 * It holds the year's semesters, which lie within its days. One year is the
 * current one: the year of the current semester, whenever there is one. The
 * database holds that too: `current_key` is 1 for the current year and NULL
 * for every other, under a unique index (NULLs never collide).
 */
class AcademicYear extends Model
{
    use HasUuids;

    protected $fillable = ['code', 'starts_on', 'ends_on', 'is_current'];

    protected $hidden = ['current_key'];

    protected $casts = [
        'starts_on' => 'date',
        'ends_on' => 'date',
        'is_current' => 'boolean',
    ];

    public function semesters(): HasMany
    {
        return $this->hasMany(Semester::class);
    }

    public static function current(): ?self
    {
        return self::query()->where('is_current', true)->first();
    }

    /**
     * Makes this the current year. Every other one is switched off first, in
     * the same transaction, so the unique index never sees two.
     *
     * @return int how many other years were switched off
     */
    public function makeCurrent(): int
    {
        return DB::transaction(function () {
            $off = self::query()
                ->where('id', '!=', $this->id)
                ->where('is_current', true)
                ->update(['is_current' => false, 'updated_at' => now()]);
            if (! $this->is_current) {
                $this->forceFill(['is_current' => true])->save();
            }

            return (int) $off;
        });
    }

    /**
     * The year with this code, made with the usual September-to-August days
     * when there is none yet (seeders, and the semesters written before years
     * existed).
     */
    public static function forCode(string $code): self
    {
        [$startsOn, $endsOn] = TermCalendar::defaultYearRange($code);

        return self::query()->firstOrCreate(['code' => $code], ['starts_on' => $startsOn, 'ends_on' => $endsOn]);
    }

    /** Whether the days from `$from` to `$to` lie within this year. */
    /**
     * The year as the screens list it, with its terms counted when they were
     * (`withCount('semesters')`).
     *
     * @return array<string, mixed>
     */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'starts_on' => $this->starts_on?->toDateString(),
            'ends_on' => $this->ends_on?->toDateString(),
            'is_current' => (bool) $this->is_current,
            'semesters_count' => (int) ($this->semesters_count ?? 0),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    public function covers(string $from, string $to): bool
    {
        return $from >= $this->starts_on->toDateString() && $to <= $this->ends_on->toDateString();
    }
}
