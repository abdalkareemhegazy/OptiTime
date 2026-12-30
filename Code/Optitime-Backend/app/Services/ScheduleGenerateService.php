<?php

namespace App\Services;

use App\Models\CourseOffering;
use App\Models\CourseSection;
use App\Models\CourseSectionInstructor;
use App\Models\Department;
use App\Models\Instructor;
use App\Models\Room;
use App\Models\ScheduleSetting;
use App\Models\Semester;
use App\Models\SemesterSchedulePlan;
use App\Scheduling\BacktrackingScheduler;
use App\Scheduling\CandidatePools;
use App\Scheduling\ConflictRepair;
use App\Scheduling\ConstraintCatalogue;
use App\Scheduling\DayMapping;
use App\Scheduling\FeasibilityReport;
use App\Scheduling\GeneticScheduler;
use App\Scheduling\GridCell;
use App\Scheduling\HardConstraintValidator;
use App\Scheduling\HybridScheduler;
use App\Scheduling\Placement;
use App\Scheduling\PlacementEvent;
use App\Scheduling\Relaxation;
use App\Scheduling\RoomRef;
use App\Scheduling\ScheduleSettings;
use App\Scheduling\SchedulingContext;
use App\Scheduling\SeededRandom;
use App\Scheduling\SoftConstraintScorer;
use App\Scheduling\TimeGrid;
use App\Scheduling\TimeUtil;
use App\Scheduling\WeekUnderCheck;
use App\Services\Scheduling\PlanCohorts;
use App\Services\Scheduling\ScopedConstraintStore;
use App\Services\System\SettingsService;
use App\Support\Database\TableWatch;
use App\Support\Scheduling\TimetableInForce;
use App\Support\Scheduling\WeekPattern;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class ScheduleGenerateService
{
    private HardConstraintValidator $hardValidator;

    private SoftConstraintScorer $softScorer;

    /**
     * How long what a week is read against is kept at most; a change to any of
     * it ends that at once (TableWatch).
     */
    private const KEPT_MINUTES = 24 * 60;

    public function __construct()
    {
        $this->hardValidator = new HardConstraintValidator;
        $this->softScorer = new SoftConstraintScorer;
    }

    /**
     * @param  callable|null  $onProgress  fn(float $fraction, array $state = []): void: the fraction of
     *                                     the run behind it, in [0, 1], and what the run is doing
     *                                     (`TimetableEngine`)
     * @param  list<array<string, mixed>>  $keep  the lectures locked on the board (Phase 6, step 6):
     *                                            they stay where they are, and the rest of the week
     *                                            is placed around them
     * @param  string|null  $relax  a hard rule to let bend for this run, as a heavy wish (Phase 6,
     *                              step 7): where it bends is said, and those lectures are not saved
     * @param  list<array<string, mixed>>  $kept  lectures kept where they are for this run alone, not
     *                                            locked: the part of the week not to be placed again
     *                                            (Phase 6, step 7)
     */
    public function generate(
        string $algorithm,
        string $semesterId,
        ?array $scheduleSettingsPayload,
        ?string $settingsId,
        ?array $baseDraft,
        ?array $roomsOverride,
        ?int $seed,
        ?array $instructorAvailabilitiesPayload = null,
        ?callable $onProgress = null,
        ?array $scope = null,
        array $keep = [],
        ?string $relax = null,
        array $kept = [],
    ): array {
        $run = $this->prepare(
            $semesterId,
            $scheduleSettingsPayload,
            $settingsId,
            $baseDraft,
            $roomsOverride,
            $instructorAvailabilitiesPayload,
            $scope,
            $keep,
            $kept,
            $relax,
            $onProgress,
        );
        if (isset($run['failure'])) {
            return $run['failure'];
        }
        [
            'settings' => $settings,
            'plain' => $plain,
            'timeGrid' => $timeGrid,
            'gridCells' => $gridCells,
            'rooms' => $rooms,
            'roomById' => $roomById,
            'events' => $events,
            'eventBundle' => $eventBundle,
            'ctx' => $ctx,
            'lockedIds' => $lockedIds,
            'pools' => $pools,
            'preflight' => $preflight,
            'nowhere' => $nowhere,
        ] = $run;

        // How many bent lectures were moved where they keep the rule once the
        // engine was done (step 7): the week it scored is not the one kept then.
        $unbent = 0;
        $finish = function (string $name, array $assignments, array $unplaced, array $meta) use (&$unbent, $events, $settings, $roomById, $gridCells, $ctx, $eventBundle, $lockedIds, $preflight, $rooms, $timeGrid, $plain): array {
            if ($unbent > 0) {
                unset($meta['soft_penalty']);
                $meta['unbent'] = $unbent;
            }

            return $this->buildGenerationResponse(
                $name,
                $assignments,
                $events,
                $settings,
                $roomById,
                $gridCells,
                $ctx,
                $eventBundle['expected_counts'],
                $meta,
                $lockedIds,
                $unplaced,
                $preflight,
                $rooms,
                $timeGrid,
                $plain,
            );
        };
        if (count($nowhere) === count($events)) {
            return $finish($algorithm, [], $nowhere, []);
        }

        // The engines see only lectures that have somewhere to go, numbered afresh.
        [$runEvents, $origin] = $this->placeableEvents($events, $nowhere);
        $runPools = [];
        foreach ($origin as $new => $old) {
            $runPools[$new] = $pools[$old];
        }
        // A week built with a rule let bend (step 7) is unbent before anything
        // else, wherever a free place keeps the rule: the same for every engine.
        $back = function (array $assignments) use ($origin, $settings, $runEvents, $roomById, $ctx, $runPools, $seed, &$unbent): array {
            if ($ctx->relaxation !== null && $assignments !== []) {
                $repair = new ConflictRepair($settings, $runEvents, $roomById, $ctx, $runPools, new SeededRandom($seed));
                $done = $repair->unbend($assignments, microtime(true) + 20.0);
                $assignments = $done['assignments'];
                $unbent = $done['moved'];
            }

            return $this->toOriginal($assignments, $origin);
        };
        $backIndexes = fn (array $indexes): array => array_values(array_map(fn (int $i) => $origin[$i], $indexes));

        $btCfg = config('optitime.backtracking');
        $gaCfg = config('optitime.genetic');
        // The time limits an administrator set on the settings screen.
        $btCfg['max_seconds'] = (float) SettingsService::value('scheduling.backtracking_max_seconds');
        $gaCfg['max_seconds'] = (float) SettingsService::value('scheduling.genetic_max_seconds');
        $hybridSeconds = (float) SettingsService::value('scheduling.hybrid_max_seconds');

        $runHybrid = function (?callable $progress) use ($settings, $runEvents, $gridCells, $rooms, $roomById, $ctx, $hybridSeconds, $seed, $timeGrid, $runPools): array {
            $hybrid = new HybridScheduler($settings, $runEvents, $gridCells, $rooms, $roomById, $ctx, $hybridSeconds, $seed, $timeGrid, $runPools);
            $hybrid->setProgressReporter($progress);

            return $hybrid->solve();
        };

        if ($algorithm === 'hybrid') {
            $result = $runHybrid($onProgress);

            return $finish('hybrid', $back($result['assignments']), array_merge($nowhere, $backIndexes($result['unplaced'])), [
                'soft_penalty' => $result['soft_penalty'],
                'phases' => $result['phases'],
                'trajectory' => $result['trajectory'],
            ]);
        }

        if ($algorithm === 'backtracking') {
            $btTuning = [
                'failed_state_cache_max' => (int) ($btCfg['failed_state_cache_max'] ?? 20_000),
                'failed_state_cache_min_depth' => (int) ($btCfg['failed_state_cache_min_depth'] ?? 6),
                'dynamic_mcv_sample_size' => (int) ($btCfg['dynamic_mcv_sample_size'] ?? 28),
                'forward_check_sample_size' => (int) ($btCfg['forward_check_sample_size'] ?? 14),
                'hardest_unscheduled_limit' => (int) ($btCfg['hardest_unscheduled_limit'] ?? 8),
                'progress_probe_interval' => (int) ($btCfg['progress_probe_interval'] ?? 256),
            ];
            $solver = new BacktrackingScheduler(
                $settings,
                $runEvents,
                $gridCells,
                $rooms,
                $roomById,
                $ctx,
                (int) $btCfg['max_backtracks'],
                (float) $btCfg['max_seconds'],
                (int) $btCfg['max_recursive_steps'],
                $btTuning,
                $timeGrid,
            );
            $solver->setProgressReporter($onProgress);
            $result = $solver->solve();
            $diagnostics = (array) ($result['diagnostics'] ?? $solver->getDiagnostics());
            if (! $result['ok']) {
                $meta = [
                    'backtracks' => $solver->getBacktracks(),
                    'recursive_steps' => $solver->getRecursiveSteps(),
                ];
                if ($diagnostics !== []) {
                    $meta['diagnostics'] = $diagnostics;
                    if (! empty($diagnostics['termination_reason'])) {
                        $meta['termination_reason'] = (string) $diagnostics['termination_reason'];
                    }
                }
                if (! empty($result['hard_breakdown'])) {
                    $meta['hard_breakdown'] = $result['hard_breakdown'];
                }
                if (! empty($result['hard_errors'])) {
                    $meta['validation_errors'] = $result['hard_errors'];
                }
                if (array_key_exists('hard_count', $result)) {
                    $meta['hard_violations'] = (int) $result['hard_count'];
                }
                $failure = [
                    'success' => false,
                    'reason' => $result['reason'] ?? 'no feasible schedule found',
                    'sessions' => [],
                    'meta' => $meta + ['preflight' => $this->namedIssues($preflight, $events)],
                ];

                // Lectures kept where they are that clash among themselves
                // cannot be mended by anything placed around them.
                if (($diagnostics['termination_reason'] ?? null) === 'base_hard_conflict') {
                    return $failure;
                }

                // The search did not finish within its limits (its time, or
                // the memory a whole term's search takes): the hybrid builds
                // the week instead, and the result says so. The search's own
                // books are let go first.
                unset($solver, $result);
                $fallback = $runHybrid($onProgress === null ? null : fn (float $f) => $onProgress(0.5 + $f / 2));
                if ($fallback['assignments'] === [] || count($fallback['unplaced']) === count($runEvents)) {
                    $failure['meta']['fallback_tried'] = 'hybrid';

                    return $failure;
                }

                // What the search itself reported (how far it got, why it stopped)
                // stays; the week's own figures are the hybrid's.
                $searched = array_diff_key($meta, array_flip(['hard_breakdown', 'hard_violations', 'validation_errors']));

                return $finish('backtracking', $back($fallback['assignments']), array_merge($nowhere, $backIndexes($fallback['unplaced'])), $searched + [
                    'completed_by' => 'hybrid',
                    'soft_penalty' => $fallback['soft_penalty'],
                    'phases' => $fallback['phases'],
                    'trajectory' => $fallback['trajectory'],
                ]);
            }

            return $finish('backtracking', $back($result['assignments']), $nowhere, [
                'backtracks' => $solver->getBacktracks(),
                'recursive_steps' => $solver->getRecursiveSteps(),
                'diagnostics' => $diagnostics,
            ]);
        }

        $ga = new GeneticScheduler(
            $settings,
            $runEvents,
            $gridCells,
            $rooms,
            $roomById,
            $ctx,
            (int) $gaCfg['population_size'],
            (int) $gaCfg['max_generations'],
            (float) $gaCfg['max_seconds'],
            (float) $gaCfg['crossover_rate'],
            (float) $gaCfg['mutation_rate'],
            (int) $gaCfg['elitism'],
            $seed,
            $timeGrid,
            $runPools,
        );
        $ga->setProgressReporter($onProgress);
        $gaResult = $ga->solve();

        $gaMeta = [
            'fitness' => $gaResult['fitness'],
            'generations' => $gaResult['generations'],
            'ga_termination_reason' => $gaResult['termination_reason'] ?? null,
            'ga_unoptimised' => (bool) ($gaResult['unoptimised'] ?? false),
            'ga_effective_population' => $gaResult['effective_population'] ?? null,
            'ga_effective_generations' => $gaResult['effective_generations'] ?? null,
            'ga_stagnation_generations' => $gaResult['stagnation_generations'] ?? null,
            'ga_low_gain_stagnation_generations' => $gaResult['low_gain_stagnation_generations'] ?? null,
            'soft_penalty' => $gaResult['soft_penalty'],
            'ga_hard_breakdown' => $gaResult['hard_breakdown'] ?? [],
            'ga_hard_errors' => $gaResult['hard_errors'] ?? [],
        ];
        $assignments = $gaResult['assignments'];
        $unplaced = [];
        if ((int) ($gaResult['hard_violations'] ?? 0) > 0) {
            // The evolution ended with clashes left: they are mended, and what
            // cannot be is taken off the week and listed, rather than the whole
            // week being thrown away for them.
            $repair = new ConflictRepair($settings, $runEvents, $roomById, $ctx, $runPools, new SeededRandom($seed));
            $budget = min(30.0, max(5.0, (float) $gaCfg['max_seconds'] * 0.5));
            $mended = $repair->resolve($assignments, microtime(true) + $budget);
            $assignments = $mended['assignments'];
            if ($mended['hard'] > 0) {
                $left = $repair->eject($assignments);
                $assignments = $left['assignments'];
                $unplaced = $left['unplaced'];
            }
            $gaMeta['repair'] = [
                'hard_before' => (int) $gaResult['hard_violations'],
                'hard_after' => $mended['hard'],
                'steps' => $mended['steps'],
                'taken_off' => count($unplaced),
            ];
            // The penalty is the mended week's, not the evolution's.
            unset($gaMeta['soft_penalty']);
        }

        return $finish('genetic', $back($assignments), array_merge($nowhere, $backIndexes($unplaced)), $gaMeta);
    }

    /**
     * Everything a run starts from, the same for a run and for the check made
     * before one (Phase 6, step 7): the settings (with a rule let bend, if
     * any), the day's ruler, the rooms, the lectures with those kept where
     * they are, the teachers' hours, every place each lecture could go, and
     * what the week asks for that it does not have. A week that cannot even
     * begin comes back as `failure`, the answer a run gives.
     *
     * @param  list<array<string, mixed>>  $keep  locked on the board
     * @param  list<array<string, mixed>>  $kept  kept for this run alone
     * @param  float  $timeLimit  seconds the exact check of the teaching times may take
     * @return array<string, mixed>
     */
    private function prepare(
        string $semesterId,
        ?array $scheduleSettingsPayload,
        ?string $settingsId,
        ?array $baseDraft,
        ?array $roomsOverride,
        ?array $instructorAvailabilitiesPayload,
        ?array $scope,
        array $keep,
        array $kept,
        ?string $relax,
        ?callable $onProgress,
        float $timeLimit = 3.0,
    ): array {
        $this->readAnew();
        $bundle = $this->resolveSettingsBundle($scheduleSettingsPayload, $settingsId);
        // The settings as they are stored, and as this run holds them.
        $plain = $bundle['settings']->withRelaxed(null);
        $settings = $plain->withRelaxed($relax);

        $settingsGate = ScheduleGenerationSettingsValidator::validateGenerationPrerequisites($bundle['db_row'], $plain);
        if ($settingsGate !== null) {
            return ['failure' => $settingsGate];
        }

        // The ruler the day is measured with: a start every step, and a
        // lecture as long as it needs to be.
        $timeGrid = TimeGrid::for($settings);
        $gridCells = $timeGrid->steps();
        if (count($gridCells) === 0) {
            return ['failure' => [
                'success' => false,
                'reason' => 'no legal grid cells from schedule settings (check study days / breaks / hours)',
                'sessions' => [],
                'meta' => [],
            ]];
        }

        $rooms = $this->resolveRooms($roomsOverride, $scope);
        if (count($rooms) === 0) {
            return ['failure' => [
                'success' => false,
                'reason' => $this->isScoped($scope)
                    ? 'no rooms available for the selected faculty'
                    : 'no rooms available',
                'sessions' => [],
                'meta' => [],
            ]];
        }

        $roomById = [];
        foreach ($rooms as $room) {
            $roomById[$room->id] = $room;
        }

        $eventBundle = $this->buildPlacementEvents(
            $semesterId,
            $baseDraft,
            $settings,
            $roomById,
            $scope,
            $timeGrid,
            array_merge(self::keptLectures($keep), self::keptLectures($kept, false)),
        );
        if ($eventBundle['errors'] !== []) {
            return ['failure' => [
                'success' => false,
                'reason' => 'invalid session inputs for schedule generation',
                'sessions' => [],
                'meta' => [
                    'validation_errors' => $eventBundle['errors'],
                ],
            ]];
        }

        $events = $this->withStreams($eventBundle['events'], $semesterId);
        if (count($events) === 0) {
            return ['failure' => [
                'success' => false,
                'reason' => $this->isScoped($scope)
                    ? 'no sessions to place for the selected faculty in this semester'
                    : 'no sessions to place for this semester',
                'sessions' => [],
                'meta' => [],
            ]];
        }

        $ctx = $this->buildSchedulingContext($gridCells, $events, $instructorAvailabilitiesPayload, $timeGrid, $semesterId, $scope);
        // One hard rule let bend for this run, at its own heavy price (step 7).
        $relaxation = Relaxation::of($settings->relaxedRule(), $plain, $roomById, $ctx);
        if ($relaxation !== null) {
            $ctx = $ctx->withRelaxation($relaxation);
        }

        // The lectures kept where they are — locked, or kept for this run
        // alone — have to keep the rules among themselves before anything
        // is placed around them.
        $lockedIds = $eventBundle['locked_ids'] ?? [];
        $keptIds = $eventBundle['kept_ids'] ?? [];
        if ($lockedIds !== [] || $keptIds !== []) {
            $held = [];
            foreach ($events as $event) {
                if ($event->fixed !== null) {
                    $held[$event->index] = $event->fixed;
                }
            }
            $keptEval = $this->hardValidator->evaluate($held, $events, $settings, $roomById, $ctx);
            if ($keptEval['count'] > 0) {
                $clashing = $this->rulesByLecture($keptEval['event_indexes'], $events);

                return ['failure' => [
                    'success' => false,
                    'reason' => 'locked lectures conflict with hard constraints',
                    'sessions' => [],
                    'meta' => [
                        'locked_conflict' => true,
                        // None of them locked: kept for this run alone, from the board as it is.
                        'kept_only' => array_intersect(array_keys($clashing), $lockedIds) === [],
                        'hard_violations' => $keptEval['count'],
                        'hard_breakdown' => $keptEval['by_constraint'],
                        'validation_errors' => $keptEval['errors'],
                        'locked_lectures' => $clashing,
                    ],
                ]];
            }
        }

        // Every place each lecture could go. A lecture with none — longer than
        // any day, bigger than every room, a lab with no lab — is listed as
        // still to place, with the reason, instead of stopping the run; and
        // what the week asks for is set against what it has before any search.
        // Built once and handed to the engine, which used to build its own.
        $pools = CandidatePools::build(
            $settings,
            $events,
            $rooms,
            $timeGrid,
            $ctx,
            $onProgress === null ? null : fn (float $f) => $onProgress(0.01 * $f, ['phase' => 'prepare']),
        );
        $preflight = FeasibilityReport::issues($settings, $events, $rooms, $ctx, $timeGrid, $pools, $timeLimit);
        if ($onProgress !== null) {
            $onProgress(0.02, ['phase' => 'prepare']);
        }
        $nowhere = [];
        foreach ($events as $event) {
            if (! $event->isFixed() && (($pools[$event->index] ?? null)?->isEmpty() ?? true)) {
                $nowhere[] = $event->index;
            }
        }

        return [
            'settings' => $settings,
            'plain' => $plain,
            'timeGrid' => $timeGrid,
            'gridCells' => $gridCells,
            'rooms' => $rooms,
            'roomById' => $roomById,
            'events' => $events,
            'eventBundle' => $eventBundle,
            'ctx' => $ctx,
            'lockedIds' => $lockedIds,
            'pools' => $pools,
            'preflight' => $preflight,
            'nowhere' => $nowhere,
        ];
    }

    /**
     * What a run would start from, without running it (Phase 6, step 7): the
     * lectures and rooms in its scope, how many places each lecture has, the
     * lectures with none and why, and what the week asks for that it does
     * not have — said before anybody waits for a search, from the very
     * preparation the run makes. Nothing is written.
     *
     * @param  list<array<string, mixed>>  $keep  locked on the board
     * @param  list<array<string, mixed>>  $kept  kept for this run alone
     * @return array<string, mixed>
     */
    public function check(
        string $semesterId,
        ?string $settingsId = null,
        ?array $scope = null,
        array $keep = [],
        array $kept = [],
        ?string $relax = null,
    ): array {
        $started = microtime(true);
        $run = $this->prepare($semesterId, null, $settingsId, null, null, null, $scope, $keep, $kept, $relax, null, 2.0);
        $took = static fn (): int => (int) round((microtime(true) - $started) * 1000);
        if (isset($run['failure'])) {
            return [
                'ok' => false,
                'reason' => $run['failure']['reason'] ?? null,
                'meta' => $run['failure']['meta'] ?? [],
                'took_ms' => $took(),
            ];
        }

        $events = $run['events'];
        $teachers = [];
        $held = [];
        $places = [];
        foreach ($events as $event) {
            foreach ($event->teacherIds() as $teacherId) {
                $teachers[$teacherId] = true;
            }
            if ($event->fixed !== null) {
                $held[$event->index] = $event->fixed;
            } else {
                $places[] = count($run['pools'][$event->index] ?? []);
            }
        }
        sort($places);
        $plain = $run['plain'];
        $issues = array_values(array_filter(
            $this->namedIssues($run['preflight'], $events),
            static fn (array $issue) => ($issue['code'] ?? '') !== 'nowhere',
        ));
        $nowhere = $this->unplacedRows($run['nowhere'], $events, $held, $run['settings'], $run['rooms'], $run['ctx'], $run['timeGrid']);

        return [
            'ok' => $nowhere === [] && $issues === [],
            'reason' => null,
            'lectures' => count($events),
            'kept' => count($held),
            'to_place' => count($events) - count($held),
            'rooms' => count($run['rooms']),
            'teachers' => count($teachers),
            // How much room each lecture has: the fewest places any has, and the middle.
            'places' => [
                'fewest' => $places[0] ?? 0,
                'median' => $places === [] ? 0 : $places[intdiv(count($places), 2)],
            ],
            'nowhere' => $nowhere,
            'issues' => $issues,
            // The hard rules a run could let bend: those that are walls now.
            'rules' => [
                'relaxable' => array_values(array_filter(ConstraintCatalogue::relaxableKeys(), fn (string $rule) => $plain->isWall($rule))),
                'relaxed' => $run['settings']->relaxedRule(),
            ],
            'took_ms' => $took(),
        ];
    }

    /**
     * The week a list of lectures makes, read for checking (Phase 6, step 8):
     * the settings and grid, every room, the lectures as the engines see them
     * where they sit, and the context they are judged in. The board's check,
     * a version's conflicts and quality, and the suggestions read the same
     * one. When the week cannot be read, `failure` says why, in the answer
     * `validateSessionsBeforePublish()` gives.
     *
     * @param  array<int, array<string, mixed>>  $sessions
     * @return array{week: ?WeekUnderCheck, failure: ?array<string, mixed>}
     */
    public function weekUnderCheck(
        string $semesterId,
        array $sessions,
        ?array $scheduleSettingsPayload = null,
        ?string $settingsId = null,
        ?array $instructorAvailabilitiesPayload = null,
        ?array $contextScope = null,
        bool $perLecture = false,
    ): array {
        $this->readAnew();
        $fail = static fn (array $failure): array => ['week' => null, 'failure' => $failure];
        $bundle = $this->resolveSettingsBundle($scheduleSettingsPayload, $settingsId);
        $settings = $bundle['settings'];

        $settingsGate = ScheduleGenerationSettingsValidator::validateGenerationPrerequisites($bundle['db_row'], $settings);
        if ($settingsGate !== null) {
            return $fail([
                'ok' => false,
                'hard_count' => 1,
                'hard_breakdown' => ['settings_prerequisites' => 1],
                'errors' => [$settingsGate['reason'] ?? 'schedule settings are incomplete'],
            ]);
        }

        $timeGrid = TimeGrid::for($settings);
        $gridCells = $timeGrid->steps();
        if ($gridCells === []) {
            return $fail([
                'ok' => false,
                'hard_count' => 1,
                'hard_breakdown' => ['working_hours' => 1],
                'errors' => ['No legal grid cells from schedule settings.'],
            ]);
        }

        $rooms = $this->resolveRooms(null);
        $roomById = [];
        foreach ($rooms as $room) {
            $roomById[$room->id] = $room;
        }

        $eventBundle = $this->buildPlacementEvents($semesterId, ['sessions' => $sessions], $settings, $roomById, null, $timeGrid);
        if ($eventBundle['errors'] !== []) {
            return $fail([
                'ok' => false,
                'hard_count' => count($eventBundle['errors']),
                'hard_breakdown' => ['session_payload' => count($eventBundle['errors'])],
                'errors' => $eventBundle['errors'],
            ] + ($perLecture ? ['lectures' => self::rowsInErrors($eventBundle['errors'], $sessions)] : []));
        }

        $events = $eventBundle['events'];
        $assignments = [];
        foreach ($events as $event) {
            if ($event->fixed === null) {
                return $fail([
                    'ok' => false,
                    'hard_count' => 1,
                    'hard_breakdown' => ['session_payload' => 1],
                    'errors' => ['All sessions must include day/start/end/room before publishing.'],
                ]);
            }
            $assignments[$event->index] = $event->fixed;
        }

        $ctx = $this->buildSchedulingContext($gridCells, $events, $instructorAvailabilitiesPayload, $timeGrid, $semesterId, $contextScope);

        return [
            'week' => new WeekUnderCheck($settings, $timeGrid, $gridCells, array_values($rooms), $roomById, $events, $assignments, $ctx),
            'failure' => null,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $sessions
     * @param  bool  $perLecture  also say which rules each lecture breaks, by its row's id
     *                            (Phase 6, step 6: the board checks every move)
     * @param  array|null  $contextScope  a faculty's week is held against the other faculties'
     *                                    versions in force too
     * @return array{ok:bool,hard_count:int,hard_breakdown:array<string,int>,errors:list<string>}
     */
    public function validateSessionsBeforePublish(
        string $semesterId,
        array $sessions,
        ?array $scheduleSettingsPayload,
        ?string $settingsId,
        ?array $instructorAvailabilitiesPayload = null,
        bool $enforceRequiredSessions = true,
        ?array $scope = null,
        bool $perLecture = false,
        ?array $contextScope = null,
    ): array {
        $read = $this->weekUnderCheck($semesterId, $sessions, $scheduleSettingsPayload, $settingsId, $instructorAvailabilitiesPayload, $contextScope, $perLecture);
        if ($read['week'] === null) {
            return $read['failure'];
        }
        $week = $read['week'];
        $settings = $week->settings;
        $gridCells = $week->gridCells;
        $roomById = $week->roomById;
        $events = $week->events;
        $assignments = $week->assignments;
        $ctx = $week->ctx;
        $hardEval = $this->hardValidator->evaluate($assignments, $events, $settings, $roomById, $ctx);

        $completenessErrors = [];
        if ($enforceRequiredSessions) {
            // A plan built for one college is complete when that college's
            // sessions are placed. Measuring it against the whole university
            // would refuse to publish a perfectly good faculty timetable.
            $expectedCounts = $this->expectedSessionCountsForSemester($semesterId, $scope, $settings);
            $completenessErrors = $this->requiredSessionCompletenessErrors(
                $events,
                $this->assignmentsToSessions($assignments, $events),
                $expectedCounts
            );
        }

        $breakdown = $hardEval['by_constraint'];
        if ($completenessErrors !== []) {
            $breakdown['required_sessions'] = ($breakdown['required_sessions'] ?? 0) + count($completenessErrors);
        }

        $errors = array_values(array_merge($hardEval['errors'], $completenessErrors));
        $hardCount = $hardEval['count'] + count($completenessErrors);

        return [
            'ok' => $hardCount === 0,
            'hard_count' => $hardCount,
            'hard_breakdown' => $breakdown,
            'errors' => $errors,
            // How far the wishes are met, lower being better: a version's
            // checklist shows it until step 8 turns it into a quality score.
            'soft_penalty' => round($this->softScorer->penalty($assignments, $events, $settings, $roomById, $gridCells, $ctx), 2),
        ] + ($perLecture ? ['lectures' => self::rulesByLecture($hardEval['event_indexes'], $events)] : []);
    }

    /**
     * The rules each lecture breaks, by the id its row came with.
     *
     * @param  array<string, list<int>>  $eventIndexes  rule => the events breaking it
     * @param  array<int, PlacementEvent>  $events
     * @return array<string, list<string>>
     */
    public static function rulesByLecture(array $eventIndexes, array $events): array
    {
        $out = [];
        foreach ($eventIndexes as $rule => $indexes) {
            foreach ($indexes as $index) {
                $rowId = $events[$index]->rowId ?? null;
                if ($rowId !== null && ! in_array($rule, $out[$rowId] ?? [], true)) {
                    $out[$rowId][] = $rule;
                }
            }
        }

        return $out;
    }

    /**
     * The rows a list of payload errors names ("sessions.3: ..."), by their ids.
     *
     * @param  list<string>  $errors
     * @param  array<int, array<string, mixed>>  $sessions
     * @return array<string, list<string>>
     */
    private static function rowsInErrors(array $errors, array $sessions): array
    {
        $out = [];
        foreach ($errors as $error) {
            if (preg_match('/^sessions\.(\d+):/', $error, $match) !== 1) {
                continue;
            }
            $id = $sessions[(int) $match[1]]['id'] ?? null;
            if ($id !== null && $id !== '') {
                $out[(string) $id] = ['session_payload'];
            }
        }

        return $out;
    }

    /**
     * The lectures locked on the board, read into what a run keeps: which
     * section carries it, where and when, and in which weeks. A row missing
     * any of it is left out rather than guessed at.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  bool  $lock  whether they are locked on the board, or kept for one run alone (step 7)
     * @return list<array{id: string, carrier: string, day: string, startMin: int, endMin: int, roomId: string, weeks: string, lock: bool}>
     */
    private static function keptLectures(array $rows, bool $lock = true): array
    {
        $out = [];
        foreach ($rows as $row) {
            $carrier = (string) ($row['section_instructor_id'] ?? '');
            $day = (string) ($row['day'] ?? '');
            $start = (string) ($row['start'] ?? '');
            $end = (string) ($row['end'] ?? '');
            $roomId = (string) ($row['room_id'] ?? '');
            if ($carrier === '' || $day === '' || $start === '' || $end === '' || $roomId === '') {
                continue;
            }
            $startMin = TimeUtil::toMinutes($start);
            $endMin = TimeUtil::toMinutes($end);
            if ($endMin <= $startMin) {
                continue;
            }
            $out[] = [
                'id' => (string) ($row['id'] ?? ''),
                'carrier' => $carrier,
                'day' => DayMapping::toLong(strtolower($day)),
                'startMin' => $startMin,
                'endMin' => $endMin,
                'roomId' => $roomId,
                'weeks' => WeekPattern::normalize($row['week_pattern'] ?? null),
                'lock' => $lock,
            ];
        }

        return $out;
    }

    /**
     * The term's sections in a scope, each with the meetings its week asks
     * for (Phase 6, step 6): what the board lists as still to be placed, once
     * it takes away what it holds. The same plan the generator works from. The
     * courses and the teachers are named beside the sections, once each.
     *
     * @return array{sections: list<array<string, mixed>>, courses: array<string, object>, teachers: array<string, object>}
     */
    public function requirements(string $semesterId, ?array $scope = null, ?string $settingsId = null): array
    {
        $this->readAnew();
        $settings = ($settingsId !== null && $settingsId !== '') || ScheduleSetting::query()->exists()
            ? $this->resolveSettingsBundle(null, $settingsId)['settings']
            : ScheduleSettings::fromArray([]);
        $bundle = $this->eventsFromDatabase($semesterId, $scope, $settings, TimeGrid::for($settings));
        $byCarrier = [];
        foreach ($bundle['events'] as $event) {
            $byCarrier[$event->sectionInstructorId] ??= [
                'section_id' => $event->courseSectionId,
                'course_id' => $event->courseId,
                'course_offering_id' => $event->courseOfferingId,
                'section_instructor_id' => $event->sectionInstructorId,
                'instructor_id' => $event->instructorId,
                'team' => $event->coInstructorIds,
                'requires_lab' => $event->requiresLab,
                'enrollment' => $event->enrollment,
                'department_id' => $event->departmentId,
                'faculty_id' => $event->facultyId,
                'meetings' => [],
            ];
            $byCarrier[$event->sectionInstructorId]['meetings'][] = $event->durationMinutes;
        }
        $named = ['id', 'section_name', 'section_number', 'component', 'section_type', 'capacity'];
        $sections = DB::table('course_sections')->whereIn('id', array_unique(array_column($byCarrier, 'section_id')))->get($named)->keyBy('id');
        $teams = DB::table('course_section_instructors')->whereIn('section_id', $sections->keys()->all())
            ->orderBy('created_at')->orderBy('id')->get(['section_id', 'instructor_id', 'role'])->groupBy('section_id');
        $courses = DB::table('courses')->whereIn('id', array_unique(array_column($byCarrier, 'course_id')))
            ->get(['id', 'code', 'name_ar', 'name_en'])->keyBy('id');

        $out = [];
        foreach ($byCarrier as $row) {
            $section = $sections[$row['section_id']] ?? null;
            if ($section === null) {
                continue;
            }
            $out[] = $row + [
                'section_name' => $section->section_name,
                'section_number' => $section->section_number,
                'component' => $section->component ?? ($section->section_type === 'lab' ? 'lab' : 'theory'),
                'capacity' => (int) $section->capacity,
                'teachers' => ($teams[$row['section_id']] ?? collect())->map(fn (object $taught) => ['id' => $taught->instructor_id, 'role' => $taught->role])->all(),
            ];
        }
        usort($out, fn (array $a, array $b) => [(string) $courses[$a['course_id']]?->code, (string) $a['section_number'], (string) $a['section_name']]
            <=> [(string) $courses[$b['course_id']]?->code, (string) $b['section_number'], (string) $b['section_name']]);

        return [
            'sections' => $out,
            'courses' => $courses->all(),
            'teachers' => DB::table('instructors as teacher')->join('users as person', 'person.id', '=', 'teacher.user_id')
                ->whereIn('teacher.id', $teams->flatten(1)->pluck('instructor_id')->unique()->all())
                ->get(['teacher.id', 'person.full_name as name', 'person.name_en'])->keyBy('id')->all(),
        ];
    }

    /**
     * What the board weighs a move against beyond its own week (Phase 6,
     * step 6): the times each teacher closed for the term, joined into
     * stretches; and, for one faculty's version, the times the other
     * faculties' versions in force hold their teachers and rooms.
     *
     * @return array{teachers: array<string, list<array<string, string>>>, elsewhere: array{teachers: array<string, list<array<string, string>>>, rooms: array<string, list<array<string, string>>>}}
     */
    public function boardAvailability(string $semesterId, ?array $scope = null): array
    {
        $this->readAnew();
        $elsewhere = $this->heldElsewhere($semesterId, $scope);
        $format = fn (array $windows): array => array_map(fn (array $window) => [
            'day' => DayMapping::toShort($window['day']),
            'start' => TimeUtil::toHhmm($window['startMin']),
            'end' => TimeUtil::toHhmm($window['endMin']),
            'weeks' => $window['weeks'] ?? WeekPattern::EVERY,
        ], self::mergeWindows($windows));

        return [
            'teachers' => array_map($format, $this->statedWindows($semesterId)['unavailable']),
            'elsewhere' => [
                'teachers' => array_map($format, $elsewhere['teachers']),
                'rooms' => array_map($format, $elsewhere['rooms']),
            ],
        ];
    }

    /**
     * @param  array<int, GridCell>  $gridCells
     * @param  array<int, PlacementEvent>  $events
     */
    private function buildSchedulingContext(
        array $gridCells,
        array $events,
        ?array $payload,
        ?TimeGrid $timeGrid = null,
        ?string $semesterId = null,
        ?array $scope = null,
    ): SchedulingContext {
        $legalCellKeys = [];
        foreach ($gridCells as $cell) {
            $legalCellKeys[$cell->day.'|'.$cell->startMin.'|'.$cell->endMin] = true;
        }

        $instructorIds = [];
        foreach ($events as $event) {
            foreach ($event->teacherIds() as $teacherId) {
                $instructorIds[$teacherId] = true;
            }
        }
        $ids = array_keys($instructorIds);

        // Each term has its teachers' weeks (Phase 6, step 2): the one being built reads its own.
        $stated = $this->statedWindows($semesterId);
        $preferredMap = array_intersect_key($stated['preferred'], $instructorIds);
        $unavailableMap = array_intersect_key($stated['unavailable'], $instructorIds);

        if (is_array($payload)) {
            foreach ($payload as $row) {
                $instructorId = (string) ($row['instructor_id'] ?? '');
                if ($instructorId === '') {
                    continue;
                }
                $window = [
                    'day' => DayMapping::toLong((string) ($row['day_of_week'] ?? '')),
                    'startMin' => TimeUtil::toMinutes((string) ($row['start'] ?? '00:00')),
                    'endMin' => TimeUtil::toMinutes((string) ($row['end'] ?? '00:00')),
                ];

                $status = strtolower(trim((string) ($row['status'] ?? 'preferred')));
                if ($status === 'unavailable') {
                    $unavailableMap[$instructorId][] = $window;
                } else {
                    $preferredMap[$instructorId][] = $window;
                }
            }
        }

        $weeklyLimits = [];
        if ($ids !== []) {
            $rows = Instructor::query()
                ->whereIn('id', $ids)
                ->get(['id', 'min_work_hours_per_week', 'max_work_hours_per_week']);
            foreach ($rows as $row) {
                $weeklyLimits[(string) $row->id] = [
                    'min' => max(0, (int) $row->min_work_hours_per_week),
                    'max' => max(0, (int) $row->max_work_hours_per_week),
                ];
            }
        }

        // A faculty's week is placed around the other faculties' versions in
        // force (Phase 6, step 5): their teachers are busy then, their rooms taken.
        $elsewhere = $semesterId !== null ? $this->heldElsewhere($semesterId, $scope) : ['rooms' => [], 'teachers' => []];
        foreach ($elsewhere['teachers'] as $instructorId => $windows) {
            $unavailableMap[$instructorId] = array_merge($unavailableMap[$instructorId] ?? [], $windows);
        }

        // A teacher marks their week cell by cell, so nine to twelve arrives as
        // three separate hours. A lecture has to sit inside one window, and a
        // two-hour lecture fits none of them until the touching ones are joined
        // back into the stretch the teacher actually meant.
        foreach ($preferredMap as $instructorId => $windows) {
            $preferredMap[$instructorId] = self::mergeWindows($windows);
        }
        foreach ($unavailableMap as $instructorId => $windows) {
            $unavailableMap[$instructorId] = self::mergeWindows($windows);
        }

        return new SchedulingContext(
            $legalCellKeys,
            $preferredMap,
            $unavailableMap,
            $this->buildSharedStudentSectionPairs($events),
            $weeklyLimits,
            $timeGrid,
            ScopedConstraintStore::active(),
            $elsewhere['rooms'],
        );
    }

    /**
     * The rooms and teachers the other faculties' versions in force hold, for
     * a run over one faculty (Phase 6, step 5). A run over the whole
     * institution replaces every version of the term, and holds nothing back.
     *
     * @return array{rooms: array<string, list<array{day: string, startMin: int, endMin: int, weeks: string}>>, teachers: array<string, list<array{day: string, startMin: int, endMin: int, weeks: string}>>}
     */
    private function heldElsewhere(string $semesterId, ?array $scope): array
    {
        $facultyId = $scope['faculty_id'] ?? null;
        if (! $facultyId) {
            return ['rooms' => [], 'teachers' => []];
        }
        $others = SemesterSchedulePlan::query()
            ->whereIn('id', TimetableInForce::planIds($semesterId))
            ->whereNotNull('faculty_id')
            ->where('faculty_id', '!=', $facultyId)
            ->pluck('id')
            ->all();
        if ($others === []) {
            return ['rooms' => [], 'teachers' => []];
        }

        $rooms = [];
        $teachers = [];
        $columns = ['s.id', 's.room_id', 's.day_value', 's.start_time', 's.end_time', 'team.instructor_id'];
        $columns[] = 's.week_pattern';
        $rows = DB::table('schedule_sessions as s')
            ->join('course_section_instructors as carrier', 'carrier.id', '=', 's.section_instructor_id')
            ->join('course_section_instructors as team', 'team.section_id', '=', 'carrier.section_id')
            ->whereIn('s.schedule_plan_id', $others)
            ->get($columns);
        $seen = [];
        foreach ($rows as $row) {
            $window = [
                'day' => DayMapping::toLong((string) $row->day_value),
                'startMin' => TimeUtil::toMinutes(substr((string) $row->start_time, 0, 5)),
                'endMin' => TimeUtil::toMinutes(substr((string) $row->end_time, 0, 5)),
                // Held in alternate weeks, it only keeps them busy in those (Phase 6, step 6).
                'weeks' => WeekPattern::normalize($row->week_pattern ?? null),
            ];
            if (! isset($seen[$row->id])) {
                $rooms[(string) $row->room_id][] = $window;
                $seen[$row->id] = true;
            }
            $teachers[(string) $row->instructor_id][] = $window;
        }

        return ['rooms' => $rooms, 'teachers' => $teachers];
    }

    /**
     * The times each teacher prefers and the times they closed, hour by hour as
     * they marked them. A term's are tens of thousands, read once for a run and
     * as plain rows.
     *
     * @var array<string, array{preferred: array<string, list<array{day: string, startMin: int, endMin: int}>>, unavailable: array<string, list<array{day: string, startMin: int, endMin: int}>>}> by term
     */
    private array $statedWindows = [];

    /**
     * @return array{preferred: array<string, list<array{day: string, startMin: int, endMin: int}>>, unavailable: array<string, list<array{day: string, startMin: int, endMin: int}>>}
     */
    private function statedWindows(?string $semesterId): array
    {
        if (isset($this->statedWindows[$semesterId ?? ''])) {
            return $this->statedWindows[$semesterId ?? ''];
        }

        return $this->statedWindows[$semesterId ?? ''] = app(TableWatch::class)
            ->kept('generation.stated-weeks.'.($semesterId ?? 'all'), self::KEPT_MINUTES, fn (): array => self::readStatedWindows($semesterId));
    }

    /**
     * @return array{preferred: array<string, list<array{day: string, startMin: int, endMin: int}>>, unavailable: array<string, list<array{day: string, startMin: int, endMin: int}>>}
     */
    private static function readStatedWindows(?string $semesterId): array
    {
        $windows = ['preferred' => [], 'unavailable' => []];
        $rows = DB::table('instructor_availability_profiles as week')
            ->join('instructor_availability_cells as cell', 'cell.availability_profile_id', '=', 'week.id')
            ->when($semesterId !== null, fn ($q) => $q->where('week.semester_id', $semesterId))
            ->whereIn('cell.status', array_keys($windows))
            ->orderBy('week.id')->orderBy('cell.day_value')->orderBy('cell.start_time')
            ->get(['week.instructor_id', 'cell.day_value', 'cell.start_time', 'cell.end_time', 'cell.status']);
        foreach ($rows as $row) {
            $windows[$row->status][(string) $row->instructor_id][] = [
                'day' => DayMapping::toLong((string) $row->day_value),
                'startMin' => TimeUtil::toMinutes(substr((string) $row->start_time, 0, 5)),
                'endMin' => TimeUtil::toMinutes(substr((string) $row->end_time, 0, 5)),
            ];
        }

        return $windows;
    }

    /**
     * The same, touching hours joined into the stretches they meant. Asked for
     * every section while its week is planned.
     *
     * @var array<string, array{preferred: array<string, list<array{day: string, startMin: int, endMin: int}>>, unavailable: array<string, list<array{day: string, startMin: int, endMin: int}>>}> by term
     */
    private array $declaredWeeks = [];

    /** A run or a check begins: what the last one read of the teachers' weeks is forgotten, as a worker makes several. */
    private function readAnew(): void
    {
        $this->statedWindows = [];
        $this->declaredWeeks = [];
    }

    /**
     * @return array{preferred: array<string, list<array{day: string, startMin: int, endMin: int}>>, unavailable: array<string, list<array{day: string, startMin: int, endMin: int}>>}
     */
    private function declaredWeeks(?string $semesterId): array
    {
        return $this->declaredWeeks[$semesterId ?? ''] ??= array_map(
            fn (array $byTeacher) => array_map(self::mergeWindows(...), $byTeacher),
            $this->statedWindows($semesterId),
        );
    }

    /**
     * Whether a lecture of this length can be placed at all, given who teaches
     * it and what they have said about their week.
     *
     * The day having room for a three-hour lecture is not enough: if every
     * teacher of the section is only ever free in two-hour stretches, a
     * three-hour lecture has nowhere to go and the whole run fails on it.
     *
     * @param  list<string>  $instructorIds
     */
    private function lectureCanBePlaced(int $minutes, array $instructorIds, TimeGrid $timeGrid, ?string $semesterId = null): bool
    {
        $declared = $this->declaredWeeks($semesterId);

        foreach ($timeGrid->cellsFor($minutes) as $cell) {
            foreach ($instructorIds as $instructorId) {
                if (! self::insideDeclaredWeek($cell, $declared, $instructorId)) {
                    continue 2;
                }
            }

            return true;
        }

        return false;
    }

    /**
     * @param  array{preferred: array<string, list<array{day: string, startMin: int, endMin: int}>>, unavailable: array<string, list<array{day: string, startMin: int, endMin: int}>>}  $declared
     */
    private static function insideDeclaredWeek(GridCell $cell, array $declared, string $instructorId): bool
    {
        foreach ($declared['unavailable'][$instructorId] ?? [] as $window) {
            if ($window['day'] === $cell->day
                && TimeUtil::intervalsOverlap($cell->startMin, $cell->endMin, $window['startMin'], $window['endMin'])) {
                return false;
            }
        }

        // Only a closed time rules a place out; a preferred one is a wish.
        return true;
    }

    /**
     * Touching or overlapping windows of one day joined into single stretches;
     * a window held in alternate weeks only with others of the same weeks.
     *
     * @param  list<array{day: string, startMin: int, endMin: int, weeks?: string}>  $windows
     * @return list<array{day: string, startMin: int, endMin: int, weeks?: string}>
     */
    private static function mergeWindows(array $windows): array
    {
        $byDay = [];
        foreach ($windows as $window) {
            if ($window['endMin'] <= $window['startMin']) {
                continue;
            }
            $byDay[$window['day'].'|'.($window['weeks'] ?? WeekPattern::EVERY)][] = $window;
        }

        $merged = [];
        foreach ($byDay as $rows) {
            usort($rows, static fn (array $a, array $b): int => $a['startMin'] <=> $b['startMin']);
            $current = null;
            foreach ($rows as $row) {
                if ($current === null) {
                    $current = $row;

                    continue;
                }
                // Touching counts as joined: an hour ending at ten and one
                // starting at ten are one stretch of two hours.
                if ($row['startMin'] <= $current['endMin']) {
                    $current['endMin'] = max($current['endMin'], $row['endMin']);

                    continue;
                }
                $merged[] = $current;
                $current = $row;
            }
            if ($current !== null) {
                $merged[] = $current;
            }
        }

        return $merged;
    }

    /**
     * The college a department belongs to.
     *
     * Rules may be written about a whole college, and an event only knows its
     * department, so the two are joined here once rather than per event.
     *
     * @var array<string, string>|null
     */
    private ?array $facultyByDepartment = null;

    private function facultyOfDepartment(string $departmentId): ?string
    {
        if ($departmentId === '') {
            return null;
        }
        $this->facultyByDepartment ??= Department::query()
            ->pluck('faculty_id', 'id')
            ->map(fn ($id) => $id === null ? '' : (string) $id)
            ->all();

        $faculty = $this->facultyByDepartment[$departmentId] ?? '';

        return $faculty === '' ? null : $faculty;
    }

    /**
     * The pairs of this run's sections that share a student, from the seats
     * already given in them (a week accepted before): the rule on students'
     * gaps keeps such sections apart and close together. Only the run's own
     * sections are read, each student in each once, as plain rows: a term's
     * seats are tens of thousands, and every earlier term's would follow.
     *
     * @param  array<int, PlacementEvent>  $events
     * @return list<array{0: string, 1: string}>
     */
    private function buildSharedStudentSectionPairs(array $events): array
    {
        $sections = array_values(array_unique(array_filter(array_map(
            static fn (PlacementEvent $event) => $event->courseSectionId,
            $events,
        ))));
        sort($sections);

        // Kept as places in that list, four bytes a pair: a term has a hundred thousand.
        $name = 'generation.shared-students.'.hash('xxh128', implode('|', $sections));
        $pairs = unpack('N*', app(TableWatch::class)->kept($name, self::KEPT_MINUTES, fn (): string => self::pairsSharingStudents($sections)));

        return array_values(array_map(static fn (int $pair) => [$sections[$pair >> 16], $sections[$pair & 0xFFFF]], $pairs));
    }

    /** @param  list<string>  $sections */
    private static function pairsSharingStudents(array $sections): string
    {
        $placeOf = array_flip($sections);
        $placesByStudent = [];
        foreach (array_chunk($sections, 1000) as $chunk) {
            $rows = DB::table('enrollment_sections as taken')
                ->join('enrollments as seat', 'seat.id', '=', 'taken.enrollment_id')
                ->whereIn('taken.section_id', $chunk)
                ->distinct()
                ->get(['seat.student_id', 'taken.section_id']);
            foreach ($rows as $row) {
                $placesByStudent[$row->student_id][] = $placeOf[$row->section_id];
            }
        }

        $pairs = [];
        foreach ($placesByStudent as $places) {
            sort($places);
            $count = count($places);
            for ($i = 0; $i < $count; $i++) {
                for ($j = $i + 1; $j < $count; $j++) {
                    $pairs[$places[$i] << 16 | $places[$j]] = true;
                }
            }
        }

        return pack('N*', ...array_keys($pairs));
    }

    /**
     * @return array{settings: ScheduleSettings, db_row: ?ScheduleSetting}
     */
    private function resolveSettingsBundle(?array $payload, ?string $settingsId): array
    {
        if ($settingsId !== null && $settingsId !== '') {
            $row = ScheduleSetting::query()->findOrFail($settingsId);

            return [
                'settings' => ScheduleSettingsLoader::toScheduleSettings($row),
                'db_row' => $row,
            ];
        }
        if ($payload !== null && $payload !== []) {
            return [
                'settings' => ScheduleSettings::fromArray($payload),
                'db_row' => null,
            ];
        }

        $row = ScheduleSetting::query()->orderBy('created_at')->firstOrFail();

        return [
            'settings' => ScheduleSettingsLoader::toScheduleSettings($row),
            'db_row' => $row,
        ];
    }

    /**
     * @return array<int, RoomRef>
     */
    private function resolveRooms(?array $override, ?array $scope = null): array
    {
        if ($override !== null && $override !== []) {
            $list = [];
            foreach ($override as $room) {
                $list[] = new RoomRef(
                    (string) $room['id'],
                    (int) ($room['capacity'] ?? 0),
                    (bool) ($room['is_lab'] ?? false),
                    strtolower(trim((string) ($room['status'] ?? 'available'))),
                    isset($room['faculty_id']) && $room['faculty_id'] !== '' ? (string) $room['faculty_id'] : null,
                );
            }
            usort($list, fn (RoomRef $a, RoomRef $b) => strcmp($a->id, $b->id));

            return $list;
        }

        // A room belonging to one college is not available to another, but a
        // room belonging to none is shared and stays on the table for everyone.
        // Its building is read too: a room in a closed building is unavailable.
        $query = Room::query()->with('building.campus')->orderBy('name_en');
        $facultyId = $scope['faculty_id'] ?? null;
        if ($facultyId) {
            $query->where(function ($inner) use ($facultyId) {
                $inner->whereNull('faculty_id')->orWhere('faculty_id', $facultyId);
            });
        }

        $list = [];
        foreach ($query->get() as $room) {
            $list[] = new RoomRef(
                (string) $room->id,
                (int) $room->capacity,
                $room->isLabType(),
                $room->effectiveStatus(),
                // Whose it is: a lecture of another college is not placed in it.
                $room->faculty_id !== null ? (string) $room->faculty_id : null,
            );
        }

        return $list;
    }

    /**
     * @param  array<string, RoomRef>  $roomById
     * @param  list<array{id: string, carrier: string, day: string, startMin: int, endMin: int, roomId: string, weeks: string}>  $locked
     * @return array{events:array<int, PlacementEvent>,errors:list<string>,expected_counts:array<string,int>,locked_ids?:list<string>}
     */
    private function buildPlacementEvents(
        string $semesterId,
        ?array $baseDraft,
        ScheduleSettings $settings,
        array $roomById,
        ?array $scope = null,
        ?TimeGrid $timeGrid = null,
        array $locked = [],
    ): array {
        $timeGrid ??= TimeGrid::for($settings);
        $sessions = $baseDraft['sessions'] ?? null;
        if (is_array($sessions) && $sessions !== []) {
            return $this->eventsFromDraft($sessions, $settings, $semesterId, $roomById, $timeGrid);
        }

        return $this->eventsFromDatabase($semesterId, $scope, $settings, $timeGrid, $locked);
    }

    /**
     * The streams each lecture belongs to (PlacementEvent::$streams): the
     * students the study plans send together this term, a year of a
     * programme, take its required courses section by section in step, the
     * first section of each course with the first of the others, the second
     * with the second, and so on; a lab group goes with the theory section it
     * is tied to, and a course with fewer sections than the year has streams
     * serves several in turn. Electives are left out: their students are a
     * share of the year, and choose among them. A term no plan reaches, or a
     * course in no stream, leaves its lectures as they were.
     *
     * @param  array<int, PlacementEvent>  $events
     * @return array<int, PlacementEvent>
     */
    private function withStreams(array $events, string $semesterId): array
    {
        $streamsOf = $this->streamsBySection($events, $semesterId);

        return $streamsOf === [] ? $events : array_map(
            static fn (PlacementEvent $event) => isset($streamsOf[$event->courseSectionId])
                ? $event->withStreams(array_keys($streamsOf[$event->courseSectionId]))
                : $event,
            $events,
        );
    }

    /**
     * Each section's streams (withStreams), by name — a programme, a year,
     * a group — and with what the board shows of each: the department, the
     * year and the group's number.
     *
     * @param  array<int, PlacementEvent>  $events
     * @return array<string, array<string, array{department_id: string, level: int, group: int}>> section id => stream => what it is
     */
    private function streamsBySection(array $events, string $semesterId): array
    {
        $term = Semester::query()->find($semesterId);
        $cohorts = new PlanCohorts;
        $plans = $term !== null ? $cohorts->plans() : [];
        if ($plans === [] || $events === []) {
            return [];
        }
        $position = PlanCohorts::position($term);

        $sectionIds = array_values(array_unique(array_map(static fn (PlacementEvent $event) => $event->courseSectionId, $events)));
        $sections = [];
        foreach (array_chunk($sectionIds, 1000) as $chunk) {
            foreach (CourseSection::query()->whereIn('id', $chunk)->get(['id', 'course_id', 'parent_section_id', 'section_number']) as $section) {
                $sections[(string) $section->id] = $section;
            }
        }
        // Each course's sections with nothing above them, in their numbers' order.
        $roots = [];
        foreach ($sections as $id => $section) {
            $parent = $section->parent_section_id !== null ? (string) $section->parent_section_id : null;
            if ($parent === null || ! isset($sections[$parent])) {
                $roots[(string) $section->course_id][] = $id;
            }
        }
        foreach ($roots as $courseId => $ids) {
            usort($ids, fn (string $a, string $b) => strnatcmp((string) $sections[$a]->section_number, (string) $sections[$b]->section_number) ?: strcmp($a, $b));
            $roots[$courseId] = $ids;
        }

        $years = [];
        $departmentOf = [];
        foreach (DB::table('programs')->whereIn('id', array_keys($plans))->get(['id', 'department_id', 'level_thresholds', 'duration_semesters']) as $program) {
            $departmentOf[(string) $program->id] = (string) $program->department_id;
            $thresholds = json_decode((string) ($program->level_thresholds ?? '[]'), true);
            $years[(string) $program->id] = is_array($thresholds) && $thresholds !== []
                ? count($thresholds)
                : (int) ceil(((int) ($program->duration_semesters ?? 0)) / 2);
        }

        $streamsOf = [];
        foreach ($plans as $programId => $list) {
            for ($year = 1; $year <= ($years[$programId] ?? 0); $year++) {
                $semester = PlanCohorts::semesterOf($position, $year);
                if ($semester === null) {
                    continue;
                }
                $plan = PlanCohorts::planFor($list, $position['current_start'] + $position['ahead'] - ($year - 1));
                $courses = array_values(array_filter(
                    array_unique($plan['semesters'][$semester] ?? []),
                    fn (string $courseId) => ! isset($plan['electives'][$courseId]) && isset($roots[$courseId]),
                ));
                if (count($courses) < 2) {
                    continue;
                }
                $width = max(array_map(fn (string $courseId) => count($roots[$courseId]), $courses));
                foreach ($courses as $courseId) {
                    $count = count($roots[$courseId]);
                    for ($stream = 0; $stream < $width; $stream++) {
                        $streamsOf[$roots[$courseId][$stream % $count]][$programId.'|'.$year.'|'.($stream + 1)] = [
                            'department_id' => $departmentOf[$programId] ?? '',
                            'level' => $year,
                            'group' => $stream + 1,
                        ];
                    }
                }
            }
        }
        // A lab group or tutorial goes with the theory section it is tied to.
        foreach ($sections as $id => $section) {
            $parent = $section->parent_section_id !== null ? (string) $section->parent_section_id : null;
            if ($parent !== null && isset($streamsOf[$parent])) {
                $streamsOf[$id] = $streamsOf[$parent];
            }
        }

        return $streamsOf;
    }

    /** Whether a scope actually narrows anything. */
    private function isScoped(?array $scope): bool
    {
        return ! empty($scope['faculty_id'])
            || ! empty($scope['department_id'])
            || self::departmentIdsOf($scope) !== [];
    }

    /**
     * The departments a scope lists, when it lists several.
     *
     * @return list<string>
     */
    private static function departmentIdsOf(?array $scope): array
    {
        $ids = $scope['department_ids'] ?? [];
        if (! is_array($ids)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map('strval', $ids))));
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<string, RoomRef>  $roomById
     * @return array{events:array<int, PlacementEvent>,errors:list<string>,expected_counts:array<string,int>}
     */
    private function eventsFromDraft(array $rows, ScheduleSettings $settings, ?string $semesterId, array $roomById, ?TimeGrid $timeGrid = null): array
    {
        $timeGrid ??= TimeGrid::for($settings);
        $plannedBySection = [];
        $events = [];
        $errors = [];
        $expectedCounts = [];
        $index = 0;

        $facts = $this->weekFacts($rows);
        $sections = null;

        foreach ($rows as $rowIndex => $row) {
            $sectionInstructorId = (string) ($row['section_instructor_id'] ?? '');
            $courseOfferingId = (string) ($row['course_offering_id'] ?? '');
            if ($sectionInstructorId === '' || $courseOfferingId === '') {
                $errors[] = "sessions.{$rowIndex}: section_instructor_id and course_offering_id are required";

                continue;
            }

            $carrier = $facts['assignments'][$sectionInstructorId] ?? null;
            $offering = $facts['offerings'][$courseOfferingId] ?? null;
            if ($carrier === null || $offering === null) {
                $errors[] = "sessions.{$rowIndex}: invalid section/instructor/offering relation";

                continue;
            }

            if ($semesterId !== null && $semesterId !== '' && $offering['semester_id'] !== $semesterId) {
                $errors[] = "sessions.{$rowIndex}: course offering semester mismatch";

                continue;
            }

            if ($carrier['course_id'] !== $offering['course_id']) {
                $errors[] = "sessions.{$rowIndex}: section instructor does not match offering course";

                continue;
            }

            $providedInstructorId = (string) ($row['instructor_id'] ?? '');
            if ($providedInstructorId !== '' && $providedInstructorId !== $carrier['instructor_id']) {
                $errors[] = "sessions.{$rowIndex}: instructor_id does not match section instructor relation";

                continue;
            }

            if (! $carrier['active']) {
                $errors[] = "sessions.{$rowIndex}: instructor user is inactive";

                continue;
            }

            $roomId = isset($row['room_id']) ? (string) $row['room_id'] : '';
            if ($roomId !== '' && ! isset($roomById[$roomId])) {
                $errors[] = "sessions.{$rowIndex}: room_id is invalid";

                continue;
            }

            $courseId = (string) ($row['course_id'] ?? $offering['course_id']);
            $sectionId = (string) ($row['course_section_id'] ?? $row['section_id'] ?? $carrier['section_id']);
            $departmentId = (string) ($row['department_id'] ?? $offering['department_id']);
            if ($courseId !== $offering['course_id'] || $sectionId !== $carrier['section_id']) {
                $errors[] = "sessions.{$rowIndex}: provided course/section identifiers do not match DB relations";

                continue;
            }

            $enrollment = max(1, (int) ($row['enrollment'] ?? $row['capacity'] ?? $carrier['capacity']));
            $requiresLab = (bool) ($row['is_lab'] ?? $row['requires_lab'] ?? $carrier['lab']);

            // How long this meeting is: what the row says, else the first
            // meeting of the section's own plan, else one step of the grid
            // rather than a length nobody chose.
            $planned = function () use (&$sections, &$plannedBySection, $facts, $sectionId, $settings, $timeGrid): int {
                $sections ??= CourseSection::query()->with('course')
                    ->whereIn('id', array_unique(array_column($facts['assignments'], 'section_id')))->get()->keyBy('id');
                $plannedBySection[$sectionId] ??= SectionMeetingPlanner::meetings($sections[$sectionId]->course, $sections[$sectionId], $settings, $timeGrid);

                return $plannedBySection[$sectionId][0] ?? $settings->stepMinutes();
            };

            $fixed = null;
            $day = $row['day'] ?? null;
            $start = $row['start'] ?? null;
            $end = $row['end'] ?? null;
            if ($day !== null || $start !== null || $roomId !== '') {
                if (! $day || ! $start || $roomId === '') {
                    $errors[] = "sessions.{$rowIndex}: day/start/room_id must be provided together for fixed sessions";

                    continue;
                }
                $dayStr = DayMapping::toLong(strtolower((string) $day));
                $startMin = TimeUtil::toMinutes((string) $start);
                $endMin = $end ? TimeUtil::toMinutes((string) $end) : ($startMin + $planned());
                if ($startMin >= $endMin) {
                    $errors[] = "sessions.{$rowIndex}: start must be before end";

                    continue;
                }
                $fixed = new Placement($dayStr, $startMin, $endMin, $roomId, WeekPattern::normalize($row['week_pattern'] ?? null));
            }

            $events[] = new PlacementEvent(
                $index,
                isset($row['id']) ? (string) $row['id'] : null,
                $offering['course_id'],
                $carrier['section_id'],
                $carrier['instructor_id'],
                $courseOfferingId,
                $sectionInstructorId,
                $enrollment,
                $requiresLab,
                $offering['code'],
                $offering['name_en'],
                $fixed,
                $departmentId !== '' ? $departmentId : null,
                $fixed !== null ? ($fixed->endMin - $fixed->startMin) : $planned(),
                $this->facultyOfDepartment($departmentId),
                $carrier['team'],
                $carrier['shares'],
            );
            $expectedCounts[$sectionInstructorId] = ($expectedCounts[$sectionInstructorId] ?? 0) + 1;
            $index++;
        }

        return [
            'events' => $events,
            'errors' => $errors,
            'expected_counts' => $expectedCounts,
        ];
    }

    /**
     * What the rows of a week say by id alone: each assignment's section,
     * teacher and team, and each offering's course. The board has its week
     * checked after every move, and only the times and rooms it sends are new,
     * so this is kept for as long as none of it changes.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{assignments: array<string, array<string, mixed>>, offerings: array<string, array<string, mixed>>}
     */
    private function weekFacts(array $rows): array
    {
        $named = function (string $key) use ($rows): array {
            $ids = array_unique(array_filter(array_map(static fn ($row) => is_array($row) ? (string) ($row[$key] ?? '') : '', $rows)));
            sort($ids);

            return $ids;
        };
        $assignmentIds = $named('section_instructor_id');
        $offeringIds = $named('course_offering_id');
        $name = 'generation.week-facts.'.hash('xxh128', implode('|', [...$assignmentIds, ...$offeringIds]));

        return app(TableWatch::class)->kept($name, self::KEPT_MINUTES, function () use ($assignmentIds, $offeringIds): array {
            $assignments = [];
            foreach (array_chunk($assignmentIds, 1000) as $chunk) {
                $found = DB::table('course_section_instructors as carrier')
                    ->join('course_sections as section', 'section.id', '=', 'carrier.section_id')
                    ->whereIn('carrier.id', $chunk)
                    ->get(['carrier.id', 'carrier.section_id', 'carrier.instructor_id', 'section.course_id', 'section.capacity', 'section.section_type']);
                $teams = DB::table('course_section_instructors as taught')
                    ->join('instructors as teacher', 'teacher.id', '=', 'taught.instructor_id')
                    ->leftJoin('users as person', 'person.id', '=', 'teacher.user_id')
                    ->whereIn('taught.section_id', $found->pluck('section_id')->unique()->all())
                    ->orderBy('taught.created_at')->orderBy('taught.id')
                    ->get(['taught.id', 'taught.section_id', 'taught.instructor_id', 'taught.load_share', 'person.is_active'])
                    ->groupBy('section_id');
                foreach ($found as $row) {
                    $team = [];
                    $shares = [$row->instructor_id => 1.0];
                    $active = true;
                    foreach ($teams[$row->section_id] ?? [] as $member) {
                        $works = $member->is_active === null || (bool) $member->is_active;
                        if ($member->id === $row->id) {
                            $active = $works;
                        } elseif ($works) {
                            $team[$member->instructor_id] = true;
                        } else {
                            continue;
                        }
                        $shares[$member->instructor_id] = (float) ($member->load_share ?? 1);
                    }
                    $assignments[$row->id] = [
                        'section_id' => $row->section_id,
                        'course_id' => $row->course_id,
                        'capacity' => (int) $row->capacity,
                        'lab' => $row->section_type === 'lab',
                        'instructor_id' => $row->instructor_id,
                        'active' => $active,
                        'team' => array_keys($team),
                        'shares' => $shares,
                    ];
                }
            }
            $offerings = [];
            foreach (array_chunk($offeringIds, 1000) as $chunk) {
                $found = DB::table('course_offerings as offering')
                    ->join('courses as course', 'course.id', '=', 'offering.course_id')
                    ->whereIn('offering.id', $chunk)
                    ->get(['offering.id', 'offering.semester_id', 'offering.course_id', 'course.code', 'course.name_en', 'course.department_id']);
                foreach ($found as $row) {
                    $offerings[$row->id] = array_diff_key((array) $row, ['id' => true]);
                }
            }

            return ['assignments' => $assignments, 'offerings' => $offerings];
        });
    }

    /**
     * The locked lectures are kept where they are (Phase 6, step 6), each
     * taking the place of one of its section's meetings.
     *
     * @param  list<array{id: string, carrier: string, day: string, startMin: int, endMin: int, roomId: string, weeks: string}>  $locked
     * @return array{events:array<int, PlacementEvent>,errors:list<string>,expected_counts:array<string,int>,locked_ids:list<string>,kept_ids:list<string>}
     */
    private function eventsFromDatabase(string $semesterId, ?array $scope = null, ?ScheduleSettings $settings = null, ?TimeGrid $timeGrid = null, array $locked = []): array
    {
        $lockedByCarrier = [];
        foreach ($locked as $lecture) {
            $lockedByCarrier[$lecture['carrier']][] = $lecture;
        }
        $lockedIds = [];
        $keptIds = [];
        $settings ??= ScheduleSettings::fromArray([]);
        $timeGrid ??= TimeGrid::for($settings);
        $offerings = CourseOffering::query()
            ->where('semester_id', $semesterId)
            ->where('is_active', true)
            ->with(['course.department.faculty'])
            ->orderBy('id')
            ->get();
        // The term's own sections (Phase 6, step 4), a cancelled one left out;
        // before the migration, every section of the course, as v1 had it.
        $sectionsByCourse = CourseSection::query()
            ->whereIn('course_id', $offerings->pluck('course_id'))
            ->inTerm($semesterId)
            ->live()
            ->with('sectionInstructors')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (CourseSection $section) => (string) $section->course_id);

        // A teacher whose account is switched off teaches nothing.
        $away = DB::table('instructors as teacher')->join('users as person', 'person.id', '=', 'teacher.user_id')
            ->where('person.is_active', false)->pluck('teacher.id')->flip();

        // One college's week, or one department's, rather than the whole
        // institution's. A course reaches its faculty through its department,
        // so both narrow the same way.
        $departmentId = $scope['department_id'] ?? null;
        $departmentIds = self::departmentIdsOf($scope);
        $facultyId = $scope['faculty_id'] ?? null;
        if ($departmentId) {
            $offerings = $offerings->filter(
                fn ($offering) => (string) ($offering->course?->department_id ?? '') === (string) $departmentId
            );
        } elseif ($departmentIds !== []) {
            // A week put together department by department: what it has to
            // cover is those departments, all of their sections.
            $wanted = array_flip($departmentIds);
            $offerings = $offerings->filter(
                fn ($offering) => isset($wanted[(string) ($offering->course?->department_id ?? '')])
            );
        } elseif ($facultyId) {
            $offerings = $offerings->filter(
                fn ($offering) => (string) ($offering->course?->department?->faculty_id ?? '') === (string) $facultyId
            );
        }

        $events = [];
        $expectedCounts = [];
        $index = 0;

        foreach ($offerings as $offering) {
            $course = $offering->course;
            if ($course === null) {
                continue;
            }
            // Courses of a department, or of a whole faculty, that is switched
            // off are left out of generated timetables.
            $department = $course->department;
            if ($department !== null && ! (bool) $department->is_active) {
                continue;
            }
            if ($department?->faculty !== null && ! (bool) $department->faculty->is_active) {
                continue;
            }

            foreach ($sectionsByCourse[(string) $course->id] ?? [] as $section) {
                // Who will teach it decides what shape it can take, so they are
                // gathered before the plan is made rather than after.
                $active = $section->sectionInstructors
                    ->reject(fn (CourseSectionInstructor $csi) => isset($away[$csi->instructor_id]))
                    ->values();
                $teacherIds = $active->map(fn (CourseSectionInstructor $csi) => (string) $csi->instructor_id)->all();

                // The section's week: how many meetings, and how long each is.
                // A three-hour theory session and an hour and a half of lab
                // can belong to the same course.
                $meetings = SectionMeetingPlanner::meetings(
                    $course,
                    $section,
                    $settings,
                    $timeGrid,
                    fn (int $minutes): bool => $this->lectureCanBePlaced($minutes, $teacherIds, $timeGrid, $semesterId),
                );
                $requiresLab = $section->section_type === 'lab';
                $enrollment = max(1, (int) $section->capacity);
                foreach ($this->carriers($active) as $csi) {
                    [$team, $shares] = $this->teamOf($csi, $active);
                    foreach (self::meetingsKeeping($meetings, $lockedByCarrier[(string) $csi->id] ?? []) as [$meetingMinutes, $kept]) {
                        $events[] = new PlacementEvent(
                            $index,
                            $kept !== null && $kept['id'] !== '' ? $kept['id'] : null,
                            (string) $course->id,
                            (string) $section->id,
                            (string) $csi->instructor_id,
                            (string) $offering->id,
                            (string) $csi->id,
                            $enrollment,
                            $requiresLab,
                            $course->code,
                            $course->name_en,
                            $kept !== null ? new Placement($kept['day'], $kept['startMin'], $kept['endMin'], $kept['roomId'], $kept['weeks']) : null,
                            $course->department_id !== null ? (string) $course->department_id : null,
                            $meetingMinutes,
                            $department?->faculty_id !== null ? (string) $department->faculty_id : null,
                            $team,
                            $shares,
                        );
                        if ($kept !== null && $kept['id'] !== '') {
                            // Locked, it comes back locked; kept for the run alone, as it was.
                            if ($kept['lock'] ?? true) {
                                $lockedIds[] = $kept['id'];
                            } else {
                                $keptIds[] = $kept['id'];
                            }
                        }
                        $expectedCounts[(string) $csi->id] = ($expectedCounts[(string) $csi->id] ?? 0) + 1;
                        $index++;
                    }
                }
            }
        }

        return [
            'events' => $events,
            'errors' => [],
            'expected_counts' => $expectedCounts,
            'locked_ids' => $lockedIds,
            'kept_ids' => $keptIds,
        ];
    }

    /**
     * A section's meetings, its locked lectures taking the place of some
     * (Phase 6, step 6): a meeting of the same length first, then any; one
     * locked beyond what the week asks for is kept too, as a meeting more.
     *
     * @param  list<int>  $meetings  minutes
     * @param  list<array{id: string, carrier: string, day: string, startMin: int, endMin: int, roomId: string, weeks: string}>  $locked
     * @return list<array{0: int, 1: array<string, mixed>|null}> each meeting's minutes, and the lecture kept for it
     */
    private static function meetingsKeeping(array $meetings, array $locked): array
    {
        $slots = array_map(fn (int $minutes) => [$minutes, null], $meetings);
        foreach ([true, false] as $sameLength) {
            foreach ($slots as $k => [$minutes, $kept]) {
                if ($kept !== null) {
                    continue;
                }
                foreach ($locked as $j => $lecture) {
                    if ($sameLength && $minutes !== $lecture['endMin'] - $lecture['startMin']) {
                        continue;
                    }
                    $slots[$k] = [$lecture['endMin'] - $lecture['startMin'], $lecture];
                    unset($locked[$j]);

                    break;
                }
            }
        }
        foreach ($locked as $lecture) {
            $slots[] = [$lecture['endMin'] - $lecture['startMin'], $lecture];
        }

        return $slots;
    }

    /**
     * Who carries a section's lectures: its primary teacher (else the first
     * on it), the others joining the same lectures. Before the migration each
     * teacher on a section carried a week of their own, as in v1.
     *
     * @param  Collection<int, CourseSectionInstructor>  $assignments  active teachers, oldest first
     * @return list<CourseSectionInstructor>
     */
    private function carriers(Collection $assignments): array
    {
        if ($assignments->isEmpty()) {
            return [];
        }

        return [$assignments->firstWhere('role', 'primary') ?? $assignments->first()];
    }

    /**
     * The rest of a section's teachers on a lecture carried by one of them,
     * and every one's share of it.
     *
     * @param  Collection<int, CourseSectionInstructor>  $assignments  active teachers
     * @return array{0: list<string>, 1: array<string, float>}
     */
    private function teamOf(CourseSectionInstructor $carrier, Collection $assignments): array
    {
        $team = [];
        $shares = [(string) $carrier->instructor_id => (float) ($carrier->load_share ?? 1)];
        foreach ($assignments as $assignment) {
            if ((string) $assignment->id === (string) $carrier->id) {
                continue;
            }
            $team[] = (string) $assignment->instructor_id;
            $shares[(string) $assignment->instructor_id] = (float) ($assignment->load_share ?? 1);
        }

        return [array_values(array_unique($team)), $shares];
    }

    /**
     * @param  array<int, Placement>  $assignments
     * @param  array<int, PlacementEvent>  $events
     * @param  array<string, RoomRef>  $roomById
     * @param  array<int, GridCell>  $gridCells
     * @param  array<string, int>  $expectedCounts
     * @param  array<string, mixed>  $baseMeta
     * @param  list<string>  $lockedIds  the lectures kept where they were, still locked
     * @param  list<int>  $unplaced  lectures left to place by hand, by event index
     * @param  list<array<string, mixed>>  $preflight  what the week asks for that it does not have
     * @param  list<RoomRef>  $rooms
     */
    private function buildGenerationResponse(
        string $algorithm,
        array $assignments,
        array $events,
        ScheduleSettings $settings,
        array $roomById,
        array $gridCells,
        SchedulingContext $ctx,
        array $expectedCounts,
        array $baseMeta,
        array $lockedIds = [],
        array $unplaced = [],
        array $preflight = [],
        array $rooms = [],
        ?TimeGrid $timeGrid = null,
        ?ScheduleSettings $plain = null,
    ): array {
        // Where the rule this run let bend did bend (step 7): those lectures
        // come back marked, to be left out when the week is kept.
        $relaxation = $ctx->relaxation;
        $bends = $relaxation?->bends($assignments, $events) ?? [];
        $sessions = $this->assignmentsToSessions($assignments, $events, $lockedIds, $bends === [] ? [] : array_fill_keys(array_keys($bends), (string) $relaxation?->rule));
        $hardEval = $this->hardValidator->evaluate($assignments, $events, $settings, $roomById, $ctx);

        // A lecture left to place by hand is listed, not missing: the week is
        // whole without it, and the board offers it to be placed.
        foreach ($unplaced as $index) {
            $sid = $events[$index]->sectionInstructorId;
            if (isset($expectedCounts[$sid]) && --$expectedCounts[$sid] <= 0) {
                unset($expectedCounts[$sid]);
            }
        }
        $completenessErrors = $this->requiredSessionCompletenessErrors($events, $sessions, $expectedCounts, count($unplaced));

        $hardCount = $hardEval['count'] + count($completenessErrors);
        $hardBreakdown = $hardEval['by_constraint'];
        if ($completenessErrors !== []) {
            $hardBreakdown['required_sessions'] = ($hardBreakdown['required_sessions'] ?? 0) + count($completenessErrors);
        }
        $hardErrors = array_values(array_merge($hardEval['errors'], $completenessErrors));

        $softPenalty = isset($baseMeta['soft_penalty'])
            ? (float) $baseMeta['soft_penalty']
            : $this->softScorer->penalty($assignments, $events, $settings, $roomById, $gridCells, $ctx);
        // The week's own penalty: what its bends cost is said apart.
        $bendCost = $relaxation?->total($assignments, $events) ?? 0.0;
        $softPenalty = max(0.0, $softPenalty - $bendCost);

        $meta = array_merge($baseMeta, [
            'hard_violations' => $hardCount,
            'hard_breakdown' => $hardBreakdown,
            'soft_penalty' => $softPenalty,
            'violations_summary' => [
                'hard_count' => $hardCount,
            ],
            'complete' => $unplaced === [],
            'unplaced_count' => count($unplaced),
            'unplaced' => $this->unplacedRows($unplaced, $events, $assignments, $settings, $rooms, $ctx, $timeGrid ?? TimeGrid::for($settings)),
            'preflight' => $this->namedIssues($preflight, $events),
        ]);
        if ($relaxation !== null) {
            $meta['relaxed'] = [
                'rule' => $relaxation->rule,
                'count' => count($bends),
                'cost' => round($bendCost, 2),
                'lectures' => $this->bentRows($bends, $events, $assignments),
            ];
        }

        if ($hardErrors !== []) {
            $meta['validation_errors'] = $hardErrors;
        }

        $success = $hardCount === 0 && $sessions !== [];

        return [
            'success' => $success,
            'reason' => $success ? null : ($sessions === [] ? 'no lecture could be placed' : 'generated schedule violates hard constraints'),
            'algorithm' => $algorithm,
            'sessions' => $sessions,
            'meta' => $meta,
        ];
    }

    /**
     * @param  array<int, PlacementEvent>  $events
     * @param  array<int, array<string, mixed>>  $sessions
     * @param  array<string, int>  $expectedCounts
     * @param  int  $leftToPlace  lectures listed as still to place, so not missing
     * @return list<string>
     */
    private function requiredSessionCompletenessErrors(array $events, array $sessions, array $expectedCounts, int $leftToPlace = 0): array
    {
        $errors = [];

        if (count($sessions) !== count($events) - $leftToPlace) {
            $errors[] = 'Generated session count does not match required event count.';
        }

        $actualCounts = [];
        foreach ($sessions as $row) {
            $sid = (string) ($row['section_instructor_id'] ?? '');
            if ($sid === '') {
                continue;
            }
            $actualCounts[$sid] = ($actualCounts[$sid] ?? 0) + 1;
        }

        foreach ($expectedCounts as $sectionInstructorId => $expected) {
            $actual = $actualCounts[$sectionInstructorId] ?? 0;
            if ($actual !== $expected) {
                $errors[] = "Section-instructor {$sectionInstructorId} requires {$expected} sessions but {$actual} were generated.";
            }
        }

        foreach ($actualCounts as $sectionInstructorId => $actual) {
            if (! isset($expectedCounts[$sectionInstructorId])) {
                $errors[] = "Section-instructor {$sectionInstructorId} has {$actual} unexpected generated sessions.";
            }
        }

        return $errors;
    }

    /**
     * @return array<string, int>
     */
    private function expectedSessionCountsForSemester(string $semesterId, ?array $scope = null, ?ScheduleSettings $settings = null): array
    {
        // The same plan the generator works from, so "how many sessions should
        // exist" and "how many were placed" can never drift apart.
        $bundle = $this->eventsFromDatabase($semesterId, $scope, $settings);

        return $bundle['expected_counts'];
    }

    /**
     * @param  array<int, Placement>  $assignments
     * @param  array<int, PlacementEvent>  $events
     * @param  list<string>  $lockedIds  rows that come back locked
     * @param  array<int, string>  $bent  lectures that bend the rule let bend for the run, by event index => the rule
     * @return array<int, array<string, mixed>>
     */
    private function assignmentsToSessions(array $assignments, array $events, array $lockedIds = [], array $bent = []): array
    {
        $locked = array_flip($lockedIds);
        $out = [];
        foreach ($events as $event) {
            $placement = $assignments[$event->index] ?? null;
            if ($placement === null) {
                continue;
            }
            $row = [
                'day' => DayMapping::toShort($placement->day),
                'start' => TimeUtil::toHhmm($placement->startMin),
                'end' => TimeUtil::toHhmm($placement->endMin),
                'course_id' => $event->courseId,
                'course_section_id' => $event->courseSectionId,
                'section_id' => $event->courseSectionId,
                'instructor_id' => $event->instructorId,
                'course_offering_id' => $event->courseOfferingId,
                'section_instructor_id' => $event->sectionInstructorId,
                'room_id' => $placement->roomId,
                'week_pattern' => $placement->weeks,
            ];
            if ($event->rowId !== null) {
                $row['id'] = $event->rowId;
                if (isset($locked[$event->rowId])) {
                    $row['is_locked'] = true;
                }
            }
            if ($event->courseCode !== null) {
                $row['course_code'] = $event->courseCode;
            }
            if ($event->courseName !== null) {
                $row['course_name'] = $event->courseName;
            }
            if (isset($bent[$event->index])) {
                $row['bends'] = $bent[$event->index];
            }
            $out[] = $row;
        }

        return $out;
    }

    /**
     * The lectures that have somewhere to go, numbered afresh from zero (the
     * engines read events by their index), and where each one came from.
     *
     * @param  array<int, PlacementEvent>  $events
     * @param  list<int>  $nowhere
     * @return array{0: array<int, PlacementEvent>, 1: array<int, int>}
     */
    private function placeableEvents(array $events, array $nowhere): array
    {
        $skip = array_flip($nowhere);
        $out = [];
        $origin = [];
        foreach ($events as $event) {
            if (isset($skip[$event->index])) {
                continue;
            }
            $new = count($out);
            $out[$new] = $nowhere === [] ? $event : $event->withIndex($new);
            $origin[$new] = $event->index;
        }

        return [$out, $origin];
    }

    /**
     * @param  array<int, Placement>  $assignments  by the engines' numbering
     * @param  array<int, int>  $origin
     * @return array<int, Placement> by the week's own numbering
     */
    private function toOriginal(array $assignments, array $origin): array
    {
        $out = [];
        foreach ($assignments as $index => $placement) {
            $out[$origin[$index]] = $placement;
        }
        ksort($out);

        return $out;
    }

    /**
     * The lectures left to place, each with what it needs and why it could
     * not be placed (reason codes the board words).
     *
     * @param  list<int>  $unplaced
     * @param  array<int, PlacementEvent>  $events
     * @param  array<int, Placement>  $assignments
     * @param  list<RoomRef>  $rooms
     * @return list<array<string, mixed>>
     */
    private function unplacedRows(
        array $unplaced,
        array $events,
        array $assignments,
        ScheduleSettings $settings,
        array $rooms,
        SchedulingContext $ctx,
        TimeGrid $grid,
    ): array {
        if ($unplaced === []) {
            return [];
        }
        $names = $this->teacherNames(array_map(fn (int $index) => $events[$index]->instructorId, $unplaced));
        $rows = [];
        foreach ($unplaced as $index) {
            $event = $events[$index];
            $pool = CandidatePools::forEvent($settings, $event, $rooms, $grid, $ctx);
            $rows[] = [
                'course_id' => $event->courseId,
                'course_code' => $event->courseCode,
                'course_name' => $event->courseName,
                'course_section_id' => $event->courseSectionId,
                'section_instructor_id' => $event->sectionInstructorId,
                'course_offering_id' => $event->courseOfferingId,
                'instructor_id' => $event->instructorId,
                'instructor_name' => $names[$event->instructorId]['ar'] ?? null,
                'instructor_name_en' => $names[$event->instructorId]['en'] ?? null,
                'minutes' => $event->duration($settings),
                'enrollment' => $event->enrollment,
                'requires_lab' => $event->requiresLab,
                'reasons' => FeasibilityReport::whyUnplaced($event, $pool, $events, $assignments, $settings, $rooms, $ctx, $grid),
            ];
        }

        return $rows;
    }

    /**
     * The lectures that bent the rule let bend for the run (step 7), each with
     * where it went and what it bent, the teachers named.
     *
     * @param  array<int, array<string, mixed>>  $bends  event index => what it bent
     * @param  array<int, PlacementEvent>  $events
     * @param  array<int, Placement>  $assignments
     * @return list<array<string, mixed>>
     */
    private function bentRows(array $bends, array $events, array $assignments): array
    {
        if ($bends === []) {
            return [];
        }
        $teacherIds = [];
        foreach ($bends as $index => $detail) {
            $teacherIds[] = $events[$index]->instructorId;
            foreach ($detail['teachers'] ?? [] as $teacherId) {
                $teacherIds[] = $teacherId;
            }
            if (isset($detail['teacher'])) {
                $teacherIds[] = $detail['teacher'];
            }
        }
        $names = $this->teacherNames($teacherIds);
        $name = static fn (string $id): array => ['id' => $id, 'name' => $names[$id]['ar'] ?? null, 'name_en' => $names[$id]['en'] ?? null];

        $rows = [];
        foreach ($bends as $index => $detail) {
            $event = $events[$index];
            $placement = $assignments[$index];
            if (isset($detail['teachers'])) {
                $detail['teachers'] = array_map($name, $detail['teachers']);
            }
            if (isset($detail['teacher'])) {
                $detail['teacher'] = $name($detail['teacher']);
            }
            if (isset($detail['day'])) {
                $detail['day'] = DayMapping::toShort($detail['day']);
            }
            $rows[] = [
                'id' => $event->rowId,
                'course_id' => $event->courseId,
                'course_code' => $event->courseCode,
                'course_name' => $event->courseName,
                'course_section_id' => $event->courseSectionId,
                'section_instructor_id' => $event->sectionInstructorId,
                'course_offering_id' => $event->courseOfferingId,
                'instructor_id' => $event->instructorId,
                'instructor_name' => $names[$event->instructorId]['ar'] ?? null,
                'instructor_name_en' => $names[$event->instructorId]['en'] ?? null,
                'enrollment' => $event->enrollment,
                'requires_lab' => $event->requiresLab,
                'locked' => $event->isFixed(),
                'day' => DayMapping::toShort($placement->day),
                'start' => TimeUtil::toHhmm($placement->startMin),
                'end' => TimeUtil::toHhmm($placement->endMin),
                'room_id' => $placement->roomId,
                'week_pattern' => $placement->weeks,
                'detail' => $detail,
            ];
        }

        return $rows;
    }

    /**
     * The report's issues with the names a reader knows them by: a teacher's
     * name, a lecture's course.
     *
     * @param  list<array<string, mixed>>  $issues
     * @param  array<int, PlacementEvent>  $events
     * @return list<array<string, mixed>>
     */
    private function namedIssues(array $issues, array $events): array
    {
        $teacherIds = array_values(array_filter(array_map(fn (array $issue) => $issue['teacher_id'] ?? null, $issues)));
        $names = $teacherIds === [] ? [] : $this->teacherNames($teacherIds);

        return array_map(function (array $issue) use ($names, $events): array {
            if (isset($issue['teacher_id'])) {
                $issue['teacher_name'] = $names[$issue['teacher_id']]['ar'] ?? null;
                $issue['teacher_name_en'] = $names[$issue['teacher_id']]['en'] ?? null;
            }
            if (isset($issue['events'])) {
                $issue['courses'] = array_values(array_unique(array_filter(array_map(
                    fn (int $index) => $events[$index]->courseCode ?? null,
                    $issue['events'],
                ))));
                unset($issue['events']);
            }

            return $issue;
        }, $issues);
    }

    /**
     * @param  list<string>  $instructorIds
     * @return array<string, array{ar: ?string, en: ?string}>
     */
    private function teacherNames(array $instructorIds): array
    {
        $out = [];
        $rows = Instructor::query()
            ->with('user:id,full_name,name_en')
            ->whereIn('id', array_values(array_unique($instructorIds)))
            ->get(['id', 'user_id']);
        foreach ($rows as $row) {
            $out[(string) $row->id] = [
                'ar' => $row->user?->full_name,
                'en' => $row->user?->name_en ?: $row->user?->full_name,
            ];
        }

        return $out;
    }
}
