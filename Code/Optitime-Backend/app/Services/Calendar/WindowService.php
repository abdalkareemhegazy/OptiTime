<?php

namespace App\Services\Calendar;

use App\Enums\SemesterStatus;
use App\Enums\WindowType;
use App\Exceptions\BusinessRuleException;
use App\Models\Semester;
use App\Models\SemesterWindow;
use App\Support\Calendar\WindowKind;
use DateTimeInterface;
use Illuminate\Support\Collection;

/**
 * Whether a kind of work is open now (plan: `WindowService`).
 *
 * Work is restricted only once there is a window of its kind at all: with
 * none, it is open as it always was. With one or more, it is open only while
 * a switched-on window of that kind runs. That keeps every screen working on
 * an installation that has set no windows, and lets academic affairs close a
 * kind of work simply by giving it a window.
 *
 * Some work belongs to one semester — marks are entered for a term's
 * sittings, so its windows are that term's. Other work is done once for
 * whichever term is coming: a teacher's availability is entered while the
 * next term is being planned, when the last one is still current. Such work
 * is asked "across" the terms that are not closed.
 */
final class WindowService
{
    /**
     * Where a kind of work stands for one semester.
     *
     * @return array{type: string, guarded: bool, open: bool, current: array<string, mixed>|null, next: array<string, mixed>|null, last: array<string, mixed>|null}
     */
    public function stateOf(?Semester $semester, WindowType|string $type, ?DateTimeInterface $at = null): array
    {
        $code = self::code($type);
        $windows = $semester
            ? SemesterWindow::query()->with('semester')->where('semester_id', $semester->id)->where('type', $code)->orderBy('starts_at')->get()
            : collect();

        return $this->state($windows, $code, $at ?? now());
    }

    /**
     * Where a kind of work stands across every semester that is not closed.
     *
     * @return array{type: string, guarded: bool, open: bool, current: array<string, mixed>|null, next: array<string, mixed>|null, last: array<string, mixed>|null}
     */
    public function stateAcross(WindowType|string $type, ?DateTimeInterface $at = null): array
    {
        $code = self::code($type);
        $windows = SemesterWindow::query()
            ->with('semester')
            ->where('type', $code)
            ->whereHas('semester', fn ($q) => $q->where('status', '!=', SemesterStatus::Closed->value))
            ->orderBy('starts_at')
            ->get();

        return $this->state($windows, $code, $at ?? now());
    }

    /**
     * Refuses the work when every window of its kind is shut
     * (`GEN_WINDOW_CLOSED`, 403), saying when the next one opens or when the
     * last one closed. With a semester, that semester's windows are asked;
     * without one, those of every semester that is not closed.
     *
     * @throws BusinessRuleException
     */
    public function assertOpen(?Semester $semester, WindowType $type, bool $across = false): void
    {
        $state = $across ? $this->stateAcross($type) : $this->stateOf($semester, $type);
        if ($state['open']) {
            return;
        }

        $kind = WindowKind::find($type->value);

        throw BusinessRuleException::of('GEN_WINDOW_CLOSED', 403, details: [
            'window' => $type->value,
            'window_name_ar' => $kind?->name_ar,
            'window_name_en' => $kind?->name_en,
            'semester_id' => $semester?->id,
            'opens_at' => $state['next']['starts_at'] ?? null,
            'closed_at' => $state['last']['ends_at'] ?? null,
        ]);
    }

    /**
     * Every kind of work, the ones academic affairs added with the system's
     * own: for one semester when one is given, otherwise across the semesters
     * that are not closed.
     *
     * @return array<string, array<string, mixed>>
     */
    public function states(?Semester $semester = null): array
    {
        $states = [];
        foreach (WindowKind::ordered() as $kind) {
            $state = $semester ? $this->stateOf($semester, $kind->code) : $this->stateAcross($kind->code);
            $states[$kind->code] = $state + [
                'name_ar' => (string) $kind->name_ar,
                'name_en' => (string) $kind->name_en,
                'enforced' => $kind->holding() === 'enforced',
            ];
        }

        return $states;
    }

    private static function code(WindowType|string $type): string
    {
        return $type instanceof WindowType ? $type->value : $type;
    }

    /**
     * @param  Collection<int, SemesterWindow>  $windows  of one kind, earliest first
     * @return array{type: string, guarded: bool, open: bool, current: array<string, mixed>|null, next: array<string, mixed>|null, last: array<string, mixed>|null}
     */
    private function state(Collection $windows, string $code, DateTimeInterface $at): array
    {
        $current = $windows->first(fn (SemesterWindow $w) => $w->isOpenAt($at));
        $next = $windows->first(fn (SemesterWindow $w) => $w->is_active && $at < $w->starts_at);
        $last = $windows->filter(fn (SemesterWindow $w) => $w->is_active && $w->ends_at <= $at)->last();
        $guarded = $windows->isNotEmpty();

        $present = fn (?SemesterWindow $w) => $w ? $w->present($at) + [
            'semester' => $w->semester ? [
                'id' => $w->semester->id,
                'code' => $w->semester->code,
                'name_ar' => $w->semester->name_ar,
                'name_en' => $w->semester->name_en,
            ] : null,
        ] : null;

        return [
            'type' => $code,
            'guarded' => $guarded,
            'open' => ! $guarded || $current !== null,
            'current' => $present($current),
            'next' => $present($next),
            'last' => $present($last),
        ];
    }
}
