<?php

namespace App\Http\Controllers\Api\Calendar;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Semester;
use App\Services\AuditLogger;
use App\Support\Calendar\TermCalendar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Academic years (API reference §6: `/academic-years`).
 *
 * A year is written "2026/2027" and has its own first and last day, which
 * its semesters lie within. Years do not overlap: a day belongs to one year.
 * One year is the current one — the year of the current semester, so a year
 * is made current by hand only while no semester of another year is current.
 */
class AcademicYearController extends Controller
{
    /** A "year" of more than two is a typing slip. */
    private const MAX_DAYS = 730;

    public function index(): JsonResponse
    {
        $rows = AcademicYear::query()->withCount('semesters')->orderByDesc('starts_on')->get();

        return response()->json($rows->map(fn (AcademicYear $year) => $year->present())->values()->all());
    }

    public function show(string $id): JsonResponse
    {
        return response()->json(AcademicYear::query()->withCount('semesters')->findOrFail($id)->present());
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, null);
        $year = AcademicYear::query()->create($data);

        AuditLogger::log($request->user(), 'academic_years.create', AcademicYear::class, $year->id, $data, $request);

        return response()->json($year->loadCount('semesters')->present(), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $year = AcademicYear::query()->findOrFail($id);
        $data = $this->validated($request, $year);

        $before = [];
        foreach (array_keys($data) as $field) {
            $value = $year->getAttribute($field);
            $before[$field] = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value;
        }
        $year->fill($data)->save();

        $changed = array_filter($data, fn ($value, $field) => ($before[$field] ?? null) != $value, ARRAY_FILTER_USE_BOTH);
        AuditLogger::record(
            action: 'academic_years.update',
            user: $request->user(),
            entity: AcademicYear::class,
            entityId: $year->id,
            payload: ['code' => $year->code, 'fields' => array_keys($changed)],
            request: $request,
            before: array_intersect_key($before, $changed),
            after: $changed,
        );

        return response()->json($year->loadCount('semesters')->present());
    }

    /**
     * The current year follows the current semester. With a semester of
     * another year current, making this one current would leave the two
     * disagreeing, so it is refused: making one of this year's semesters
     * current moves the year along with it.
     */
    public function makeCurrent(Request $request, string $id): JsonResponse
    {
        $year = AcademicYear::query()->findOrFail($id);
        $semester = Semester::query()->where('is_active', true)->first();
        if ($semester && $semester->academic_year_id !== $year->id) {
            throw BusinessRuleException::of('CAL_CURRENT_SEMESTER_ELSEWHERE', 409, details: [
                'semester_code' => $semester->code,
                'semester_name_ar' => $semester->name_ar,
                'semester_name_en' => $semester->name_en,
            ]);
        }

        $switchedOff = $year->makeCurrent();
        AuditLogger::log($request->user(), 'academic_years.make_current', AcademicYear::class, $id, [
            'code' => $year->code,
            'switched_off' => $switchedOff,
        ], $request);

        return response()->json([
            'academic_year' => $year->fresh()->loadCount('semesters')->present(),
            'switched_off' => $switchedOff,
        ]);
    }

    /** A year goes only when it holds no semester and is not the current one. */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $year = AcademicYear::query()->withCount('semesters')->findOrFail($id);
        if ($year->semesters_count > 0) {
            throw BusinessRuleException::of('CAL_YEAR_HAS_SEMESTERS', 409, details: [
                'semesters_count' => (int) $year->semesters_count,
            ]);
        }
        if ($year->is_current) {
            throw BusinessRuleException::of('CAL_YEAR_IS_CURRENT', 409);
        }

        $year->delete();
        AuditLogger::log($request->user(), 'academic_years.delete', AcademicYear::class, $id, ['code' => $year->code], $request);

        return response()->json(['deleted' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?AcademicYear $year): array
    {
        $required = $year === null ? 'required' : 'sometimes';

        // "2026-2027" and "2026/27" are the same year as "2026/2027".
        if ($request->has('code')) {
            $raw = trim((string) $request->input('code'));
            $request->merge(['code' => TermCalendar::normalizeYearCode($raw) ?? $raw]);
        }

        $data = $request->validate([
            'code' => [$required, 'string', 'max:9'],
            'starts_on' => [$required, 'date_format:Y-m-d'],
            'ends_on' => [$required, 'date_format:Y-m-d'],
        ]);

        $errors = [];
        $details = [];

        if (array_key_exists('code', $data)) {
            // Two years, the second right after the first.
            if (TermCalendar::normalizeYearCode($data['code']) !== $data['code']) {
                $errors['code'][] = 'format';
            } elseif (AcademicYear::query()->where('code', $data['code'])->when($year, fn ($q) => $q->where('id', '!=', $year->id))->exists()) {
                $errors['code'][] = 'taken';
            }
        }

        $startsOn = $data['starts_on'] ?? $year?->starts_on?->toDateString();
        $endsOn = $data['ends_on'] ?? $year?->ends_on?->toDateString();
        if ($startsOn !== null && $endsOn !== null) {
            if ($endsOn <= $startsOn) {
                $errors['ends_on'][] = 'end_before_start';
            } elseif (Carbon::parse($startsOn)->diffInDays(Carbon::parse($endsOn)) > self::MAX_DAYS) {
                $errors['ends_on'][] = 'too_long';
            } else {
                // A day belongs to one year.
                $overlap = AcademicYear::query()
                    ->when($year, fn ($q) => $q->where('id', '!=', $year->id))
                    ->whereDate('starts_on', '<=', $endsOn)
                    ->whereDate('ends_on', '>=', $startsOn)
                    ->orderBy('starts_on')
                    ->first();
                if ($overlap) {
                    $errors['starts_on'][] = 'overlaps';
                    $details['overlaps'] = $overlap->code;
                }

                // Its semesters stay inside it.
                if ($year !== null) {
                    $outside = Semester::query()
                        ->where('academic_year_id', $year->id)
                        ->where(fn ($q) => $q->whereDate('start_date', '<', $startsOn)->orWhereDate('end_date', '>', $endsOn))
                        ->orderBy('start_date')
                        ->pluck('code')
                        ->all();
                    if ($outside !== []) {
                        $errors['starts_on'][] = 'semesters_outside';
                        $details['semesters_outside'] = $outside;
                    }
                }
            }
        }

        if ($errors !== []) {
            if ($details === []) {
                throw ValidationException::withMessages($errors);
            }
            throw BusinessRuleException::of('GEN_VALIDATION_FAILED', 422, details: $details, errors: $errors);
        }

        return $data;
    }

    /** @return array<string, mixed> */
}
