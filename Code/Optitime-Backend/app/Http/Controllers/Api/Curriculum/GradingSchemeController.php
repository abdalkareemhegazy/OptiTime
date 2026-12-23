<?php

namespace App\Http\Controllers\Api\Curriculum;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\GradingScaleItem;
use App\Models\GradingScheme;
use App\Models\Program;
use App\Services\AuditLogger;
use App\Support\Access\Reach;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Grading schemes (API reference §6: `/grading-schemes`, `PUT
 * /grading-schemes/{id}/items`).
 *
 * A scheme is saved whole — its names, maximum points, pass mark and every
 * letter — because its letters only make sense together. The graded letters
 * are given by where each starts ("B from 80"); where each ends follows from
 * the next one up, so the marks from 0 to 100 are covered with no gap and no
 * overlap. Whether a letter passes follows from the pass mark, which has to
 * fall where one letter ends and the next begins. The special codes (W, I,
 * P, NP, FA, EX) are given their meaning directly.
 *
 * Any programme may follow any scheme, so making, changing and deleting one
 * takes its permission over the whole university.
 */
class GradingSchemeController extends Controller
{
    private const MAX_GRADED = 20;

    private const MAX_SPECIAL = 12;

    private const LETTER = '/^[A-Z][A-Z+\-]{0,2}$/';

    public function index(): JsonResponse
    {
        return response()->json($this->rows(GradingScheme::query()->with('items')->orderByDesc('is_default')->orderBy('name_en')->get()));
    }

    public function show(string $id): JsonResponse
    {
        return response()->json($this->one($id));
    }

    public function store(Request $request): JsonResponse
    {
        Reach::assertGlobal($request->user(), 'grading_schemes.create');
        $data = $this->validatedFields($request, null);
        // A new scheme starts from the default's letters unless it brings its own.
        $items = $request->has('items')
            ? $this->validatedItems($request, (float) $data['pass_mark'], (float) $data['max_points'])
            : $this->itemsOf(GradingScheme::default());

        $scheme = DB::transaction(function () use ($data, $items) {
            $scheme = GradingScheme::query()->create($data);
            $this->writeItems($scheme, $items);

            return $scheme;
        });

        AuditLogger::log($request->user(), 'grading_schemes.create', GradingScheme::class, $scheme->id, $this->auditState($scheme->fresh('items')), $request);

        return response()->json($this->one($scheme->id), 201);
    }

    /** The names, pass mark and letters, any of them, in one save. */
    public function update(Request $request, string $id): JsonResponse
    {
        Reach::assertGlobal($request->user(), 'grading_schemes.update');
        $scheme = GradingScheme::query()->with('items')->findOrFail($id);
        $data = $this->validatedFields($request, $scheme);
        $passMark = (float) ($data['pass_mark'] ?? $scheme->pass_mark);
        $maxPoints = (float) ($data['max_points'] ?? $scheme->max_points);
        $items = $request->has('items')
            ? $this->validatedItems($request, $passMark, $maxPoints)
            : null;
        // A new pass mark has to sit on a boundary of the letters that stay.
        if ($items === null && array_key_exists('pass_mark', $data)) {
            $this->assertPassMarkFits($passMark, $this->itemsOf($scheme));
            $items = $this->rederive($this->itemsOf($scheme), $passMark);
        }

        $before = $this->auditState($scheme);
        DB::transaction(function () use ($scheme, $data, $items) {
            $scheme->fill($data)->save();
            if ($items !== null) {
                $this->writeItems($scheme, $items);
            }
        });
        $after = $this->auditState($scheme->fresh('items'));

        $changed = array_keys(array_filter($after, fn ($value, $key) => ($before[$key] ?? null) !== $value, ARRAY_FILTER_USE_BOTH));
        AuditLogger::record(
            action: 'grading_schemes.update',
            user: $request->user(),
            entity: GradingScheme::class,
            entityId: $scheme->id,
            payload: ['name_ar' => $scheme->name_ar, 'name_en' => $scheme->name_en, 'fields' => $changed],
            request: $request,
            before: array_intersect_key($before, array_flip($changed)),
            after: array_intersect_key($after, array_flip($changed)),
        );

        return response()->json($this->one($scheme->id));
    }

    /** The plan's form: the letters alone. */
    public function updateItems(Request $request, string $id): JsonResponse
    {
        $request->validate(['items' => ['required', 'array']]);

        return $this->update($request, $id);
    }

