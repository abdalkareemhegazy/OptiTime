<?php

namespace App\Http\Controllers\Api\Calendar;

use App\Enums\SemesterStatus;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Semester;
use App\Models\SemesterWindow;
use App\Services\AuditLogger;
use App\Services\Calendar\WindowService;
use App\Support\Calendar\WindowKind;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A semester's time windows (API reference §6: `/semesters/{id}/windows`,
 * `/windows/{id}`).
 *
 * Windows of one kind in one semester do not overlap, so "is it open now" has
 * one answer. They may lie outside the term itself — registration, say, runs
 * in the weeks before it starts. A closed semester's windows are not changed,
 * as nothing else about it is.
 */
class SemesterWindowController extends Controller
{
    /** A window longer than a year is a typing slip. */
    private const MAX_DAYS = 366;

    public function __construct(private readonly WindowService $windows) {}

    /** The semester's windows, and where each kind of work stands now. */
    public function index(string $semesterId): JsonResponse
    {
        $semester = Semester::query()->findOrFail($semesterId);
        $rows = SemesterWindow::query()->where('semester_id', $semester->id)->orderBy('starts_at')->get();

        return response()->json([
            'semester_id' => $semester->id,
            'windows' => $rows->map(fn (SemesterWindow $w) => $w->present())->values()->all(),
            'states' => $this->windows->states($semester),
        ]);
    }

    public function store(Request $request, string $semesterId): JsonResponse
    {
        $semester = Semester::query()->findOrFail($semesterId);
        $this->assertEditable($semester);
        $data = $this->validated($request, $semester, null);

        $window = SemesterWindow::query()->create($data + ['semester_id' => $semester->id]);
        AuditLogger::log($request->user(), 'semester_windows.create', SemesterWindow::class, $window->id, [
            'code' => $semester->code,
            'type' => $window->type,
            'starts_at' => $window->starts_at->toIso8601String(),
            'ends_at' => $window->ends_at->toIso8601String(),
        ], $request);

        return response()->json($window->present(), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $window = SemesterWindow::query()->with('semester')->findOrFail($id);
        $this->assertEditable($window->semester);
        $data = $this->validated($request, $window->semester, $window);

        $before = [];
        foreach (array_keys($data) as $field) {
            $value = $window->getAttribute($field);
            $before[$field] = $value instanceof \DateTimeInterface ? CarbonImmutable::parse($value)->toIso8601String() : $value;
        }
        $window->fill($data);
        // Moved to open again later: the people concerned are told again.
        if ($window->isDirty('starts_at')) {
            $window->opened_notified_at = null;
        }
        if ($window->isDirty('ends_at')) {
            $window->closing_notified_at = null;
        }
        $window->save();

        $after = [];
        foreach (array_keys($data) as $field) {
            $value = $window->getAttribute($field);
            $after[$field] = $value instanceof \DateTimeInterface ? CarbonImmutable::parse($value)->toIso8601String() : $value;
        }
        $changed = array_keys(array_filter($after, fn ($value, $field) => ($before[$field] ?? null) != $value, ARRAY_FILTER_USE_BOTH));
        AuditLogger::record(
            action: 'semester_windows.update',
            user: $request->user(),
            entity: SemesterWindow::class,
            entityId: $window->id,
            payload: ['code' => $window->semester->code, 'type' => $window->type, 'fields' => $changed],
            request: $request,
            before: array_intersect_key($before, array_flip($changed)),
            after: array_intersect_key($after, array_flip($changed)),
        );

        return response()->json($window->present());
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $window = SemesterWindow::query()->with('semester')->findOrFail($id);
        $this->assertEditable($window->semester);
        $window->delete();

        AuditLogger::log($request->user(), 'semester_windows.delete', SemesterWindow::class, $id, [
            'code' => $window->semester->code,
            'type' => $window->type,
        ], $request);

        return response()->json(['deleted' => true]);
    }

    /**
     * Where every kind of work stands now — open or not, and when the next
     * window opens — for anyone signed in: a teacher sees when availability
     * opens, the exams office when mark entry closes. With `?semester_id=`,
     * for that semester; otherwise across the semesters not yet closed.
     */
    public function current(Request $request): JsonResponse
    {
        $request->validate(['semester_id' => ['nullable', 'uuid']]);
        $semester = $request->filled('semester_id')
            ? Semester::query()->findOrFail($request->input('semester_id'))
            : null;

        return response()->json([
            'semester' => $semester?->summary(),
            'states' => $this->windows->states($semester),
        ]);
    }

    private function assertEditable(Semester $semester): void
    {
        if ($semester->statusEnum() === SemesterStatus::Closed) {
            throw BusinessRuleException::of('CAL_SEMESTER_CLOSED', 409, details: ['code' => $semester->code]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, Semester $semester, ?SemesterWindow $window): array
    {
        $required = $window === null ? 'required' : 'sometimes';
        if ($request->has('notes')) {
            $notes = trim((string) $request->input('notes'));
            $request->merge(['notes' => $notes === '' ? null : $notes]);
        }

        // A retired kind is offered for no new window; the ones it has keep it.
        $offered = WindowKind::ordered()->where('is_active', true)->pluck('code')->push($window?->type)->filter()->values()->all();
        $data = $request->validate([
            'type' => [$required, 'string', Rule::in($offered)],
            'starts_at' => [$required, 'date'],
            'ends_at' => [$required, 'date'],
            'is_active' => ['sometimes', 'boolean'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        foreach (['starts_at', 'ends_at'] as $field) {
            if (array_key_exists($field, $data)) {
                // Stored in UTC whatever offset the screen sent.
                $data[$field] = CarbonImmutable::parse($data[$field])->utc();
            }
        }

        $type = $data['type'] ?? $window?->type;
        $start = $data['starts_at'] ?? ($window ? CarbonImmutable::parse($window->starts_at) : null);
        $end = $data['ends_at'] ?? ($window ? CarbonImmutable::parse($window->ends_at) : null);

        $errors = [];
        if ($start && $end) {
            if ($end->lessThanOrEqualTo($start)) {
                $errors['ends_at'][] = 'end_before_start';
            } elseif ($start->diffInDays($end) > self::MAX_DAYS) {
                $errors['ends_at'][] = 'too_long';
            } else {
                // One answer to "is it open now": no two windows of a kind at once.
                $overlap = SemesterWindow::query()
                    ->where('semester_id', $semester->id)
                    ->where('type', $type)
                    ->when($window, fn ($q) => $q->where('id', '!=', $window->id))
                    ->where('starts_at', '<', $end)
                    ->where('ends_at', '>', $start)
                    ->first();
                if ($overlap) {
                    $errors['starts_at'][] = 'overlaps';
                }
            }
        }

        if ($errors !== []) {
            if (isset($overlap) && $overlap) {
                throw BusinessRuleException::of('GEN_VALIDATION_FAILED', 422, details: [
                    'overlaps' => $overlap->present(),
                ], errors: $errors);
            }
            throw ValidationException::withMessages($errors);
        }

        return $data;
    }
}
