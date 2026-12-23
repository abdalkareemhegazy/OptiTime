<?php

namespace App\Http\Controllers\Api\Calendar;

use App\Enums\SemesterStatus;
use App\Enums\WindowType;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\RegistrationPriorityGroup;
use App\Models\Semester;
use App\Models\SemesterWindow;
use App\Models\Student;
use App\Services\AuditLogger;
use App\Services\Calendar\RegistrationPriority;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The order students register in (API reference §6:
 * `/semesters/{id}/priority-groups`).
 *
 * A term's groups are saved as one ordered list, since each is read in the
 * light of the ones before it: a student belongs to the first group they fit.
 * Every group opens inside one of the term's registration windows, and no
 * group opens before the one ahead of it. `preview` counts the students a
 * list would place without saving it, for the screen to show as it is edited;
 * `mine` tells a student when their own turn comes.
 */
class PriorityGroupController extends Controller
{
    public function __construct(private readonly RegistrationPriority $priority) {}

    public function index(string $id): JsonResponse
    {
        $semester = Semester::query()->findOrFail($id);

        return response()->json($this->payload($semester, $this->stored($semester)));
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $semester = Semester::query()->findOrFail($id);
        if ($semester->statusEnum() === SemesterStatus::Closed) {
            throw BusinessRuleException::of('CAL_SEMESTER_CLOSED', 409, details: ['code' => $semester->code]);
        }

        $groups = $this->validated($request);
        $this->assertFitsWindows($semester, $groups);
        $before = $this->forTrail($this->stored($semester));

        DB::transaction(function () use ($semester, $groups) {
            $stored = RegistrationPriorityGroup::query()->where('semester_id', $semester->id)->get()->keyBy('id');
            $keep = [];
            foreach ($groups as $i => $group) {
                $model = ($group['id'] ?? null) ? $stored->get($group['id']) : null;
                $model ??= new RegistrationPriorityGroup(['semester_id' => $semester->id]);
                $moved = ! $model->exists || ! $model->opens_at?->equalTo($group['opens_at']);
                $model->fill([
                    'priority' => $i + 1,
                    'name_ar' => $group['name_ar'],
                    'name_en' => $group['name_en'],
                    'criteria' => $group['criteria'],
                    'opens_at' => $group['opens_at'],
                ]);
                // A group whose moment moved is told again when it comes.
                if ($moved) {
                    $model->announced_at = null;
                }
                $model->save();
                $keep[] = $model->id;
            }
            RegistrationPriorityGroup::query()->where('semester_id', $semester->id)->whereNotIn('id', $keep)->delete();
        });

        $after = $this->stored($semester);
        AuditLogger::record(
            action: 'priority_groups.update',
            user: $request->user(),
            entity: Semester::class,
            entityId: $semester->id,
            payload: [
                'code' => $semester->code,
                'name_ar' => $semester->name_ar,
                'name_en' => $semester->name_en,
                'groups' => count($after),
            ],
            request: $request,
            before: ['groups' => $before],
            after: ['groups' => $this->forTrail($after)],
        );

        return response()->json($this->payload($semester, $after));
    }

    /** What a list of groups would do, without saving it. */
    public function preview(Request $request, string $id): JsonResponse
    {
        $semester = Semester::query()->findOrFail($id);
        $groups = $this->validated($request);

        return response()->json($this->payload($semester, array_map(fn (array $group, int $i) => [
            'id' => $group['id'] ?? null,
            'priority' => $i + 1,
            'name_ar' => $group['name_ar'],
            'name_en' => $group['name_en'],
            'criteria' => (object) $group['criteria'],
            'opens_at' => $group['opens_at']->toIso8601String(),
        ], $groups, array_keys($groups))));
    }

    /**
     * When the signed-in student may register: in the term whose registration
     * is open or coming next, their group and its moment.
     */
    public function mine(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! Student::query()->whereKey($user->id)->exists()) {
            return response()->json(['registration' => null]);
        }

        $window = SemesterWindow::query()
            ->with('semester')
            ->where('type', WindowType::Registration->value)
            ->where('is_active', true)
            ->where('ends_at', '>', now())
            ->whereHas('semester', fn ($q) => $q->where('status', '!=', SemesterStatus::Closed->value))
            ->orderBy('starts_at')
            ->first();
        if (! $window) {
            return response()->json(['registration' => null]);
        }

        $turn = $this->priority->turnOf((string) $user->id, $window->semester, $window);
        $opensAt = $turn['opens_at'] ?? $window->starts_at;
        // The window their moment falls in closes their turn.
        $closing = $this->priority->windows($window->semester)
            ->first(fn (SemesterWindow $w) => $w->starts_at <= $opensAt && $opensAt < $w->ends_at) ?? $window;
        $now = now();