    /** Programmes that name no scheme follow the default, so this moves them too. */
    public function makeDefault(Request $request, string $id): JsonResponse
    {
        Reach::assertGlobal($request->user(), 'grading_schemes.update');
        $scheme = GradingScheme::query()->findOrFail($id);
        $previous = GradingScheme::default();
        DB::transaction(function () use ($scheme) {
            GradingScheme::query()->where('is_default', true)->where('id', '!=', $scheme->id)->update(['is_default' => false]);
            $scheme->forceFill(['is_default' => true])->save();
        });

        AuditLogger::log($request->user(), 'grading_schemes.make_default', GradingScheme::class, $scheme->id, [
            'name_ar' => $scheme->name_ar,
            'name_en' => $scheme->name_en,
            'previous' => $previous?->name_en,
            'programs_following' => Program::query()->whereNull('grading_scheme_id')->count(),
        ], $request);

        return response()->json($this->one($scheme->id));
    }

    /** Neither the default nor a scheme a programme uses is deleted. */
    public function destroy(Request $request, string $id): JsonResponse
    {
        Reach::assertGlobal($request->user(), 'grading_schemes.delete');
        $scheme = GradingScheme::query()->findOrFail($id);
        if ($scheme->is_default) {
            throw BusinessRuleException::of('CUR_SCHEME_IS_DEFAULT', 409);
        }
        $programs = $scheme->programs()->orderBy('code')->pluck('code')->all();
        if ($programs !== []) {
            throw BusinessRuleException::of('CUR_SCHEME_IN_USE', 409, details: ['programs' => $programs]);
        }
        $scheme->delete();

        AuditLogger::log($request->user(), 'grading_schemes.delete', GradingScheme::class, $id, [
            'name_ar' => $scheme->name_ar,
            'name_en' => $scheme->name_en,
        ], $request);

        return response()->json(['deleted' => true]);
    }

    /* ---- Checks -------------------------------------------------------------------- */

    /** @return array<string, mixed> */
    private function validatedFields(Request $request, ?GradingScheme $scheme): array
    {
        foreach (['name_ar', 'name_en'] as $field) {
            if ($request->has($field)) {
                $request->merge([$field => trim((string) $request->input($field))]);
            }
        }
        // A name is one scheme's, since a programme chooses by it.
        $name = fn (string $field) => [
            ...($scheme ? ['sometimes', 'required'] : ['required']), 'string', 'max:100',
            Rule::unique('grading_schemes', $field)->ignore($scheme?->id),
        ];

        $data = $request->validate([
            'name_ar' => $name('name_ar'),
            'name_en' => $name('name_en'),
            'max_points' => ['sometimes', 'numeric', 'min:1', 'max:9.99'],
            'pass_mark' => ['sometimes', 'numeric', 'min:1', 'max:100'],
        ], ['name_ar.unique' => 'name_taken', 'name_en.unique' => 'name_taken']);
        if (! $scheme) {
            $default = GradingScheme::default();
            $data['max_points'] ??= $default?->max_points ?? 4.0;
            $data['pass_mark'] ??= $default?->pass_mark ?? 50;
        }

        return $data;
    }

