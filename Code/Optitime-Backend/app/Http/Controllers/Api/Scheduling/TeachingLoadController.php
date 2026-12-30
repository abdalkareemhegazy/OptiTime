<?php

namespace App\Http\Controllers\Api\Scheduling;

use App\Http\Controllers\Controller;
use App\Models\Instructor;
use App\Models\Semester;
use App\Services\Scheduling\TeachingLoads;
use App\Support\Access\Reach;
use App\Support\Access\UnitChoice;
use App\Support\Scheduling\TimetableInForce;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Teaching loads against their limits (Phase 6, step 10; the plan's
 * `/teaching-loads` and `/instructors/{id}/load`), for the people who run the
 * teaching: a head reads their department's teachers, a dean their faculty's,
 * the coordinator, academic affairs and senior management as far as their
 * role reaches.
 *
 * `GET /teaching-loads?semester_id=&faculty_id=|department_id=`: the unit's
 * teachers, each with their load in the term, the hours the published
 * timetable places for them, their limits and where the load stands; and the
 * unit's sections nobody teaches yet. `GET /instructors/{id}/load?semester_id=`:
 * one teacher's sections with their meetings.
 */
class TeachingLoadController extends Controller
{
    private const PERMISSION = 'teaching_load.view';

    /** The terms a picker offers, the latest first. */
    private const TERMS = 12;

    public function __construct(private readonly TeachingLoads $loads) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'faculty_id' => ['nullable', 'uuid', 'exists:faculties,id'],
            'department_id' => ['nullable', 'uuid', 'exists:departments,id'],
            'semester_id' => ['nullable', 'uuid', 'exists:semesters,id'],
        ]);

        $units = UnitChoice::reachable($user, self::PERMISSION);
        $global = Reach::isGlobal($user, self::PERMISSION);
        $unit = UnitChoice::chosen($data, $units, $global);
        UnitChoice::assertCovers($user, self::PERMISSION, $unit);

        $terms = $this->terms();
        $term = $this->term($data['semester_id'] ?? null, $terms);
        $base = [
            'terms' => $terms->map(fn (Semester $one) => $one->heading())->all(),
            'term' => $term?->heading(),
            'units' => $units,
            'unit' => $unit,
            // Whether the whole institution may be chosen.
            'global' => $global,
            'statuses' => TeachingLoads::STATUSES,
        ];
        if ($term === null) {
            return response()->json($base + ['published' => false, 'teachers' => [], 'totals' => TeachingLoads::emptyTotals()]);
        }

        return response()->json($base + $this->loads->report($term, UnitChoice::departmentIds($unit)));
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'semester_id' => ['nullable', 'uuid', 'exists:semesters,id'],
        ]);
        Reach::assertCovers($user, self::PERMISSION, Instructor::query()->with('user:id,department_id')->findOrFail($id)->user?->department_id);

        $term = $this->term($data['semester_id'] ?? null, $this->terms());
        if ($term === null) {
            return response()->json(['term' => null, 'published' => false, 'teacher' => null, 'sections' => []]);
        }

        return response()->json(['term' => $term->heading()] + $this->loads->teacher($id, $term));
    }

    /** @return Collection<int, Semester> */
    private function terms(): Collection
    {
        return Semester::query()->orderByDesc('start_date')->limit(self::TERMS)->get();
    }

    /**
     * The term asked for, else the one whose timetable is in force, else the latest.
     *
     * @param  Collection<int, Semester>  $terms
     */
    private function term(?string $id, Collection $terms): ?Semester
    {
        if ($id !== null) {
            return Semester::query()->find($id);
        }
        $running = TimetableInForce::semesterId();

        return ($running !== null ? $terms->firstWhere('id', $running) : null) ?? $terms->first();
    }
}
