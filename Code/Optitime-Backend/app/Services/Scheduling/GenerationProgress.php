<?php

namespace App\Services\Scheduling;

use App\Models\ScheduleGenerationJob;
use App\Scheduling\GenerationCancelled;
use Illuminate\Database\Eloquent\Builder;

/**
 * What a generation run does with the progress its engine reports: writes it
 * to the job (10–95%, at most once a second), and at the same pace looks at
 * whether the run is still wanted. A job stopped from the board is no longer
 * "running", and the run ends there (`GenerationCancelled`), wherever the
 * engine is — building the places, searching, or polishing.
 *
 * Beside the share done, what the engine says it is doing (Phase 6, step 7):
 * its movement, the best penalty it has found, and that penalty over time,
 * so the board can show the week getting better while it is being built.
 */
final class GenerationProgress
{
    /** At most this many points of the penalty over time are kept. */
    private const POINTS = 120;

    private float $lastCheck = 0.0;

    private int $lastPercent = 10;

    private readonly float $startedAt;

    private ?string $lastPhase = null;

    private ?float $lastBest = null;

    /** @var array<string, mixed> what the engine last said it was doing */
    private array $state = [];

    /** @var array<string, mixed> what was last written of it */
    private array $writtenState = [];

    /** @var list<array{0: int, 1: float}> milliseconds into the run => the best penalty then */
    private array $points = [];

    public function __construct(
        private readonly string $jobId,
        /** Seconds between two looks at the job; the tests look every time. */
        private readonly float $interval = 1.0,
    ) {
        $this->startedAt = microtime(true);
    }

    /**
     * @param  array<string, mixed>  $state  what the engine is doing (`TimetableEngine`)
     */
    public function __invoke(float $fraction, array $state = []): void
    {
        $now = microtime(true);
        if ($state !== []) {
            $this->state = $state;
        }
        if ($this->interval > 0 && $now - $this->lastCheck < $this->interval) {
            return;
        }
        $this->lastCheck = $now;

        $values = [];
        $percent = (int) max(10, min(95, round(10 + $fraction * 85)));
        if ($percent > $this->lastPercent) {
            $values['progress'] = $percent;
        }
        if ($this->state !== []) {
            $values += $this->figures($now);
        }

        if ($values !== [] && $this->running()->update($values) > 0) {
            $this->lastPercent = $values['progress'] ?? $this->lastPercent;
            $this->lastPhase = $values['phase'] ?? $this->lastPhase;
            $this->lastBest = $values['best_objective'] ?? $this->lastBest;
            if (isset($values['stats'])) {
                $this->writtenState = $this->state;
            }

            return;
        }
        if (! $this->running()->exists()) {
            throw new GenerationCancelled('The generation was stopped.');
        }
    }

    /** @return list<array{0: int, 1: float}> the best penalty over the run so far */
    public function points(): array
    {
        return $this->points;
    }

    /**
     * What changed of what the engine is doing since it was last written.
     *
     * @return array<string, mixed>
     */
    private function figures(float $now): array
    {
        $values = [];
        $phase = isset($this->state['phase']) ? (string) $this->state['phase'] : null;
        if ($phase !== null && $phase !== $this->lastPhase) {
            $values['phase'] = mb_substr($phase, 0, 20);
        }
        $best = isset($this->state['best']) && is_numeric($this->state['best']) && is_finite((float) $this->state['best'])
            ? round((float) $this->state['best'], 3)
            : null;
        if ($best !== null && $best !== $this->lastBest) {
            $values['best_objective'] = $best;
            $this->points[] = [(int) round(($now - $this->startedAt) * 1000), $best];
            if (count($this->points) > self::POINTS) {
                // Every other point of the older half goes; the latest stay sharp.
                $half = intdiv(count($this->points), 2);
                $older = array_values(array_filter(
                    array_slice($this->points, 0, $half),
                    static fn (array $point, int $i) => $i % 2 === 0,
                    ARRAY_FILTER_USE_BOTH,
                ));
                $this->points = array_merge($older, array_slice($this->points, $half));
            }
        }
        if ($values !== [] || $this->state !== $this->writtenState) {
            $values['stats'] = json_encode([
                'live' => $this->points,
                'state' => array_intersect_key($this->state, array_flip(['phase', 'hard', 'best', 'generation', 'placed', 'total'])),
            ], JSON_PRESERVE_ZERO_FRACTION);
        }

        return $values;
    }

    /** @return Builder<ScheduleGenerationJob> */
    private function running()
    {
        return ScheduleGenerationJob::query()->whereKey($this->jobId)->where('status', 'running');
    }
}
