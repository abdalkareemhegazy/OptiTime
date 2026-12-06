<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Instructor;
use App\Models\Specialization;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Specializations, and the teaching staff standing on them.
 *
 * instructors.specialization_id cascades on delete, and an instructor carries
 * their section assignments, every lecture placed for them, and the students'
 * marks on those lectures. Deleting a specialization therefore used to erase
 * all of it without a word. Now a deletion is refused while anyone teaches
 * under it, unless the request names another specialization to move the staff
 * to, which happens in the same transaction.
 */
class AdminSpecializationController extends Controller
{
    public function index(): JsonResponse
    {
        $usage = $this->usageContext();

        return response()->json(
            Specialization::query()->orderBy('code')->get()
                ->map(fn (Specialization $row) => $this->toResource($row, $usage))
                ->values()
                ->all()
        );
    }

    public function show(string $id): JsonResponse
    {
        $row = Specialization::query()->findOrFail($id);

        return response()->json($this->toResource($row, $this->usageContext()));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validateSpecialization($request, null);
        $row = Specialization::query()->create($data + ['is_active' => $data['is_active'] ?? true]);

        AuditLogger::log($request->user(), 'specializations.create', Specialization::class, $row->id, $data, $request);

        return response()->json($this->toResource($row->fresh(), $this->usageContext()), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $row = Specialization::query()->findOrFail($id);
        $data = $this->validateSpecialization($request, $row);
        $row->update($data);

        AuditLogger::log($request->user(), 'specializations.update', Specialization::class, $id, $data, $request);

        return response()->json($this->toResource($row->fresh(), $this->usageContext()));
    }

    /**
     * Deleting one that nobody teaches under is plain. While staff are attached
     * it is refused, unless "move_to" names another specialization to carry
     * them, in which case they move first and keep every lecture they hold.
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $row = Specialization::query()->findOrFail($id);
        $usage = $this->usageFor((string) $row->id);
        $moveTo = trim((string) $request->input('move_to', ''));

        if ($usage['instructors'] > 0 && $moveTo === '') {
            return response()->json([
                'message' => 'Teaching staff still belong to this specialization.',
                'code' => 'has_dependents',
                'instructors_count' => $usage['instructors'],
                'sections_count' => $usage['sections'],
                'lectures_count' => $usage['lectures'],
                'graded_count' => $usage['graded'],
            ], 422);
        }

        $moved = 0;
        if ($usage['instructors'] > 0) {
            $target = Specialization::query()->find($moveTo);
            if (! $target || (string) $target->id === (string) $row->id) {
                throw ValidationException::withMessages([
                    'move_to' => ['Choose another specialization for the teaching staff.'],
                ]);
            }
            if (! $target->is_active) {
                throw ValidationException::withMessages([
                    'move_to' => ['That specialization is switched off, so nobody can be moved to it.'],
                ]);
            }

            $moved = DB::transaction(function () use ($row, $target) {
                $count = Instructor::query()
                    ->where('specialization_id', $row->id)
                    ->update(['specialization_id' => $target->id]);
                $row->delete();

                return (int) $count;
            });
        } else {
            $row->delete();
        }

        AuditLogger::log($request->user(), 'specializations.delete', Specialization::class, $id, [
            'code' => $row->code,
            'moved_instructors' => $moved,
            'moved_to' => $moved > 0 ? $moveTo : null,
        ], $request);

        return response()->json(['deleted' => true, 'moved_instructors' => $moved]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateSpecialization(Request $request, ?Specialization $row): array
    {
        $creating = $row === null;
        $required = $creating ? 'required' : 'sometimes';

        if ($request->has('code')) {
            $request->merge(['code' => trim((string) $request->input('code'))]);
        }

        $data = $request->validate([
            'code' => [$required, 'string', 'max:50'],
            'name_ar' => [$required, 'string', 'max:150'],
            'name_en' => [$required, 'string', 'max:150'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        // A code identifies a specialization, so "SE" and "se" are the same one.
        // The unique index alone answers to the database collation, which made
        // this pass on one engine and fail with a server error on another.
        if (array_key_exists('code', $data)) {
            $taken = Specialization::query()
                ->whereRaw('LOWER(code) = ?', [mb_strtolower($data['code'])])
                ->when($row !== null, fn ($query) => $query->where('id', '!=', $row->id))
                ->exists();
            if ($taken) {
                throw ValidationException::withMessages([
                    'code' => ['Another specialization already uses this code.'],
                ]);
            }
        }

        foreach (['name_ar', 'name_en'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = trim((string) $data[$field]);
            }
        }

        return $data;
    }

    /**
     * Staff, teaching and marks under every specialization, read once per request.
     *
     * @return array<string, array{instructors:int, active:int, sections:int, lectures:int, graded:int}>
     */
    private function usageContext(): array
    {
        $usage = [];
        $cell = fn () => ['instructors' => 0, 'active' => 0, 'sections' => 0, 'lectures' => 0, 'graded' => 0];

        $staff = DB::table('instructors as i')
            ->join('users as u', 'u.id', '=', 'i.user_id')
            ->groupBy('i.specialization_id')
            ->select('i.specialization_id as specialization_id')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN u.is_active = 1 THEN 1 ELSE 0 END) as active')
            ->get();
        foreach ($staff as $registry) {
            $key = (string) $registry->specialization_id;
            $usage[$key] ??= $cell();
            $usage[$key]['instructors'] = (int) $registry->total;
            $usage[$key]['active'] = (int) $registry->active;
        }

        $sections = DB::table('course_section_instructors as csi')
            ->join('instructors as i', 'i.id', '=', 'csi.instructor_id')
            ->groupBy('i.specialization_id')
            ->select('i.specialization_id as specialization_id')
            ->selectRaw('COUNT(DISTINCT csi.section_id) as sections')
            ->get();
        foreach ($sections as $registry) {
            $key = (string) $registry->specialization_id;
            $usage[$key] ??= $cell();
            $usage[$key]['sections'] = (int) $registry->sections;
        }

        $lectures = DB::table('schedule_sessions as ss')
            ->join('course_section_instructors as csi', 'csi.id', '=', 'ss.section_instructor_id')
            ->join('instructors as i', 'i.id', '=', 'csi.instructor_id')
            ->groupBy('i.specialization_id')
            ->select('i.specialization_id as specialization_id')
            ->selectRaw('COUNT(*) as lectures')
            ->get();
        foreach ($lectures as $registry) {
            $key = (string) $registry->specialization_id;
            $usage[$key] ??= $cell();
            $usage[$key]['lectures'] = (int) $registry->lectures;
        }

        $graded = DB::table('schedule_session_students as sss')
            ->join('schedule_sessions as ss', 'ss.id', '=', 'sss.schedule_session_id')
            ->join('course_section_instructors as csi', 'csi.id', '=', 'ss.section_instructor_id')
            ->join('instructors as i', 'i.id', '=', 'csi.instructor_id')
            ->whereNotNull('sss.grade_entered_at')
            ->groupBy('i.specialization_id')
            ->select('i.specialization_id as specialization_id')
            ->selectRaw('COUNT(*) as graded')
            ->get();
        foreach ($graded as $registry) {
            $key = (string) $registry->specialization_id;
            $usage[$key] ??= $cell();
            $usage[$key]['graded'] = (int) $registry->graded;
        }

        return $usage;
    }

    /**
     * @return array{instructors:int, active:int, sections:int, lectures:int, graded:int}
     */
    private function usageFor(string $specializationId): array
    {
        return $this->usageContext()[$specializationId]
            ?? ['instructors' => 0, 'active' => 0, 'sections' => 0, 'lectures' => 0, 'graded' => 0];
    }

    /**
     * @param  array<string, array{instructors:int, active:int, sections:int, lectures:int, graded:int}>  $usage
     * @return array<string, mixed>
     */
    private function toResource(Specialization $row, array $usage): array
    {
        $counts = $usage[(string) $row->id]
            ?? ['instructors' => 0, 'active' => 0, 'sections' => 0, 'lectures' => 0, 'graded' => 0];

        return [
            'id' => $row->id,
            'code' => $row->code,
            'name_ar' => $row->name_ar,
            'name_en' => $row->name_en,
            'is_active' => (bool) $row->is_active,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
            'instructors_count' => $counts['instructors'],
            'active_instructors_count' => $counts['active'],
            'sections_count' => $counts['sections'],
            'lectures_count' => $counts['lectures'],
            'graded_count' => $counts['graded'],
        ];
    }
}