        return response()->json(['registration' => [
            'semester' => [
                'id' => $window->semester->id,
                'code' => $window->semester->code,
                'name_ar' => $window->semester->name_ar,
                'name_en' => $window->semester->name_en,
            ],
            'staggered' => $turn['staggered'],
            'group' => $turn['group'] ? [
                'name_ar' => $turn['group']->name_ar,
                'name_en' => $turn['group']->name_en,
                'priority' => $turn['group']->priority,
            ] : null,
            'opens_at' => $opensAt->toIso8601String(),
            'closes_at' => $closing->ends_at->toIso8601String(),
            'state' => $now < $opensAt ? 'upcoming' : ($now < $closing->ends_at ? 'open' : 'closed'),
        ]]);
    }

    /** @return list<array<string, mixed>> */
    private function stored(Semester $semester): array
    {
        return RegistrationPriorityGroup::query()
            ->where('semester_id', $semester->id)
            ->orderBy('priority')
            ->get()
            ->map(fn (RegistrationPriorityGroup $g) => $g->present())
            ->all();
    }

    /**
     * The list, each group with the students it takes, and what the screen
     * needs to build one: the registration windows and how the students spread
     * over the years.
     *
     * @param  list<array<string, mixed>>  $groups
     * @return array<string, mixed>
     */
    private function payload(Semester $semester, array $groups): array
    {
        $tally = $this->priority->tally(array_map(fn (array $g) => (array) $g['criteria'], $groups));
        $now = now();

        return [
            'semester' => [
                'id' => $semester->id,
                'code' => $semester->code,
                'name_ar' => $semester->name_ar,
                'name_en' => $semester->name_en,
                'status' => $semester->status,
            ],
            'windows' => $this->priority->windows($semester)->map(fn (SemesterWindow $w) => $w->present($now))->values()->all(),
            'groups' => array_map(fn (array $g, int $i) => $g + ['students_count' => $tally['counts'][$i]], $groups, array_keys($groups)),
            'eligible_count' => $tally['eligible'],
            'unmatched_count' => $tally['unmatched'],
            'graduating_count' => $tally['graduating'],
            'levels' => array_map(fn (int $level, int $count) => ['level' => $level, 'count' => $count], array_keys($tally['levels']), array_values($tally['levels'])),
            'max_level' => $tally['max_level'],
            'default_remaining_hours' => RegistrationPriority::DEFAULT_REMAINING_HOURS,
        ];
    }

    /**
     * @return list<array{id: string|null, name_ar: string, name_en: string, criteria: array<string, mixed>, opens_at: CarbonImmutable}>
     */
    private function validated(Request $request): array
    {
        if (is_array($request->input('groups'))) {
            $request->merge(['groups' => array_map(function ($group) {
                if (is_array($group)) {
                    foreach (['name_ar', 'name_en'] as $field) {
                        if (array_key_exists($field, $group)) {
                            $group[$field] = trim((string) $group[$field]);
                        }
                    }
                }

                return $group;
            }, $request->input('groups'))]);
        }

        $data = $request->validate([
            'groups' => ['present', 'array', 'max:'.RegistrationPriority::MAX_GROUPS],
            'groups.*' => ['array'],
            'groups.*.id' => ['sometimes', 'nullable', 'uuid'],
            'groups.*.name_ar' => ['required', 'string', 'max:100'],
            'groups.*.name_en' => ['required', 'string', 'max:100'],
            'groups.*.criteria' => ['present', 'array'],
            'groups.*.criteria.expected_graduation' => ['sometimes', 'boolean'],
            'groups.*.criteria.max_remaining_hours' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:60'],
            'groups.*.criteria.levels' => ['sometimes', 'array', 'max:12'],
            'groups.*.criteria.levels.*' => ['integer', 'min:1', 'max:12'],
            'groups.*.criteria.min_completed_hours' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:400'],
            'groups.*.opens_at' => ['required', 'date'],
        ]);

        return array_map(fn (array $group) => [
            'id' => $group['id'] ?? null,
            'name_ar' => $group['name_ar'],
            'name_en' => $group['name_en'],
            'criteria' => RegistrationPriority::normalize($group['criteria'] ?? []),
            // Kept in UTC whatever offset the screen sent, as the windows are.
            'opens_at' => CarbonImmutable::parse($group['opens_at'])->utc(),
        ], array_values($data['groups']));
    }

    /**
     * Every group opens inside one of the term's registration windows, and
     * none before the group ahead of it.
     *
     * @param  list<array{opens_at: CarbonImmutable}>  $groups
     */
    private function assertFitsWindows(Semester $semester, array $groups): void
    {
        if ($groups === []) {
            return;
        }
        $windows = $this->priority->windows($semester);
        if ($windows->isEmpty()) {
            throw BusinessRuleException::of('CAL_NO_REGISTRATION_WINDOW', 409, details: ['code' => $semester->code]);
        }

        $errors = [];
        foreach ($groups as $i => $group) {
            $at = $group['opens_at'];
            if (! $windows->contains(fn (SemesterWindow $w) => $w->starts_at <= $at && $at < $w->ends_at)) {
                $errors["groups.$i.opens_at"][] = 'outside_window';
            } elseif ($i > 0 && $at < $groups[$i - 1]['opens_at']) {
                $errors["groups.$i.opens_at"][] = 'before_previous';
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $groups
     * @return list<array<string, mixed>>
     */
    private function forTrail(array $groups): array
    {
        return array_map(fn (array $g) => [
            'name_en' => $g['name_en'],
            'criteria' => (array) $g['criteria'],
            'opens_at' => $g['opens_at'],
        ], $groups);
    }
}
