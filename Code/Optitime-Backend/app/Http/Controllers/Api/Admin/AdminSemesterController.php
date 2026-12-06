<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Semester;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Semesters, and everything planned inside them.
 *
 * Two rules the generic endpoint never held. First, "the current semester" has
 * to mean one semester: course offerings, the timetable board, teaching loads
 * and the weekly screens each looked it up on their own, and with two rows
 * switched on they could disagree about which one they were working in. Making
 * one current now switches every other one off, in the same transaction.
 *
 * Second, course_offerings and semester_schedule_plans both cascade from a
 * semester, and the plans carry every lecture and every mark. Deleting a
 * semester therefore erased a term's whole timetable without a word; it is now
 * refused while anything at all stands inside it.
 */
class AdminSemesterController extends Controller
{
    /** A term longer than two years is a typing slip, not a semester. */
    private const MAX_DAYS = 730;

    public function index(): JsonResponse
    {
        $rows = Semester::query()->orderByDesc('start_date')->get();
        $usage = $this->usageContext();

        return response()->json(
            $rows->map(fn (Semester $row) => $this->toResource($row, $usage, $rows))->values()->all()
        );
    }

    public function show(string $id): JsonResponse
    {
        $rows = Semester::query()->get();
        $row = $rows->firstWhere('id', $id) ?? abort(404);

        return response()->json($this->toResource($row, $this->usageContext(), $rows));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validateSemester($request, null);

        $row = DB::transaction(function () use ($data) {
            $row = Semester::query()->create($data + ['is_active' => $data['is_active'] ?? false]);
            if ($row->is_active) {
                $this->makeOnlyCurrent($row);
            }

            return $row;
        });

        AuditLogger::log($request->user(), 'semesters.create', Semester::class, $row->id, $data, $request);

        return response()->json($this->toResource($row->fresh(), $this->usageContext(), Semester::query()->get()), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $row = Semester::query()->findOrFail($id);
        $data = $this->validateSemester($request, $row);

        DB::transaction(function () use ($row, $data) {
            $row->update($data);
            if (array_key_exists('is_active', $data) && $data['is_active']) {
                $this->makeOnlyCurrent($row);
            }
        });

        AuditLogger::log($request->user(), 'semesters.update', Semester::class, $id, $data, $request);

        return response()->json($this->toResource($row->fresh(), $this->usageContext(), Semester::query()->get()));
    }

    /**
     * Makes one semester the current one. Every other semester is switched off
     * in the same transaction, so the screens cannot disagree about which term
     * they are working in.
     */
    public function makeCurrent(Request $request, string $id): JsonResponse
    {
        $row = Semester::query()->findOrFail($id);

        $switchedOff = DB::transaction(function () use ($row) {
            $row->forceFill(['is_active' => true])->save();

            return $this->makeOnlyCurrent($row);
        });

        // Its own action rather than a plain update: making a term current is
        // the change every other screen follows, and the trail should say so.
        AuditLogger::log($request->user(), 'semesters.make_current', Semester::class, $id, [
            'code' => $row->code,
            'name' => $row->name,
            'is_active' => true,
            'switched_off' => $switchedOff,
        ], $request);

        return response()->json([
            'semester' => $this->toResource($row->fresh(), $this->usageContext(), Semester::query()->get()),
            'switched_off' => $switchedOff,
        ]);
    }

    /**
     * A semester takes its course offerings, its timetables, every lecture in
     * them and the students' marks with it, so it goes only when it is empty —
     * and never while it is the current one.
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $row = Semester::query()->findOrFail($id);
        $counts = $this->usageContext()[(string) $row->id] ?? $this->emptyUsage();

        if ($row->is_active) {
            return response()->json([
                'message' => 'This is the current semester.',
                'code' => 'is_current',
            ] + $counts, 422);
        }

        if (array_sum($counts) > 0) {
            return response()->json([
                'message' => 'This semester still holds course offerings or timetables.',
                'code' => 'has_dependents',
            ] + $counts, 422);
        }

        $row->delete();
        AuditLogger::log($request->user(), 'semesters.delete', Semester::class, $id, ['code' => $row->code], $request);

        return response()->json(['deleted' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateSemester(Request $request, ?Semester $row): array
    {
        $creating = $row === null;
        $required = $creating ? 'required' : 'sometimes';

        foreach (['code', 'name', 'academic_year'] as $field) {
            if ($request->has($field)) {
                $request->merge([$field => trim((string) $request->input($field))]);
            }
        }

        $data = $request->validate([
            'code' => [$required, 'string', 'max:50'],
            'name' => [$required, 'string', 'max:150'],
            'academic_year' => [$required, 'string', 'max:20'],
            'start_date' => [$required, 'date'],
            'end_date' => [$required, 'date'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $errors = [];

        // A code identifies a semester, so "2026-S1" and "2026-s1" are the same
        // one; the unique index alone answers to the database collation.
        if (array_key_exists('code', $data)) {
            $taken = Semester::query()
                ->whereRaw('LOWER(code) = ?', [mb_strtolower($data['code'])])
                ->when($row !== null, fn ($query) => $query->where('id', '!=', $row->id))
                ->exists();
            if ($taken) {
                $errors['code'][] = 'Another semester already uses this code.';
            }
        }

        // Compared with what is stored, so a partial update cannot invert the term.
        $start = array_key_exists('start_date', $data) ? $data['start_date'] : $row?->start_date;
        $end = array_key_exists('end_date', $data) ? $data['end_date'] : $row?->end_date;
        if ($start !== null && $end !== null) {
            $startAt = Carbon::parse($start)->startOfDay();
            $endAt = Carbon::parse($end)->startOfDay();
            if ($endAt->lessThan($startAt)) {
                $errors['end_date'][] = 'The end date cannot be before the start date.';
            } elseif ($startAt->diffInDays($endAt) > self::MAX_DAYS) {
                $errors['end_date'][] = 'A semester cannot run longer than two years.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $data;
    }

    /**
     * @return int how many other semesters were switched off
     */
    private function makeOnlyCurrent(Semester $row): int
    {
        return (int) Semester::query()
            ->where('id', '!=', $row->id)
            ->where('is_active', true)
            ->update(['is_active' => false]);
    }

    /**
     * @return array{offerings_count:int, active_offerings_count:int, plans_count:int, published_plans_count:int, lectures_count:int, graded_count:int, jobs_count:int}
     */
    private function emptyUsage(): array
    {
        return [
            'offerings_count' => 0,
            'active_offerings_count' => 0,
            'plans_count' => 0,
            'published_plans_count' => 0,
            'lectures_count' => 0,
            'graded_count' => 0,
            'jobs_count' => 0,
        ];
    }

    /**
     * What each semester holds, read once per request.
     *
     * @return array<string, array<string, int>>
     */
    private function usageContext(): array
    {
        $usage = [];
        $cell = function (string $key) use (&$usage) {
            $usage[$key] ??= $this->emptyUsage();

            return $key;
        };

        $offerings = DB::table('course_offerings')
            ->groupBy('semester_id')
            ->select('semester_id')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active')
            ->get();
        foreach ($offerings as $registry) {
            $key = $cell((string) $registry->semester_id);
            $usage[$key]['offerings_count'] = (int) $registry->total;
            $usage[$key]['active_offerings_count'] = (int) $registry->active;
        }

        $plans = DB::table('semester_schedule_plans')
            ->groupBy('semester_id')
            ->select('semester_id')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN status = 'published' THEN 1 ELSE 0 END) as published")
            ->get();
        foreach ($plans as $registry) {
            $key = $cell((string) $registry->semester_id);
            $usage[$key]['plans_count'] = (int) $registry->total;
            $usage[$key]['published_plans_count'] = (int) $registry->published;
        }

        $lectures = DB::table('schedule_sessions as ss')
            ->join('semester_schedule_plans as p', 'p.id', '=', 'ss.schedule_plan_id')
            ->groupBy('p.semester_id')
            ->select('p.semester_id as semester_id')
            ->selectRaw('COUNT(*) as total')
            ->get();
        foreach ($lectures as $registry) {
            $key = $cell((string) $registry->semester_id);
            $usage[$key]['lectures_count'] = (int) $registry->total;
        }

        $graded = DB::table('schedule_session_students as sss')
            ->join('schedule_sessions as ss', 'ss.id', '=', 'sss.schedule_session_id')
            ->join('semester_schedule_plans as p', 'p.id', '=', 'ss.schedule_plan_id')
            ->whereNotNull('sss.grade_entered_at')
            ->groupBy('p.semester_id')
            ->select('p.semester_id as semester_id')
            ->selectRaw('COUNT(*) as total')
            ->get();
        foreach ($graded as $registry) {
            $key = $cell((string) $registry->semester_id);
            $usage[$key]['graded_count'] = (int) $registry->total;
        }

        $jobs = DB::table('schedule_generation_jobs')
            ->groupBy('semester_id')
            ->select('semester_id')
            ->selectRaw('COUNT(*) as total')
            ->get();
        foreach ($jobs as $registry) {
            $key = $cell((string) $registry->semester_id);
            $usage[$key]['jobs_count'] = (int) $registry->total;
        }

        return $usage;
    }

