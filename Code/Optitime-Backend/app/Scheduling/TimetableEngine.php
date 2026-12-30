<?php

namespace App\Scheduling;

/**
 * What every timetabling engine is to the rest of the system (Phase 6, step
 * 7): the genetic search, the backtracking search and the hybrid are built on
 * the same week (the lectures, their places, the rooms, the rules) and handed
 * to `ScheduleGenerateService` alike, which needs nothing else from them.
 *
 * Progress. The reporter is called now and then as
 * `fn(float $fraction, array $state = [])`: the fraction of the run behind it,
 * in [0, 1], and what the engine is doing — `phase` (build, repair, polish,
 * seed, evolve, search), `best` (the penalty of the best week found so far,
 * the objective every engine lowers, once there is one) and `hard` (the hard
 * rules it still breaks, while it mends). A run may be stopped from the
 * reporter (`GenerationCancelled`), wherever the engine is.
 *
 * The answer. `solve()` returns at least `assignments` (index => Placement:
 * where each lecture it placed goes), `hard_violations` and `soft_penalty`
 * of that week, and whatever the engine has to say of its search besides;
 * the service checks the week again on its own before anything is kept.
 */
interface TimetableEngine
{
    /** @param  callable|null  $reporter  fn(float $fraction, array $state = []): void */
    public function setProgressReporter(?callable $reporter): void;

    /**
     * @return array{assignments: array<int, Placement>, hard_violations?: int, soft_penalty?: float}&array<string, mixed>
     */
    public function solve(): array;
}
