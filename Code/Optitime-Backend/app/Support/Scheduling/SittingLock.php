<?php

namespace App\Support\Scheduling;

use App\Exceptions\BusinessRuleException;
use App\Models\ClassSession;

/**
 * Why a lecture on its date may not be changed now: before the migration,
 * in a closed term, over (or over today), or on a date waiting to be laid
 * again. The coordinator's changes and the substitutes share it.
 */
final class SittingLock
{
    /** `term_closed`, `past`, `being_laid`, or null when it may be changed. */
    public static function why(ClassSession $sitting): ?string
    {
        $status = $sitting->semester?->status;
        if (($status instanceof \BackedEnum ? $status->value : (string) $status) === 'closed') {
            return 'term_closed';
        }
        $today = now()->toDateString();
        $date = $sitting->date->toDateString();
        if ($date < $today || ($date === $today && substr((string) $sitting->end_time, 0, 5) <= now()->format('H:i'))) {
            return 'past';
        }
        if (! DatedSittings::covers((string) $sitting->semester_id, $date)) {
            return 'being_laid';
        }

        return null;
    }

    /** Refuses with the reason's error code when the sitting may not be changed. */
    public static function assertOpen(ClassSession $sitting): void
    {
        $locked = self::why($sitting);
        if ($locked !== null) {
            [$code, $status] = match ($locked) {
                'term_closed' => ['SES_TERM_CLOSED', 409],
                'past' => ['SES_PAST', 422],
                default => ['SES_BEING_LAID', 409],
            };
            throw BusinessRuleException::of($code, $status);
        }
    }
}
