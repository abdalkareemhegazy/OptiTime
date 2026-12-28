<?php

namespace App\Console\Commands;

use App\Enums\SemesterStatus;
use App\Models\SemesterWindow;
use App\Services\Teaching\TermAvailability;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Reminds the teachers who have not handed in their week, three days before
 * an availability window closes (plan: `RemindAvailabilitySubmissionJob`).
 *
 * The window's own "about to close" notice goes to every teacher a day
 * before; this one goes earlier, only to those who have not submitted, and
 * once: a teacher reminded in the last two days, by hand or by this, is left
 * alone. A term without a window is reminded by hand, from the overview.
 */
class RemindAvailability extends Command
{
    protected $signature = 'availability:remind';

    protected $description = 'Remind teachers who have not handed in their availability, three days before its window closes';

    /** When the reminder is due: from three days before the close until one day before it. */
    private const FROM_HOURS = 72;

    private const UNTIL_HOURS = 24;

    public function handle(TermAvailability $availability): int
    {
        $now = Carbon::now();
        $windows = SemesterWindow::query()
            ->with('semester')
            ->where('type', 'availability')
            ->where('is_active', true)
            ->where('starts_at', '<=', $now)
            ->where('ends_at', '>', $now->copy()->addHours(self::UNTIL_HOURS))
            ->where('ends_at', '<=', $now->copy()->addHours(self::FROM_HOURS))
            ->get();

        $reminded = 0;
        foreach ($windows as $window) {
            $term = $window->semester;
            if ($term === null || $term->status === SemesterStatus::Closed->value) {
                continue;
            }
            $reminded += count($availability->remind($term, null, null, automatic: true)['reminded']);
        }

        if ($reminded > 0) {
            $this->info("Reminded {$reminded} teacher(s).");
        }

        return self::SUCCESS;
    }
}
