<?php

namespace App\Http\Controllers\Api\Organization;

use App\Http\Controllers\Controller;
use App\Models\Faculty;
use App\Services\AuditLogger;
use App\Support\Access\Reach;
use App\Support\Organization\UnitLeaders;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The faculties, each with its dean and what it holds. Making one takes a
 * permission over the whole institution; a dean keeps their own.
 */
class FacultyController extends Controller
{
    /** An icon is stored inline, and the column holds about 64KB. */
    public const ICON_MAX_CHARS = 60000;

    public function index(Request $request): JsonResponse
    {
        $seen = Reach::facultyIds($request->user(), 'faculties.view');
        $faculties = Faculty::query()
            ->when($seen !== null, fn ($query) => $query->whereIn('id', $seen))
            ->withCount([
                'departments',
                'departments as active_departments_count' => fn ($query) => $query->where('is_active', true),
                'courses',
                'members',
            ])
            ->orderBy('code')->get();
        $deans = UnitLeaders::of($faculties);

        return response()->json($faculties->map(fn (Faculty $faculty) => $faculty->toArray() + ['dean' => $deans[$faculty->id]]));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, null);
        Reach::assertGlobal($request->user(), 'faculties.create');
        $faculty = Faculty::query()->create($data);
        AuditLogger::log($request->user(), 'faculties.create', Faculty::class, $faculty->id, $data, $request);

        return response()->json($faculty, 201);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $faculty = Faculty::query()->findOrFail($id);
        // A head sees their department's faculty without reaching it.
        $seen = Reach::facultyIds($request->user(), 'faculties.view');
        if ($seen !== null && ! in_array($id, $seen, true)) {
            Reach::assertCovers($request->user(), 'faculties.view', null, $id);
        }

        return response()->json($faculty);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $faculty = Faculty::query()->findOrFail($id);
        $data = $this->validated($request, $faculty);
        Reach::assertCovers($request->user(), 'faculties.update', null, $id);
        $faculty->update($data);
        AuditLogger::log($request->user(), 'faculties.update', Faculty::class, $id, $data, $request);

        return response()->json($faculty->fresh());
    }

    /** Empty departments go with it; with courses or people inside it is refused, and they are moved first. */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $faculty = Faculty::query()->withCount(['departments', 'courses', 'members'])->findOrFail($id);
        Reach::assertCovers($request->user(), 'faculties.delete', null, $id);
        if ($faculty->courses_count + $faculty->members_count > 0) {
            return response()->json([
                'message' => 'This faculty still holds courses or members.',
                'code' => 'has_dependents',
            ] + $faculty->only(['departments_count', 'courses_count', 'members_count']), 422);
        }
        $faculty->delete();
        AuditLogger::log($request->user(), 'faculties.delete', Faculty::class, $id, null, $request);

        return response()->json(['deleted' => true]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Faculty $faculty): array
    {
        $given = $faculty === null ? 'required' : 'sometimes';

        return $request->validate([
            'code' => [$given, 'required', 'string', 'max:50', Rule::unique('faculties', 'code')->ignore($faculty?->id)],
            'name_ar' => [$given, 'required', 'string', 'max:150'],
            'name_en' => [$given, 'required', 'string', 'max:150'],
            'graduation_hours' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:400'],
            'studying_level' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10'],
            'color' => ['sometimes', 'nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            // Where the faculty is housed.
            'building_id' => ['sometimes', 'nullable', 'uuid', 'exists:buildings,id'],
            'icon_url' => ['sometimes', 'nullable', 'string', 'max:'.self::ICON_MAX_CHARS],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }
}
