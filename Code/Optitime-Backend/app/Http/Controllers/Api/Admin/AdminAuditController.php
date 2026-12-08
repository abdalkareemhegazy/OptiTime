<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditCatalogue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class AdminAuditController extends Controller
{
    private const DEFAULT_PER_PAGE = 25;

    private const MAX_PER_PAGE = 200;

    /** Enough names to choose from without sending the whole staff list. */
    private const MAX_ACTORS = 60;

    /**
     * One page of the audit trail.
     *
     * The trail grows without end, so searching and filtering happen here
     * rather than in the browser: a page of rows is returned together with the
     * totals for the whole filtered trail, and the lists to filter by.
     *
     * Each row is flattened into what the page shows — who acted, what they
     * did, to which row — instead of the raw record, whose nested actor and
     * class names the page had to pick apart itself.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'page' => 'sometimes|integer|min:1',
            'per_page' => 'sometimes|integer|min:5|max:'.self::MAX_PER_PAGE,
            'event_type' => 'sometimes|nullable|string|in:success,info,warning,error',
            'module' => 'sometimes|nullable|string|max:80',
            'actor_id' => 'sometimes|nullable|uuid',
            // A day is given as a date; the range covers both days in full.
            'from' => 'sometimes|nullable|date',
            'to' => 'sometimes|nullable|date|after_or_equal:from',
            'q' => 'sometimes|nullable|string|max:190',
        ]);

        $perPage = (int) ($filters['per_page'] ?? self::DEFAULT_PER_PAGE);
        $page = $this->filtered($filters)
            ->with(['actor:id,full_name,email,role_id', 'actor.role:id,code,name_ar,name_en'])
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return response()->json([
            'data' => array_map($this->toRow(...), $page->items()),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
            // Counts for everything the filters match, not just this page.
            'summary' => $this->summary($filters),
            'modules' => $this->modules(),
            'actors' => $this->actors($filters),
        ]);
    }

    /**
     * How much has arrived since the administrator last looked.
     *
     * The trail had no notion of "new", so nothing could tell anybody that
     * something had happened. This answers a mark the client keeps, and says
     * how many of the new entries are worth interrupting someone for.
     *
     * Without a mark it answers zero rather than the size of the whole table:
     * a client opening for the first time should settle quietly, not show a
     * count of everything that ever happened.
     */
    public function newCount(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'since' => 'sometimes|nullable|date',
        ]);

        $latest = AuditLog::query()->max('created_at');
        $since = ! empty($filters['since']) ? Carbon::parse($filters['since']) : null;

        if ($since === null) {
            return response()->json([
                'count' => 0,
                'warning' => 0,
                'error' => 0,
                'latest_at' => $latest,
            ]);
        }

        $counts = AuditLog::query()
            ->where('created_at', '>', $since)
            ->selectRaw('event_type, COUNT(*) as total')
            ->groupBy('event_type')
            ->pluck('total', 'event_type');

        return response()->json([
            'count' => (int) $counts->sum(),
            // Only these two are worth a toast; the rest is the ordinary record
            // of everybody's work, including the reader's own.
            'warning' => (int) $counts->get('warning', 0),
            'error' => (int) $counts->get('error', 0),
            'latest_at' => $latest,
        ]);
    }

    /**
     * One entry as the page reads it.
     *
     * @return array<string, mixed>
     */
    private function toRow(AuditLog $log): array
    {
        $role = $log->actor?->role;

        return [
            'id' => (string) $log->id,
            'created_at' => $log->created_at?->toIso8601String(),
            'event_type' => (string) $log->event_type,
            'module' => (string) $log->module,
            'action' => (string) $log->action,
            // The page builds its sentence from the verb, so it is named here
            // once rather than parsed out of the action in the browser.
            'verb' => AuditCatalogue::verbFor((string) $log->action),
            'subject' => $log->description,
            'target_table' => $log->target_table,
            'target_id' => $log->target_id,
            'request_id' => $log->request_id,
            'ip_address' => $log->ip_address,
            'user_agent' => $log->user_agent,
            'metadata' => $log->metadata,
            'before_data' => $log->before_data,
            'after_data' => $log->after_data,
            'actor' => $log->actor_user_id === null ? null : [
                'id' => (string) $log->actor_user_id,
                'name' => $log->actor?->full_name,
                'email' => $log->actor?->email,
                'role_code' => $role?->code,
                'role_name_ar' => $role?->name_ar,
                'role_name_en' => $role?->name_en,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function filtered(array $filters): Builder
    {
        $query = AuditLog::query();

        if (! empty($filters['event_type'])) {
            $query->where('event_type', $filters['event_type']);
        }
        if (! empty($filters['module'])) {
            $query->where('module', $filters['module']);
        }
        if (! empty($filters['actor_id'])) {
            $query->where('actor_user_id', $filters['actor_id']);
        }
        if (! empty($filters['from'])) {
            $query->where('created_at', '>=', Carbon::parse($filters['from'])->startOfDay());
        }
        if (! empty($filters['to'])) {
            $query->where('created_at', '<=', Carbon::parse($filters['to'])->endOfDay());
        }

        $term = trim((string) ($filters['q'] ?? ''));
        if ($term !== '') {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
            $query->where(function (Builder $scope) use ($like) {
                foreach (['action', 'description', 'module', 'target_table', 'target_id', 'request_id', 'ip_address'] as $column) {
                    $scope->orWhere($column, 'like', $like);
                }
                $scope->orWhereHas('actor', function (Builder $actor) use ($like) {
                    $actor->where('full_name', 'like', $like)->orWhere('email', 'like', $like);
                });
            });
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, int>
     */
    private function summary(array $filters): array
    {
        $counts = $this->filtered($filters)
            ->selectRaw('event_type, COUNT(*) as total')
            ->groupBy('event_type')
            ->pluck('total', 'event_type');

        return [
            'total' => (int) $counts->sum(),
            'success' => (int) $counts->get('success', 0),
            'info' => (int) $counts->get('info', 0),
            'warning' => (int) $counts->get('warning', 0),
            'error' => (int) $counts->get('error', 0),
            // How busy the system has been today, and how many people did it.
            'today' => (int) $this->filtered($filters)->where('created_at', '>=', now()->startOfDay())->count(),
            'actors' => (int) $this->filtered($filters)->whereNotNull('actor_user_id')->distinct()->count('actor_user_id'),
        ];
    }

    /**
     * Every module the trail holds, whatever is being filtered right now, so
     * the filter does not lose the option that is currently chosen.
     *
     * @return list<string>
     */
    private function modules(): array
    {
        return AuditLog::query()
            ->whereNotNull('module')
            ->distinct()
            ->orderBy('module')
            ->pluck('module')
            ->filter()
            ->values()
            ->all();
    }

    /**
     * The people who appear in the filtered trail, for the actor picker.
     *
     * @param  array<string, mixed>  $filters
     * @return list<array<string, string|null>>
     */
    private function actors(array $filters): array
    {
        $ids = $this->filtered($filters)
            ->whereNotNull('actor_user_id')
            ->distinct()
            ->limit(self::MAX_ACTORS)
            ->pluck('actor_user_id')
            ->all();

        if ($ids === []) {
            return [];
        }

        return User::query()
            ->whereIn('id', $ids)
            ->orderBy('full_name')
            ->get(['id', 'full_name', 'email'])
            ->map(fn ($user) => [
                'id' => (string) $user->id,
                'name' => $user->full_name,
                'email' => $user->email,
            ])
            ->all();
    }
}
