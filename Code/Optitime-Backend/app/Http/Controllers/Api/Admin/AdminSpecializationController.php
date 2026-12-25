<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Instructor;
use App\Models\Specialization;
use App\Services\AuditLogger;
use App\Support\Database\TableWatch;
use App\Support\Organization\Colleges;
use App\Support\Scheduling\Seats;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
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
    /** A specialization's figures are made again at least this often, in minutes, and whenever one changes. */
    private const USAGE_KEPT = 720;

    public function __construct(private readonly TableWatch $watch) {}

    public function index(): JsonResponse
    {
        $usage = $this->usage();

        return response()->json(Specialization::query()->orderBy('code')->get()->map(fn (Specialization $row) => $this->toResource($row, $usage)));
    }

    /**
     * The specializations' page in one answer: each with its figures, the
     * departments its teachers belong to and their ranks, and the colleges
     * those departments are named by. Only counts are given, never who, so
     * whoever may see the specializations sees all of it.
     */
    public function register(): JsonResponse
    {
        $usage = $this->usage();
        $spread = $this->spread();

        return response()->json([
            'specializations' => Specialization::query()->orderBy('code')->get()
                ->map(fn (Specialization $row) => $this->toResource($row, $usage) + [
                    'departments' => $spread['departments'][$row->id] ?? [],
                    'ranks' => $spread['ranks'][$row->id] ?? [],
                ])->all(),
            'faculties' => Colleges::within(null)->all(),
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $row = Specialization::query()->findOrFail($id);

        return response()->json($this->toResource($row, $this->usage()));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validateSpecialization($request, null);
        $row = Specialization::query()->create($data + ['is_active' => $data['is_active'] ?? true]);

        AuditLogger::log($request->user(), 'specializations.create', Specialization::class, $row->id, $data, $request);

        return response()->json($this->toResource($row->fresh(), $this->usage()), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $row = Specialization::query()->findOrFail($id);
        $data = $this->validateSpecialization($request, $row);
        $row->update($data);

        AuditLogger::log($request->user(), 'specializations.update', Specialization::class, $id, $data, $request);

        return response()->json($this->toResource($row->fresh(), $this->usage()));
    }

    /**
     * Deleting one that nobody teaches under is plain. While staff are attached
     * it is refused, unless "move_to" names another specialization to carry
     * them, in which case they move first and keep every lecture they hold.
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $row = Specialization::query()->findOrFail($id);
        $usage = self::figuresOf($row, $this->usage());
        $moveTo = trim((string) $request->input('move_to', ''));

        if ($usage['instructors_count'] > 0 && $moveTo === '') {
            return response()->json([
                'message' => 'Teaching staff still belong to this specialization.',
                'code' => 'has_dependents',
            ] + Arr::except($usage, 'active_instructors_count'), 422);
        }

        $moved = 0;
        if ($usage['instructors_count'] > 0) {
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
     * Staff, teaching and marks under every specialization.
     *
     * @return array<string, array<string, int>> each figure, by specialization
     */
    private function usage(): array
    {
        $teachers = fn () => DB::table('instructors as teacher');
        $taught = fn () => $teachers()->join('course_section_instructors as assignment', 'assignment.instructor_id', '=', 'teacher.id');
        $held = fn () => $taught()->join('schedule_sessions as lecture', 'lecture.section_instructor_id', '=', 'assignment.id');
        $count = fn (Builder $query, string $what = '*') => $query->groupBy('teacher.specialization_id')
            ->selectRaw("teacher.specialization_id as id, count({$what}) as total")->pluck('total', 'id')->all();

        return $this->watch->kept('specializations.usage', self::USAGE_KEPT, fn () => [
            'instructors_count' => $count($teachers()),
            'active_instructors_count' => $count($teachers()->join('users as person', 'person.id', '=', 'teacher.user_id')->where('person.is_active', true)),
            'sections_count' => $count($taught(), 'distinct assignment.section_id'),
            'lectures_count' => $count($held()),
            // From the grades out: never more of them than seats, and far fewer until a term ends.
            'graded_count' => $count(Seats::gradedFrom(DB::table('final_grades as grade'))
                ->join('instructors as teacher', 'teacher.id', '=', 'seat_teaching.instructor_id')),
        ]);
    }

    /**
     * Where each specialization's teachers are, and their ranks: the most first.
     * A teacher of no department is counted under a null one, and one of no
     * rank under a null rank, so the counts add up to its teachers.
     *
     * @return array{departments: array<string, list<array{id: ?string, count: int}>>, ranks: array<string, list<array{key: ?string, count: int}>>}
     */
    private function spread(): array
    {
        $count = fn (string $column) => DB::table('instructors as teacher')
            ->join('users as person', 'person.id', '=', 'teacher.user_id')
            ->groupBy('teacher.specialization_id', $column)
            ->selectRaw("teacher.specialization_id as specialization, {$column} as value, count(*) as total")
            ->get()->groupBy('specialization');
        $listed = fn ($rows, string $name) => $rows->map(fn ($one) => [$name => $one->value, 'count' => (int) $one->total])
            ->sortBy([['count', 'desc'], [$name, 'asc']])->values()->all();

        return $this->watch->kept('specializations.spread', self::USAGE_KEPT, fn () => [
            'departments' => $count('person.department_id')->map(fn ($rows) => $listed($rows, 'id'))->all(),
            'ranks' => $count('teacher.academic_rank')->map(fn ($rows) => $listed($rows, 'key'))->all(),
        ]);
    }

    /**
     * @param  array<string, array<string, int>>  $usage
     * @return array<string, int>
     */
    private static function figuresOf(Specialization $row, array $usage): array
    {
        return array_map(fn (array $figure) => (int) ($figure[$row->id] ?? 0), $usage);
    }

    /**
     * @param  array<string, array<string, int>>  $usage
     * @return array<string, mixed>
     */
    private function toResource(Specialization $row, array $usage): array
    {
        return [
            'id' => $row->id,
            'code' => $row->code,
            'name_ar' => $row->name_ar,
            'name_en' => $row->name_en,
            'is_active' => (bool) $row->is_active,
        ] + self::figuresOf($row, $usage);
    }
}
