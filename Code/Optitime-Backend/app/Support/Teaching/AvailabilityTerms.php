<?php

namespace App\Support\Teaching;

use App\Enums\SemesterStatus;
use App\Enums\WindowType;
use App\Exceptions\BusinessRuleException;
use App\Models\Semester;
use App\Services\Calendar\WindowService;
use Illuminate\Support\Collection;

/**
 * The terms availability is given for (Phase 6, step 2), and whether a term
 * takes it now.
 *
 * A teacher gives their week for the term being planned. A term takes it
 * while it is not closed and:
 * - when it has availability windows of its own, while one of them runs;
 * - when it has none, as long as no other term is collecting availability
 *   through windows of its own: academic affairs says which term is being
 *   collected, and when, simply by giving it a window. With no window
 *   anywhere, availability is open, as it always was.
 */
final class AvailabilityTerms
{
    /** @return Collection<int, Semester> the terms that are not closed, earliest first */
    public static function open(): Collection
    {
        return Semester::query()
            ->where('status', '!=', SemesterStatus::Closed->value)
            ->orderBy('start_date')
            ->get();
    }

    /**
     * Whether a term takes availability now, and if not why.
     *
     * @return array{open: bool, reason: string|null, window: array<string, mixed>}
     */
    public static function entry(Semester $term): array
    {
        $windows = app(WindowService::class);
        $own = $windows->stateOf($term, WindowType::Availability);
        if ($term->status === SemesterStatus::Closed->value) {
            return ['open' => false, 'reason' => 'closed', 'window' => $own];
        }
        if ($own['guarded']) {
            return ['open' => $own['open'], 'reason' => $own['open'] ? null : 'window', 'window' => $own];
        }
        // No window of its own: closed while another term is being collected through its windows.
        $across = $windows->stateAcross(WindowType::Availability);
        if ($across['guarded']) {
            return ['open' => false, 'reason' => 'elsewhere', 'window' => $across];
        }

        return ['open' => true, 'reason' => null, 'window' => $own];
    }

    /**
     * The term a screen opens on: the first that takes availability now, else
     * the first being planned, else the current one, else the first not closed.
     */
    public static function target(): ?Semester
    {
        $terms = self::open();
        if ($terms->isEmpty()) {
            return null;
        }

        return $terms->first(fn (Semester $term) => self::entry($term)['open'])
            ?? $terms->first(fn (Semester $term) => in_array($term->status, [SemesterStatus::Planning->value, SemesterStatus::Scheduling->value], true))
            ?? $terms->firstWhere('is_active', true)
            ?? $terms->first();
    }

    /** The term asked for, or the one a screen opens on; 404 for one that does not exist. */
    public static function resolve(?string $semesterId): ?Semester
    {
        if ($semesterId !== null && $semesterId !== '') {
            return Semester::query()->findOrFail($semesterId);
        }

        return self::target();
    }

    /**
     * Refuses a change when the term does not take availability now, saying why.
     *
     * @throws BusinessRuleException
     */
    public static function assertOpen(Semester $term): void
    {
        $entry = self::entry($term);
        if ($entry['open']) {
            return;
        }
        $window = $entry['window'];

        throw match ($entry['reason']) {
            'closed' => BusinessRuleException::of('AVL_TERM_CLOSED', 409, details: ['semester_id' => (string) $term->id]),
            'elsewhere' => BusinessRuleException::of('AVL_TERM_NOT_COLLECTING', 409, details: [
                'semester_id' => (string) $term->id,
                'collecting' => $window['current']['semester'] ?? $window['next']['semester'] ?? null,
            ]),
            default => BusinessRuleException::of('GEN_WINDOW_CLOSED', 403, details: [
                'window' => WindowType::Availability->value,
                'semester_id' => (string) $term->id,
                'opens_at' => $window['next']['starts_at'] ?? null,
                'closed_at' => $window['last']['ends_at'] ?? null,
            ]),
        };
    }

    /** @return array<string, mixed> a term, as the availability screens name it */
    public static function present(Semester $term): array
    {
        $entry = self::entry($term);

        return [
            'id' => (string) $term->id,
            'code' => (string) $term->code,
            'name_ar' => (string) $term->name_ar,
            'name_en' => (string) $term->name_en,
            'status' => (string) $term->status,
            'is_active' => (bool) $term->is_active,
            'start_date' => $term->start_date?->format('Y-m-d'),
            'end_date' => $term->end_date?->format('Y-m-d'),
            'entry' => [
                'open' => $entry['open'],
                'reason' => $entry['reason'],
                'closes_at' => $entry['window']['current']['ends_at'] ?? null,
                'opens_at' => $entry['window']['next']['starts_at'] ?? null,
                'closed_at' => $entry['window']['last']['ends_at'] ?? null,
                'collecting' => $entry['reason'] === 'elsewhere'
                    ? ($entry['window']['current']['semester'] ?? $entry['window']['next']['semester'] ?? null)
                    : null,
            ],
        ];
    }
}
