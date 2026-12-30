<?php

namespace App\Http\Controllers;

use App\Enums\WindowType;
use App\Http\Requests\GenerateScheduleRequest;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\ScheduleGenerationJob;
use App\Models\Semester;
use App\Services\AuditLogger;
use App\Services\Calendar\WindowService;
use App\Services\ScheduleGenerateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ScheduleGenerationController extends Controller
{
    /** The runs a coordinator's history lists: their own latest. */
    private const HISTORY = 15;

    public function generate(GenerateScheduleRequest $request): JsonResponse
    {
        $v = $request->validated();
        // Building a term's timetable is held to its windows, once it has any.
        app(WindowService::class)->assertOpen(Semester::query()->find($v['semester_id']), WindowType::Timetabling);
        $job = ScheduleGenerationJob::query()->create([
            'requested_by_user_id' => $request->user()?->id,
            'status' => 'queued',
            'algorithm' => (string) $v['algorithm'],
            'semester_id' => (string) $v['semester_id'],
            'request_payload' => $v,
            'progress' => 0,
            'queued_at' => now(),
        ] + ([
            // What it was asked, beside it, so a history need not read the request (Phase 6, step 7).
            'faculty_id' => $v['faculty_id'] ?? null,
            'department_id' => $v['department_id'] ?? null,
            'mode' => $v['mode'] ?? 'all',
            'relaxed_rule' => $v['relax_rule'] ?? null,
        ]));

        // Asking for a timetable is one of the heaviest things anybody does
        // here, and until now it left no trace of who asked or for which term.
        AuditLogger::record(
            action: 'schedule.queued',
            user: $request->user(),
            entity: ScheduleGenerationJob::class,
            entityId: $job->id,
            payload: array_filter([
                'algorithm' => (string) $job->algorithm,
                'semester_id' => (string) $job->semester_id,
                'mode' => $v['mode'] ?? null,
                'relax_rule' => $v['relax_rule'] ?? null,
            ]),
            request: $request,
        );

        return response()->json([
            'job_id' => $job->id,
            'status' => $job->status,
            'message' => 'Schedule generation queued. It will be processed by cron.',
        ], 202);
    }

    /**
     * What a run would start from, without running it (Phase 6, step 7): the
     * lectures and rooms in its scope, the lectures with nowhere to go and
     * why, and what the week asks for that it does not have — the run's own
     * preparation, a few seconds for a whole term, said before anybody waits
     * for a search. Nothing is written.
     */
    public function check(Request $request, ScheduleGenerateService $service): JsonResponse
    {
        $v = $request->validate(GenerateScheduleRequest::weekRules());
        // A whole term's places are held while they are counted, as a run holds them.
        $limit = (string) config('optitime.generation.memory_limit', '');
        if ($limit !== '') {
            @ini_set('memory_limit', $limit);
        }

        return response()->json($service->check(
            (string) $v['semester_id'],
            $v['settings_id'] ?? null,
            [
                'faculty_id' => $v['faculty_id'] ?? null,
                'department_id' => $v['department_id'] ?? null,
            ],
            (array) ($v['locked_sessions'] ?? []),
            (array) ($v['kept_sessions'] ?? []),
            $v['relax_rule'] ?? null,
        ));
    }

    /**
     * The asker's latest runs for a term (Phase 6, step 7): what each was
     * asked, how long it took and what it came to, without the weeks they
     * made — a finished one is opened again by its own address.
     */
    public function index(Request $request): JsonResponse
    {
        $v = $request->validate([
            'semester_id' => 'required|uuid|exists:semesters,id',
        ]);
        $columns = [
            'id', 'status', 'algorithm', 'semester_id', 'progress', 'error_message',
            'queued_at', 'started_at', 'finished_at', 'created_at',
        ];
        $runs = ScheduleGenerationJob::query()
            ->where('requested_by_user_id', $request->user()?->id)
            ->where('semester_id', $v['semester_id'])
            ->orderByDesc('created_at')
            ->limit(self::HISTORY)
            ->get(array_merge(array_merge($columns, [
                'faculty_id', 'department_id', 'mode', 'relaxed_rule', 'phase', 'best_objective',
                'objective_value', 'hard_violations', 'placed_count', 'unplaced_count', 'bent_count', 'stats',
            ]), [
                // A run asked for before its own columns were kept says what it was asked in its request.
                'request_payload->faculty_id as asked_faculty_id',
                'request_payload->department_id as asked_department_id',
                'request_payload->mode as asked_mode',
                'request_payload->relax_rule as asked_relax_rule',
            ]));
        $asked = static fn ($value): ?string => is_string($value) && $value !== '' && $value !== 'null' ? $value : null;
        foreach ($runs as $job) {
            $job->setAttribute('faculty_id', $asked($job->faculty_id) ?? $asked($job->asked_faculty_id));
            $job->setAttribute('department_id', $asked($job->department_id) ?? $asked($job->asked_department_id));
            $job->setAttribute('mode', $asked($job->mode) ?? $asked($job->asked_mode) ?? 'all');
            $job->setAttribute('relaxed_rule', $asked($job->relaxed_rule) ?? $asked($job->asked_relax_rule));
        }

        $faculties = Faculty::query()->whereIn('id', $runs->pluck('faculty_id')->filter()->unique()->values())->get(['id', 'name_ar', 'name_en'])->keyBy('id');
        $departments = Department::query()->whereIn('id', $runs->pluck('department_id')->filter()->unique()->values())->get(['id', 'name_ar', 'name_en'])->keyBy('id');
        $named = static fn ($row): ?array => $row === null ? null : ['id' => (string) $row->id, 'name_ar' => $row->name_ar, 'name_en' => $row->name_en];

        return response()->json([
            'data' => $runs->map(fn (ScheduleGenerationJob $job) => [
                'job_id' => $job->id,
                'status' => $job->status,
                'algorithm' => $job->algorithm,
                'progress' => (int) $job->progress,
                'queued_at' => $job->queued_at,
                'started_at' => $job->started_at,
                'finished_at' => $job->finished_at,
                'duration_ms' => $job->started_at !== null && $job->finished_at !== null
                    ? (int) round($job->started_at->diffInMilliseconds($job->finished_at))
                    : null,
                'error_message' => $job->error_message === null ? null : mb_substr((string) $job->error_message, 0, 160),
                'has_result' => $job->status === 'completed',
                'faculty' => $named($faculties[(string) $job->faculty_id] ?? null),
                'department' => $named($departments[(string) $job->department_id] ?? null),
                'mode' => $job->mode,
                'relaxed_rule' => $job->relaxed_rule,
            ] + ([
                'objective_value' => $job->objective_value,
                'hard_violations' => $job->hard_violations,
                'placed_count' => $job->placed_count,
                'unplaced_count' => $job->unplaced_count,
                'bent_count' => $job->bent_count,
                'trajectory' => self::trajectoryOf($job),
            ]))->values(),
        ]);
    }

    /**
     * Stops a generation that is waiting or running: the job is marked
     * cancelled at once, and the run notices within a second or so and ends
     * without keeping anything (`ProcessScheduleGenerationJobs`). Only whoever
     * asked for it may stop it, as only they may follow it.
     */
    public function cancel(string $id, Request $request): JsonResponse
    {
        $job = ScheduleGenerationJob::query()->findOrFail($id);
        $this->ensureRequester($job, $request);

        $stopped = ScheduleGenerationJob::query()
            ->whereKey($job->id)
            ->whereIn('status', ['queued', 'running'])
            ->update([
                'status' => 'cancelled',
                'error_message' => 'Stopped by the requester.',
                'finished_at' => now(),
            ]);

        if ($stopped === 0) {
            // It finished (or failed) a moment before: what it left is there to read.
            return response()->json([
                'job_id' => $job->id,
                'status' => (string) $job->fresh()?->status,
                'message' => 'The generation is no longer running.',
            ], 409);
        }

        AuditLogger::record(
            action: 'schedule.cancelled',
            user: $request->user(),
            entity: ScheduleGenerationJob::class,
            entityId: $job->id,
            payload: [
                'algorithm' => (string) $job->algorithm,
                'semester_id' => (string) $job->semester_id,
                'was' => (string) $job->status,
                'progress' => (int) $job->progress,
            ],
            request: $request,
        );

        return response()->json([
            'job_id' => $job->id,
            'status' => 'cancelled',
        ]);
    }

    public function show(string $id, Request $request): JsonResponse
    {
        $job = ScheduleGenerationJob::query()->findOrFail($id);
        $this->ensureRequester($job, $request);

        $response = [
            'job_id' => $job->id,
            'status' => $job->status,
            'progress' => (int) $job->progress,
            'algorithm' => $job->algorithm,
            'semester_id' => $job->semester_id,
            'queued_at' => $job->queued_at,
            'started_at' => $job->started_at,
            'finished_at' => $job->finished_at,
            'error_message' => $job->error_message,
        ];
        // What it is doing while it runs, and what it came to (Phase 6, step 7).
        $stats = is_array($job->stats) ? $job->stats : [];
        $response += [
            'phase' => $job->phase,
            'best_objective' => $job->best_objective,
            'objective_value' => $job->objective_value,
            'mode' => $job->mode,
            'relaxed_rule' => $job->relaxed_rule,
            'live' => is_array($stats['live'] ?? null) ? $stats['live'] : [],
            'state' => is_array($stats['state'] ?? null) ? $stats['state'] : null,
        ];

        if ($job->status === 'completed') {
            $response['result'] = $job->result_payload;
        } elseif ($job->status === 'failed' && is_array($job->result_payload)) {
            // The reason and diagnostics let the UI explain the failure; the
            // (unusable) session list is left out to keep the response small.
            $result = $job->result_payload;
            unset($result['sessions']);
            $response['result'] = $result;
        }

        if ($job->status === 'queued') {
            $response['queue_position'] = ScheduleGenerationJob::query()
                ->where('status', 'queued')
                ->where('queued_at', '<', $job->queued_at)
                ->count() + 1;
        }

        return response()->json($response);
    }

    /**
     * A finished run's penalty over time, small: what its engine kept, else
     * what was written while it ran.
     *
     * @return list<array{0: int, 1: float}>
     */
    private static function trajectoryOf(ScheduleGenerationJob $job): array
    {
        $stats = is_array($job->stats) ? $job->stats : [];
        foreach (['trajectory', 'live'] as $key) {
            if (is_array($stats[$key] ?? null) && count($stats[$key]) > 1) {
                return array_values($stats[$key]);
            }
        }

        return [];
    }

    /** Only whoever asked for a generation may follow or stop it. */
    private function ensureRequester(ScheduleGenerationJob $job, Request $request): void
    {
        if ($job->requested_by_user_id !== null && $request->user() !== null && $job->requested_by_user_id !== $request->user()->id) {
            abort(403);
        }
    }
}
