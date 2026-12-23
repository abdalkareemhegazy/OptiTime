<?php

namespace App\Http\Controllers\Api\Organization;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Campus;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The institution's campuses (API reference §5: `/campuses`).
 *
 * A campus is only a name, a code and an address; what matters about it is
 * what stands on it, so every row carries its buildings, rooms and seats.
 */
class CampusController extends Controller
{
    /** Letters, digits and dashes, starting with a letter or digit. */
    public const CODE_PATTERN = '/^[A-Z0-9][A-Z0-9-]*$/';

    public function index(): JsonResponse
    {
        $rows = Campus::query()
            ->withCount(['buildings', 'rooms'])
            ->withSum('rooms as seats', 'capacity')
            ->orderBy('code')
            ->get()
            ->map(fn (Campus $campus) => $this->present($campus));

        return response()->json($rows->values()->all());
    }

    public function show(string $id): JsonResponse
    {
        return response()->json($this->present($this->counted($id)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, null);
        $campus = Campus::query()->create($data);
        AuditLogger::log($request->user(), 'campuses.create', Campus::class, $campus->id, $data, $request);

        return response()->json($this->present($this->counted($campus->id)), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $campus = Campus::query()->findOrFail($id);
        $data = $this->validated($request, $campus);
        $campus->update($data);
        AuditLogger::log($request->user(), 'campuses.update', Campus::class, $campus->id, $data, $request);

        return response()->json($this->present($this->counted($campus->id)));
    }

    /**
     * A campus goes only once nothing stands on it: its buildings hold rooms,
     * and the rooms hold lectures.
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $campus = Campus::query()->withCount('buildings')->findOrFail($id);
        if ($campus->buildings_count > 0) {
            throw BusinessRuleException::of('ORG_HAS_DEPENDENTS', 422, details: [
                'buildings_count' => (int) $campus->buildings_count,
            ]);
        }

        $campus->delete();
        AuditLogger::log($request->user(), 'campuses.delete', Campus::class, $id, [
            'code' => $campus->code,
            'name_ar' => $campus->name_ar,
            'name_en' => $campus->name_en,
        ], $request);

        return response()->json(['deleted' => true]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Campus $campus): array
    {
        // Codes are compared as capitals, so "main" and "MAIN" are one code.
        if ($request->has('code')) {
            $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        }

        $sometimes = $campus ? ['sometimes'] : [];

        return $request->validate([
            'code' => [...$sometimes, 'required', 'string', 'min:2', 'max:10', 'regex:'.self::CODE_PATTERN,
                Rule::unique('campuses', 'code')->ignore($campus?->id)],
            'name_ar' => [...$sometimes, 'required', 'string', 'max:150'],
            'name_en' => [...$sometimes, 'required', 'string', 'max:150'],
            'address_ar' => ['nullable', 'string', 'max:255'],
            'address_en' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }

    private function counted(string $id): Campus
    {
        return Campus::query()
            ->withCount(['buildings', 'rooms'])
            ->withSum('rooms as seats', 'capacity')
            ->findOrFail($id);
    }

    /** @return array<string, mixed> */
    private function present(Campus $campus): array
    {
        return [
            'id' => $campus->id,
            'code' => $campus->code,
            'name_ar' => $campus->name_ar,
            'name_en' => $campus->name_en,
            'address_ar' => $campus->address_ar,
            'address_en' => $campus->address_en,
            'is_active' => (bool) $campus->is_active,
            'buildings_count' => (int) ($campus->buildings_count ?? 0),
            'rooms_count' => (int) ($campus->rooms_count ?? 0),
            'seats' => (int) ($campus->seats ?? 0),
            'created_at' => $campus->created_at?->toIso8601String(),
            'updated_at' => $campus->updated_at?->toIso8601String(),
        ];
    }
}
