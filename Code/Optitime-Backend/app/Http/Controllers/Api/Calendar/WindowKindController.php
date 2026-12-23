<?php

namespace App\Http\Controllers\Api\Calendar;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\SemesterWindow;
use App\Services\AuditLogger;
use App\Support\Calendar\WindowKind;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The kinds of window a term can be given (App\Support\Calendar\WindowKind, a
 * setting), set by whoever sets the windows.
 *
 * Academic affairs adds kinds of its own, says whom each concerns and whether
 * they are told, renames a kind, retires one it no longer gives, and deletes
 * one of its own that no window has. The system's own kinds are never
 * deleted: the screens of their work are held to them by their codes.
 */
class WindowKindController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, null);
        $kind = WindowKind::list()->change(function (array $kinds) use ($data) {
            $kind = WindowKind::from($data + [
                'id' => (string) Str::uuid7(),
                'code' => $this->newCode($kinds),
                'is_builtin' => false,
                'is_active' => $data['is_active'] ?? true,
                'sort_order' => (int) collect($kinds)->max('sort_order') + 1,
            ]);

            return [[...$kinds, $kind->toArray()], $kind];
        }, $request->user()?->id);

        AuditLogger::log($request->user(), 'window_kinds.create', 'window_kinds', $kind->id, [
            'name_ar' => $kind->name_ar,
            'name_en' => $kind->name_en,
            'audiences' => $kind->audiences,
        ], $request);

        return response()->json($kind->present(), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $before = WindowKind::findById($id) ?? abort(404);
        $data = $this->validated($request, $before);
        $kind = WindowKind::list()->change(function (array $kinds) use ($id, $data) {
            $at = collect($kinds)->search(fn (array $one) => $one['id'] === $id);
            abort_if($at === false, 404);
            $kinds[$at] = WindowKind::from($data + $kinds[$at])->toArray();

            return [$kinds, WindowKind::from($kinds[$at])];
        }, $request->user()?->id);

        $was = array_intersect_key($before->toArray(), array_flip(WindowKind::FIELDS));
        $now = array_intersect_key($kind->toArray(), array_flip(WindowKind::FIELDS));
        $changed = array_keys(array_filter($now, fn ($value, $field) => $value !== $was[$field], ARRAY_FILTER_USE_BOTH));
        AuditLogger::record(
            action: 'window_kinds.update',
            user: $request->user(),
            entity: 'window_kinds',
            entityId: $kind->id,
            payload: ['name_ar' => $kind->name_ar, 'name_en' => $kind->name_en, 'fields' => $changed],
            request: $request,
            before: array_intersect_key($was, array_flip($changed)),
            after: array_intersect_key($now, array_flip($changed)),
        );

        return response()->json($kind->present());
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $kind = WindowKind::findById($id) ?? abort(404);
        if ($kind->is_builtin) {
            throw BusinessRuleException::of('CAL_WINDOW_KIND_BUILT_IN', 409);
        }
        // Its windows keep their days in the calendar's history: retired, not deleted.
        $windows = SemesterWindow::query()->where('type', $kind->code)->count();
        if ($windows > 0) {
            throw BusinessRuleException::of('CAL_WINDOW_KIND_IN_USE', 409, details: ['windows' => $windows]);
        }
        WindowKind::list()->change(fn (array $kinds) => [
            array_values(array_filter($kinds, fn (array $one) => $one['id'] !== $id)),
            null,
        ], $request->user()?->id);

        AuditLogger::log($request->user(), 'window_kinds.delete', 'window_kinds', $id, [
            'name_ar' => $kind->name_ar,
            'name_en' => $kind->name_en,
        ], $request);

        return response()->json(['deleted' => true]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?WindowKind $kind): array
    {
        foreach (['name_ar', 'name_en', 'about_ar', 'about_en'] as $field) {
            if ($request->has($field)) {
                $value = trim((string) $request->input($field));
                $request->merge([$field => $value === '' && str_starts_with($field, 'about') ? null : $value]);
            }
        }

        $required = $kind ? 'sometimes' : 'required';
        $data = $request->validate([
            'name_ar' => [$required, 'string', 'max:120'],
            'name_en' => [$required, 'string', 'max:120'],
            'about_ar' => ['sometimes', 'nullable', 'string', 'max:300'],
            'about_en' => ['sometimes', 'nullable', 'string', 'max:300'],
            'audiences' => [$kind ? 'sometimes' : 'present', 'array'],
            'audiences.*' => ['string', Rule::in(array_keys(WindowKind::AUDIENCES))],
            'announces' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        if (array_key_exists('audiences', $data)) {
            $data['audiences'] = array_values(array_unique($data['audiences']));
        }
        foreach (['announces', 'is_active'] as $flag) {
            if (array_key_exists($flag, $data)) {
                $data[$flag] = (bool) $data[$flag];
            }
        }

        $errors = [];
        // Two kinds are never called the same: a calendar could not tell them apart.
        $others = WindowKind::ordered()->reject(fn (WindowKind $one) => $one->id === $kind?->id);
        foreach (['name_ar', 'name_en'] as $field) {
            if (isset($data[$field]) && $others->contains(fn (WindowKind $one) => $one->{$field} === $data[$field])) {
                $errors[$field][] = 'taken';
            }
        }
        // Told, it has to concern somebody.
        if (($data['announces'] ?? $kind?->announces) && ($data['audiences'] ?? $kind?->audiences ?? []) === []) {
            $errors['audiences'][] = 'nobody_to_tell';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $data;
    }

    /**
     * A code for a kind of academic affairs' own: never shown, never changed.
     *
     * @param  list<array<string, mixed>>  $kinds
     */
    private function newCode(array $kinds): string
    {
        $taken = array_flip(array_column($kinds, 'code'));
        do {
            $code = 'own_'.Str::lower(Str::random(12));
        } while (isset($taken[$code]));

        return $code;
    }
}
