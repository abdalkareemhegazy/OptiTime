<?php

namespace App\Http\Controllers\Api\Organization;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Services\AuditLogger;
use App\Support\Access\Reach;
use App\Support\Organization\DepartmentCode;
use App\Support\Organization\UnitLeaders;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The departments, each with its head and what it holds. A dean keeps those of
 * their faculty, and moves one only to a faculty they reach.
 */
class DepartmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $seen = Reach::departmentIds($request->user(), 'departments.view');
        $departments = Department::query()
            ->when($seen !== null, fn ($query) => $query->whereIn('id', $seen))
            ->withCount(['courses', 'users as members_count', 'programs'])
            ->orderBy('code')->get();
        $heads = UnitLeaders::of($departments);

        return response()->json($departments->map(fn (Department $department) => $department->toArray() + ['head' => $heads[$department->id]]));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, null);
        Reach::assertCovers($request->user(), 'departments.create', null, $data['faculty_id']);
        $department = Department::query()->create($data);
        AuditLogger::log($request->user(), 'departments.create', Department::class, $department->id, $data, $request);

        return response()->json($department, 201);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $department = Department::query()->findOrFail($id);
        Reach::assertCovers($request->user(), 'departments.view', $id, $department->faculty_id);

        return response()->json($department);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $department = Department::query()->findOrFail($id);
        $data = $this->validated($request, $department);
        Reach::assertCovers($request->user(), 'departments.update', $id, $department->faculty_id);
        if (($data['faculty_id'] ?? $department->faculty_id) !== $department->faculty_id) {
            Reach::assertCovers($request->user(), 'departments.update', null, $data['faculty_id']);
        }
        $department->update($data);
        AuditLogger::log($request->user(), 'departments.update', Department::class, $id, $data, $request);

        return response()->json($department->fresh());
    }

    /** With courses or people inside it is refused, and they are moved first: the database would take them all along. */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $department = Department::query()->withCount(['courses', 'users as members_count'])->findOrFail($id);
        Reach::assertCovers($request->user(), 'departments.delete', $id, $department->faculty_id);
        if ($department->courses_count + $department->members_count > 0) {
            return response()->json([
                'message' => 'This department still holds courses or members.',
                'code' => 'has_dependents',
            ] + $department->only(['courses_count', 'members_count']), 422);
        }
        $department->delete();
        AuditLogger::log($request->user(), 'departments.delete', Department::class, $id, null, $request);

        return response()->json(['deleted' => true]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Department $department): array
    {
        // Compared and kept in capitals ("se" is SE).
        if ($request->has('code')) {
            $request->merge(['code' => DepartmentCode::normalize((string) $request->input('code'))]);
        }
        $given = $department === null ? 'required' : 'sometimes';

        return $request->validate([
            'faculty_id' => [$given, 'required', 'uuid', 'exists:faculties,id'],
            // Two to four capital letters: it goes into university numbers.
            'code' => [$given, 'required', 'string', 'min:2', 'max:4', 'regex:'.DepartmentCode::PATTERN, Rule::unique('departments', 'code')->ignore($department?->id)],
            'name_ar' => [$given, 'required', 'string', 'max:150'],
            'name_en' => [$given, 'required', 'string', 'max:150'],
            'icon_url' => ['sometimes', 'nullable', 'string', 'max:'.FacultyController::ICON_MAX_CHARS],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }
}