    /**
     * The letters as sent, checked together, with where each ends and whether
     * it passes worked out.
     *
     * @return list<array<string, mixed>>
     */
    private function validatedItems(Request $request, float $passMark, float $maxPoints): array
    {
        if (is_array($request->input('items'))) {
            $request->merge(['items' => array_map(function ($item) {
                if (is_array($item) && isset($item['letter'])) {
                    $item['letter'] = strtoupper(trim((string) $item['letter']));
                }

                return $item;
            }, $request->input('items'))]);
        }

        $request->validate([
            'items' => ['required', 'array', 'max:'.(self::MAX_GRADED + self::MAX_SPECIAL)],
            'items.*' => ['array'],
            'items.*.letter' => ['required', 'string', 'regex:'.self::LETTER],
            'items.*.is_special' => ['sometimes', 'boolean'],
            'items.*.min_mark' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.grade_points' => ['nullable', 'numeric', 'min:0', 'max:'.$maxPoints],
            'items.*.description_ar' => ['nullable', 'string', 'max:50'],
            'items.*.description_en' => ['nullable', 'string', 'max:50'],
            'items.*.is_passing' => ['sometimes', 'boolean'],
            'items.*.counts_in_gpa' => ['sometimes', 'boolean'],
            'items.*.counts_as_earned' => ['sometimes', 'boolean'],
        ]);

        $errors = [];
        $graded = [];
        $special = [];
        $letters = [];
        foreach (array_values($request->input('items')) as $i => $item) {
            $letter = (string) $item['letter'];
            if (isset($letters[$letter])) {
                $errors["items.$i.letter"][] = 'duplicate';
            }
            $letters[$letter] = true;
            $row = [
                'index' => $i,
                'letter' => $letter,
                'description_ar' => $this->text($item['description_ar'] ?? null),
                'description_en' => $this->text($item['description_en'] ?? null),
                'grade_points' => isset($item['grade_points']) && $item['grade_points'] !== '' ? round((float) $item['grade_points'], 2) : null,
            ];
            if (! empty($item['is_special'])) {
                $row += [
                    'is_special' => true,
                    'min_mark' => null,
                    'max_mark' => null,
                    'is_passing' => (bool) ($item['is_passing'] ?? false),
                    'counts_in_gpa' => (bool) ($item['counts_in_gpa'] ?? false),
                    'counts_as_earned' => (bool) ($item['counts_as_earned'] ?? false),
                ];
                if ($row['counts_in_gpa'] && $row['grade_points'] === null) {
                    $errors["items.$i.grade_points"][] = 'required_in_gpa';
                }
                $special[] = $row;
            } else {
                if (! isset($item['min_mark']) || $item['min_mark'] === '') {
                    $errors["items.$i.min_mark"][] = 'required';
                }
                if ($row['grade_points'] === null) {
                    $errors["items.$i.grade_points"][] = 'required';
                }
                $row += ['is_special' => false, 'min_mark' => round((float) ($item['min_mark'] ?? 0), 2)];
                $graded[] = $row;
            }
        }

        if (count($graded) < 2) {
            $errors['items'][] = 'too_few_letters';
        }
        if (count($graded) > self::MAX_GRADED || count($special) > self::MAX_SPECIAL) {
            $errors['items'][] = 'too_many';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        // Highest first: each starts somewhere of its own, the lowest at 0,
        // and fewer marks never earn more points.
        usort($graded, fn (array $a, array $b) => $b['min_mark'] <=> $a['min_mark']);
        foreach ($graded as $k => $row) {
            if ($k > 0 && $row['min_mark'] === $graded[$k - 1]['min_mark']) {
                $errors["items.{$row['index']}.min_mark"][] = 'duplicate_start';
            } elseif ($k > 0 && $row['grade_points'] > $graded[$k - 1]['grade_points']) {
                $errors["items.{$row['index']}.grade_points"][] = 'points_order';
            }
        }
        $lowest = end($graded);
        if ($lowest && $lowest['min_mark'] != 0) {
            $errors["items.{$lowest['index']}.min_mark"][] = 'lowest_not_zero';
        }
        if ($errors === []) {
            $this->assertPassMarkFits($passMark, $graded);
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $this->rederive([...$graded, ...$special], $passMark);
    }

    /**
     * The pass mark falls where one letter begins, so no letter both passes
     * and fails.
     *
     * @param  list<array<string, mixed>>  $items
     */
    private function assertPassMarkFits(float $passMark, array $items): void
    {
        $starts = array_map(fn (array $row) => (float) $row['min_mark'], array_filter($items, fn (array $row) => ! $row['is_special']));
        if (! in_array(round($passMark, 2), array_map(fn ($v) => round($v, 2), $starts), true)) {
            throw ValidationException::withMessages(['pass_mark' => ['inside_letter']]);
        }
    }

    /**
     * Where each graded letter ends (just below the next one up), whether it
     * passes, and the order the letters are shown in.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function rederive(array $items, float $passMark): array
    {
        $graded = array_values(array_filter($items, fn (array $row) => ! $row['is_special']));
        $special = array_values(array_filter($items, fn (array $row) => $row['is_special']));
        usort($graded, fn (array $a, array $b) => $b['min_mark'] <=> $a['min_mark']);

        $out = [];
        $ceiling = 100.0;
        foreach ($graded as $row) {
            $passing = $row['min_mark'] >= $passMark;
            $out[] = [
                ...$row,
                'max_mark' => round($ceiling, 2),
                'is_passing' => $passing,
                'counts_in_gpa' => true,
                'counts_as_earned' => $passing,
            ];
            $ceiling = $row['min_mark'] - 0.01;
        }

        return [...$out, ...$special];
    }

    /** @return list<array<string, mixed>> */
    private function itemsOf(?GradingScheme $scheme): array
    {
        if (! $scheme) {
            return [];
        }

        return $scheme->items->map(fn (GradingScaleItem $item) => [
            'letter' => $item->letter,
            'min_mark' => $item->min_mark,
            'max_mark' => $item->max_mark,
            'grade_points' => $item->grade_points,
            'description_ar' => $item->description_ar,
            'description_en' => $item->description_en,
            'is_passing' => $item->is_passing,
            'counts_in_gpa' => $item->counts_in_gpa,
            'counts_as_earned' => $item->counts_as_earned,
            'is_special' => $item->is_special,
        ])->values()->all();
    }

    /** @param  list<array<string, mixed>>  $items */
    private function writeItems(GradingScheme $scheme, array $items): void
    {
        $scheme->items()->delete();
        foreach (array_values($items) as $sort => $row) {
            GradingScaleItem::query()->create([
                'grading_scheme_id' => $scheme->id,
                'letter' => $row['letter'],
                'min_mark' => $row['min_mark'],
                'max_mark' => $row['max_mark'],
                'grade_points' => $row['grade_points'],
                'description_ar' => $row['description_ar'],
                'description_en' => $row['description_en'],
                'is_passing' => (bool) $row['is_passing'],
                'counts_in_gpa' => (bool) $row['counts_in_gpa'],
                'counts_as_earned' => (bool) $row['counts_as_earned'],
                'is_special' => (bool) $row['is_special'],
                'sort' => $sort + 1,
            ]);
        }
        $scheme->unsetRelation('items');
    }

    private function text(mixed $value): ?string
    {
        $text = trim((string) ($value ?? ''));

        return $text === '' ? null : $text;
    }

    /* ---- Answers ------------------------------------------------------------------- */

    /** @return array<string, mixed> */
    private function one(string $id): array
    {
        return $this->rows(GradingScheme::query()->with('items')->whereKey($id)->get())[0] ?? abort(404);
    }

    /**
     * Schemes with the programmes marked on each: the ones it was chosen for
     * (`own`) and, for the default, the ones none was chosen for.
     *
     * @param  Collection<int, GradingScheme>  $schemes
     * @return list<array<string, mixed>>
     */
    private function rows(Collection $schemes): array
    {
        $programs = Program::query()->orderBy('code')->get(['id', 'code', 'name_ar', 'name_en', 'grading_scheme_id'])
            ->groupBy(fn (Program $program) => $program->grading_scheme_id ?? '');

        return $schemes->map(function (GradingScheme $scheme) use ($programs) {
            $followers = collect($programs[$scheme->id] ?? [])->concat($scheme->is_default ? $programs[''] ?? [] : []);

            return $scheme->present() + [
                'programs' => $followers->sortBy('code')->map(fn (Program $program) => $program->only(['id', 'code', 'name_ar', 'name_en']) + [
                    'own' => $program->grading_scheme_id !== null,
                ])->values()->all(),
                'updated_at' => $scheme->updated_at?->toIso8601String(),
            ];
        })->all();
    }

    /**
     * A scheme as the trail keeps it, a line for each thing that may change:
     * the letters ("A+ 95 4.00 · A 90 3.75"), what the codes mean ("W · P
     * pass, hours · FA GPA 0.00"), and what each of them is called.
     *
     * @return array<string, mixed>
     */
    private function auditState(GradingScheme $scheme): array
    {
        [$codes, $letters] = $scheme->items->partition(fn (GradingScaleItem $item) => $item->is_special);

        return [
            'name_ar' => $scheme->name_ar,
            'name_en' => $scheme->name_en,
            'max_points' => (float) $scheme->max_points,
            'pass_mark' => (float) $scheme->pass_mark,
            'letters' => $letters
                ->map(fn (GradingScaleItem $item) => $item->letter.' '.(0 + (float) $item->min_mark).' '.number_format((float) $item->grade_points, 2))
                ->implode(' · '),
            'codes' => $codes
                ->map(fn (GradingScaleItem $item) => trim($item->letter.' '.implode(', ', array_filter([
                    $item->is_passing ? 'pass' : null,
                    $item->counts_in_gpa ? 'GPA '.number_format((float) $item->grade_points, 2) : null,
                    $item->counts_as_earned ? 'hours' : null,
                ]))))
                ->implode(' · '),
            'words' => $scheme->items
                ->filter(fn (GradingScaleItem $item) => $item->description_ar || $item->description_en)
                ->map(fn (GradingScaleItem $item) => $item->letter.': '.implode(' / ', array_filter([$item->description_ar, $item->description_en])))
                ->implode(' · '),
        ];
    }
}
