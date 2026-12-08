<?php

namespace App\Http\Controllers\Api\System;

use App\Http\Controllers\Controller;
use App\Models\HealthCheckResult;
use App\Services\AuditLogger;
use App\Services\System\HealthChecker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * How the system is doing (API reference §4 and §25: `/admin/health`,
 * `/health`, `/ready`).
 *
 * The public probes say only "up" or "not ready", nothing about versions or
 * settings; the administrators' view runs every check and shows the last day
 * of history.
 */
class HealthController extends Controller
{
    public function __construct(private readonly HealthChecker $checker) {}

    /** Liveness: the application answers. */
    public function live(): JsonResponse
    {
        return response()->json(['status' => 'ok']);
    }

    /** Readiness: the database and the cache answer too. */
    public function ready(): JsonResponse
    {
        try {
            DB::select('select 1');
            cache()->put('optitime.ready', 1, 10);
        } catch (\Throwable) {
            return response()->json(['status' => 'unavailable'], 503);
        }

        return response()->json(['status' => 'ok']);
    }

    public function index(): JsonResponse
    {
        $checks = $this->checker->run();

        return response()->json([
            'status' => HealthChecker::overall($checks),
            'checked_at' => now()->toIso8601String(),
            'checks' => $checks,
            'history' => $this->history(),
        ]);
    }

    /** Runs the checks now and keeps the result in the history. */
    public function run(Request $request): JsonResponse
    {
        $checks = $this->checker->record();
        AuditLogger::log($request->user(), 'health.run', 'health_check_results', null, ['status' => HealthChecker::overall($checks)], $request);

        return response()->json([
            'status' => HealthChecker::overall($checks),
            'checked_at' => now()->toIso8601String(),
            'checks' => $checks,
            'history' => $this->history(),
        ]);
    }

    /**
     * The last 24 hours per check: how many runs ended in each status, and
     * when the last problem was seen.
     *
     * @return array<string, array{ok: int, warning: int, failed: int, last_problem_at: ?string, last_problem: ?string}>
     */
    private function history(): array
    {
        $since = now()->subDay();
        $counts = HealthCheckResult::query()
            ->where('created_at', '>=', $since)
            ->selectRaw('check_name, status, count(*) as total')
            ->groupBy('check_name', 'status')
            ->get();

        $out = [];
        foreach (HealthChecker::CHECKS as $name) {
            $out[$name] = ['ok' => 0, 'warning' => 0, 'failed' => 0, 'last_problem_at' => null, 'last_problem' => null];
        }
        foreach ($counts as $row) {
            if (isset($out[$row->check_name][$row->status])) {
                $out[$row->check_name][$row->status] = (int) $row->total;
            }
        }

        $problems = HealthCheckResult::query()
            ->where('created_at', '>=', $since)
            ->where('status', '!=', HealthChecker::OK)
            ->orderByDesc('created_at')
            ->get(['check_name', 'message', 'created_at'])
            ->unique('check_name');
        foreach ($problems as $problem) {
            if (isset($out[$problem->check_name])) {
                $out[$problem->check_name]['last_problem_at'] = $problem->created_at?->toIso8601String();
                $out[$problem->check_name]['last_problem'] = $problem->message;
            }
        }

        return $out;
    }
}