    /**
     * @param  array<string, array<string, int>>  $usage
     * @param  Collection<int, Semester>  $all
     * @return array<string, mixed>
     */
    private function toResource(Semester $row, array $usage, $all): array
    {
        $counts = $usage[(string) $row->id] ?? $this->emptyUsage();
        $start = $row->start_date ? Carbon::parse($row->start_date) : null;
        $end = $row->end_date ? Carbon::parse($row->end_date) : null;

        // Terms that cover the same days: usually a typo in one of them, and it
        // makes "which term is this lecture in" ambiguous for whoever reads it.
        $overlaps = [];
        foreach ($all as $other) {
            if ((string) $other->id === (string) $row->id || ! $start || ! $end) {
                continue;
            }
            $otherStart = $other->start_date ? Carbon::parse($other->start_date) : null;
            $otherEnd = $other->end_date ? Carbon::parse($other->end_date) : null;
            if ($otherStart && $otherEnd && $start->lte($otherEnd) && $end->gte($otherStart)) {
                $overlaps[] = (string) $other->id;
            }
        }

        return [
            'id' => $row->id,
            'code' => $row->code,
            'name' => $row->name,
            'academic_year' => $row->academic_year,
            'start_date' => $start?->toDateString(),
            'end_date' => $end?->toDateString(),
            'is_active' => (bool) $row->is_active,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
            'overlaps' => $overlaps,
        ] + $counts;
    }
}
