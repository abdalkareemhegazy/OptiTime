<?php

namespace App\Console\Commands;

use App\Models\RegistrationPriorityGroup;
use App\Models\SemesterWindow;
use App\Services\Calendar\RegistrationPriority;
use App\Services\NotificationDispatchService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Tells people when a window of their work opens, and a day before it closes
 * (plan: `DispatchWindowEventsJob`, `WindowOpened`).
 *
 * A window's kind says whom it concerns and whether they are told
 * (App\Support\Calendar\WindowKind): the teachers of availability, the coordinators of
 * building the timetable, the exams office of mark entry, and whoever academic
 * affairs named for a kind of its own. A kind that tells nobody has its
 * windows marked as told all the same. Each window is announced once when it
 * opens and once when it is about to close; moving its start or end in the
 * calendar announces it again.
 *
 * Registration is divided into priority groups, so each group's students are
 * told when their own turn comes (the students who fit no group, with the
 * last one). A group whose window has already closed is marked as told and
 * says nothing.
 */
class AnnounceSemesterWindows extends Command
{
    protected $signature = 'calendar:announce-windows';

    protected $description = 'Tell people when a window of their work opens, and a day before it closes';

    /** How long before the end "about to close" is said. */
    private const CLOSING_NOTICE_HOURS = 24;

    public function handle(NotificationDispatchService $dispatch): int
    {
        $now = Carbon::now();
        $opened = 0;
        $closing = 0;

        $open = SemesterWindow::query()
            ->with('semester')
            ->where('is_active', true)
            ->where('starts_at', '<=', $now)
            ->where('ends_at', '>', $now);

        foreach ((clone $open)->whereNull('opened_notified_at')->get() as $window) {
            $opened += $this->tell($dispatch, $window, 'window_opened');
            $window->forceFill(['opened_notified_at' => $now])->save();
        }

        $soon = (clone $open)
            ->whereNull('closing_notified_at')
            ->where('ends_at', '<=', $now->copy()->addHours(self::CLOSING_NOTICE_HOURS))
            ->get();
        foreach ($soon as $window) {
            $closing += $this->tell($dispatch, $window, 'window_closing');
            $window->forceFill(['closing_notified_at' => $now])->save();
        }

        $turns = $this->announceTurns($dispatch, $now);

        $this->info("Told {$opened} of windows opening, {$closing} of windows closing and {$turns} of their registration turn.");

        return self::SUCCESS;
    }

    /** @return int how many students were told their turn has come */
    private function announceTurns(NotificationDispatchService $dispatch, Carbon $now): int
    {
        $due = RegistrationPriorityGroup::query()
            ->with('semester')
            ->whereNull('announced_at')
            ->where('opens_at', '<=', $now)
            ->orderBy('priority')
            ->get()
            ->groupBy('semester_id');
        if ($due->isEmpty()) {
            return 0;
        }

        $priority = app(RegistrationPriority::class);
        $students = $priority->students();
        $told = 0;
        foreach ($due as $semesterId => $groups) {
            $all = RegistrationPriorityGroup::query()->where('semester_id', $semesterId)->orderBy('priority')->get();
            $criteria = $all->map(fn (RegistrationPriorityGroup $g) => (array) $g->criteria)->all();
            $members = [];
            foreach ($students as $student) {
                // Those who fit no group register with the last one.
                $i = RegistrationPriority::place($criteria, $student) ?? $all->count() - 1;
                $members[(string) $all[$i]->id][] = $student->user_id;
            }

            $windows = $priority->windows($groups->first()->semester);
            foreach ($groups as $group) {
                $window = $windows->first(fn (SemesterWindow $w) => $w->starts_at <= $group->opens_at && $group->opens_at < $w->ends_at);
                $recipients = $members[(string) $group->id] ?? [];
                if ($window && $now < $window->ends_at && $recipients !== []) {
                    $told += $this->tellTurn($dispatch, $group, $window, $recipients);
                }
                $group->forceFill(['announced_at' => $now])->save();
            }
        }

        return $told;
    }

    /** @param  list<string>  $recipients */
    private function tellTurn(NotificationDispatchService $dispatch, RegistrationPriorityGroup $group, SemesterWindow $window, array $recipients): int
    {
        $semester = $group->semester;

        return $dispatch->notifyUsers(
            $recipients,
            'Your registration turn has come',
            'You can register now in OptiTime.',
            'registration_turn',
            'high',
            [
                'route' => '/student/weekly-schedule',
                'group_id' => (string) $group->id,
                'group_name' => (string) $group->name_en,
                'group_name_ar' => (string) $group->name_ar,
                'opens_at' => $group->opens_at?->toIso8601String(),
                'ends_at' => $window->ends_at?->toIso8601String(),
                'semester_id' => (string) $group->semester_id,
                'semester_name' => (string) ($semester?->name_en ?: $semester?->name_ar),
                'semester_name_ar' => (string) ($semester?->name_ar ?: $semester?->name_en),
            ],
            "registration_turn:{$group->id}:{$group->opens_at?->timestamp}",
            7 * 24 * 60,
        );
    }

    /** @return int how many people were told */
    private function tell(NotificationDispatchService $dispatch, SemesterWindow $window, string $kind): int
    {
        $of = $window->kind;
        $recipients = $of?->announces ? $of->recipients()->pluck('id')->all() : [];
        if ($recipients === []) {
            return 0;
        }

        $semester = $window->semester;

        return $dispatch->notifyUsers(
            $recipients,
            $kind === 'window_opened' ? 'A window has opened' : 'A window closes soon',
            $kind === 'window_opened' ? 'It is open now in OptiTime.' : 'It closes within a day.',
            $kind,
            $kind === 'window_opened' ? 'medium' : 'high',
            [
                'route' => $window->typeEnum()?->route() ?? '/calendar',
                'window_id' => (string) $window->id,
                'window_type' => (string) $window->type,
                'window_name' => (string) $of->name_en,
                'window_name_ar' => (string) $of->name_ar,
                'starts_at' => $window->starts_at?->toIso8601String(),
                'ends_at' => $window->ends_at?->toIso8601String(),
                'semester_id' => (string) $window->semester_id,
                'semester_name' => (string) ($semester?->name_en ?: $semester?->name_ar),
                'semester_name_ar' => (string) ($semester?->name_ar ?: $semester?->name_en),
            ],
            "{$kind}:{$window->id}:".($kind === 'window_opened' ? $window->starts_at?->timestamp : $window->ends_at?->timestamp),
            7 * 24 * 60,
        );
    }
}
