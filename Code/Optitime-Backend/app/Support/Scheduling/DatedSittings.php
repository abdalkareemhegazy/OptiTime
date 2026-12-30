<?php

namespace App\Support\Scheduling;

use App\Models\ClassSession;
use App\Models\ClassSessionBuild;
use App\Models\ScheduleSession;
use App\Models\Semester;
use Carbon\CarbonImmutable;

/**
 * Whether a term's dated sittings (Phase 6, step 9) can be read for a date:
 * the term laid on its dates, and that date not waiting to be laid again. A
 * version published, a holiday or an exam period added mark the dates from
 * then on; the next build, within the minute, lays them.
 *
 * The readers of a date — a room's day, the free rooms, the calendar, a
 * lecture's sittings — read the sittings where they can, so a lecture the
 * coordinator moved or called off shows everywhere, and the weekly timetable
 * with its decisions where they cannot (before the migration, before the
 * first build, and while dates wait to be laid again).
 */
final class DatedSittings
{
    /** Whether the sittings of a term can be read for a date. */
    public static function covers(Semester|string|null $term, string $date): bool
    {
        $until = self::readableBefore($term);

        return $until !== false && ($until === null || CarbonImmutable::parse($date)->toDateString() < $until);
    }

    /**
     * The part of the dates between two a term's sittings can be read for,
     * from the first: null when none.
     *
     * @return array{0: string, 1: string}|null
     */
    public static function readable(Semester|string|null $term, string $from, string $to): ?array
    {
        $until = self::readableBefore($term);
        $from = CarbonImmutable::parse($from)->toDateString();
        $to = CarbonImmutable::parse($to)->toDateString();
        if ($until === false || $to < $from) {
            return null;
        }
        if ($until !== null && $until <= $to) {
            $to = CarbonImmutable::parse($until)->subDay()->toDateString();
        }

        return $to < $from ? null : [$from, $to];
    }

    /** A weekly lecture's sitting on a date, when its term is laid there: null when not (or not held then). */
    public static function regular(ScheduleSession $lecture, string $date): ?ClassSession
    {
        $date = CarbonImmutable::parse($date)->toDateString();
        $lecture->loadMissing('plan:id,semester_id');
        $termId = $lecture->plan?->semester_id;
        if ($termId === null || ! self::covers((string) $termId, $date)) {
            return null;
        }

        return ClassSession::query()->where('regular_key', ClassSession::regularKey((string) $lecture->id, $date))->first();
    }

    /**
     * The date a term's sittings stop being readable at: null when every
     * date can be read, false when none can.
     */
    public static function readableBefore(Semester|string|null $term): string|false|null
    {
        $termId = $term instanceof Semester ? (string) $term->id : (string) $term;
        if ($termId === '') {
            return false;
        }
        $build = ClassSessionBuild::query()->where('semester_id', $termId)->first(['built_at', 'stale_from']);
        if ($build === null || $build->built_at === null) {
            return false;
        }

        return $build->stale_from?->toDateString();
    }
}
