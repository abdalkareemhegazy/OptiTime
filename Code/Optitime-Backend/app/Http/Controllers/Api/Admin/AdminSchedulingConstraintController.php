<?php

namespace App\Http\Controllers\Api\Admin;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\SchedulingConstraint;
use App\Scheduling\ScopedRuleCatalogue;
use App\Services\AuditLogger;
use App\Services\Scheduling\ScopedConstraintStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Scheduling rules that belong to one thing (API reference §4:
 * `GET/PUT /admin/scheduling-constraints`).
 *
 * The whole list is saved at once, the way the constraints screen saves
 * everything else. Rows keep their ids across a save, so the trail can follow
 * one rule through its changes instead of seeing it deleted and born again.
 */
class AdminSchedulingConstraintController extends Controller
{
    /** At most this many rules: past it the screen is unreadable and the solver slow. */
    private const MAX_RULES = 200;

    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'rules' => ScopedConstraintStore::listing(App::getLocale()),
            'catalogue' => ScopedRuleCatalogue::all(),
            'scopes' => ScopedRuleCatalogue::SCOPES,
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $given = $request->input('rules');
        if (! is_array($given)) {
            throw ValidationException::withMessages(['rules' => __('validation.array', ['attribute' => 'rules'])]);
        }
        if (count($given) > self::MAX_RULES) {
            throw BusinessRuleException::of('SCH_TOO_MANY_CONSTRAINTS', 422, details: ['max' => self::MAX_RULES]);
        }

        $clean = [];
        $errors = [];
        foreach (array_values($given) as $index => $row) {
            $row = is_array($row) ? $row : [];
            $key = (string) ($row['rule_key'] ?? '');
            $scopeType = (string) ($row['scope_type'] ?? '');
            $scopeId = ($row['scope_id'] ?? null) === null ? null : (string) $row['scope_id'];

            if (! ScopedRuleCatalogue::isKnown($key)) {
                $errors["rules.{$index}.rule_key"] = __('validation.in', ['attribute' => 'rule_key']);

                continue;
            }
            if (! ScopedRuleCatalogue::allowsScope($key, $scopeType)) {
                $errors["rules.{$index}.scope_type"] = __('validation.in', ['attribute' => 'scope_type']);

                continue;
            }
            if ($scopeType === ScopedRuleCatalogue::GLOBAL_SCOPE) {
                $scopeId = null;
            } elseif (! ScopedConstraintStore::scopeExists($scopeType, $scopeId)) {
                // A rule about somebody who is not there would sit in the list
                // looking as though it did something.
                $errors["rules.{$index}.scope_id"] = __('validation.exists', ['attribute' => 'scope_id']);

                continue;
            }

            $value = ScopedRuleCatalogue::normalize($key, (array) ($row['value'] ?? []));
            if ($value === null) {
                $errors["rules.{$index}.value"] = __('validation.required', ['attribute' => 'value']);

                continue;
            }

            $clean[] = [
                'id' => isset($row['id']) && is_string($row['id']) && $row['id'] !== '' ? $row['id'] : null,
                'scope_type' => $scopeType,
                'scope_id' => $scopeId,
                'rule_key' => $key,
                'value' => $value,
                'is_hard' => (bool) ($row['is_hard'] ?? false),
                'weight' => max(1, min(10, (int) ($row['weight'] ?? 1))),
                'is_active' => (bool) ($row['is_active'] ?? true),
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($clean, $request): void {
            $kept = [];
            foreach ($clean as $row) {
                $id = $row['id'];
                unset($row['id']);
                $model = $id !== null ? SchedulingConstraint::query()->find($id) : null;
                if ($model !== null) {
                    $model->fill($row)->save();
                } else {
                    $model = SchedulingConstraint::query()->create(
                        $row + ['created_by' => $request->user()?->id]
                    );
                }
                $kept[] = (string) $model->id;
            }

            // Whatever was not sent back was taken off the screen.
            SchedulingConstraint::query()->whereNotIn('id', $kept === [] ? ['-'] : $kept)->delete();

            AuditLogger::log(
                $request->user(),
                'scheduling_constraints.update',
                SchedulingConstraint::class,
                null,
                ['count' => count($kept)],
                $request,
            );
        });

        return response()->json([
            'rules' => ScopedConstraintStore::listing(App::getLocale()),
            'catalogue' => ScopedRuleCatalogue::all(),
            'scopes' => ScopedRuleCatalogue::SCOPES,
        ]);
    }
}
