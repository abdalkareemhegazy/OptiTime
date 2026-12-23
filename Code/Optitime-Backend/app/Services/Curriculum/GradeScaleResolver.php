<?php

namespace App\Services\Curriculum;

use App\Models\GradingScaleItem;
use App\Models\GradingScheme;
use App\Models\Program;
use App\Models\Student;
use Illuminate\Support\Collection;

/**
 * Which letter a mark earns, and under which scheme (plan: `GradeScaleResolver`).
 *
 * A student's marks follow their programme's scheme, or the default when the
 * programme names none. Schemes are read once per resolver, so a mark sheet
 * of a hundred students costs one query per scheme it meets.
 */
final class GradeScaleResolver
{
    /** The special codes a total comes to in a pass/fail subject, never given by hand. */
    public const FROM_MARKS = ['P', 'NP'];

    /** @var array<string, GradingScheme|null> scheme id ('' for the default) → scheme */
    private array $schemes = [];

    /** @var array<string, string|null> programme id → its scheme's id */
    private array $programs = [];

    public function forStudent(?Student $student): ?GradingScheme
    {
        return $this->forProgram($student?->program_id ? (string) $student->program_id : null);
    }

    /** A programme's scheme, or the default when it names none (or there is no programme). */
    public function forProgram(?string $programId): ?GradingScheme
    {
        $programId = (string) ($programId ?? '');
        if ($programId !== '' && ! array_key_exists($programId, $this->programs)) {
            $this->programs[$programId] = Program::query()->whereKey($programId)->value('grading_scheme_id');
        }

        return $this->scheme($programId !== '' ? $this->programs[$programId] : null);
    }

    /**
     * Whether a grade passes on a scheme: its letter's own say (P and EX pass,
     * W and NP do not), else the total against the pass mark.
     */
    public function passes(?GradingScheme $scheme, ?string $letter, float $total): bool
    {
        $letter = strtoupper(trim((string) $letter));
        $item = $letter !== '' ? $scheme?->items->first(fn (GradingScaleItem $i) => $i->letter === $letter) : null;
        if ($item !== null) {
            return (bool) $item->is_passing;
        }

        return $total >= (float) ($scheme?->pass_mark ?? 60);
    }

    /** A scheme by id, or the default for none (or one that no longer exists). */
    public function scheme(?string $id): ?GradingScheme
    {
        $key = (string) ($id ?? '');
        if (! array_key_exists($key, $this->schemes)) {
            $scheme = $id ? GradingScheme::query()->with('items')->find($id) : null;
            $this->schemes[$key] = $scheme ?? GradingScheme::query()->with('items')->where('is_default', true)->first();
        }

        return $this->schemes[$key];
    }

    /** The letter a total out of 100 earns under a scheme; null when no letter covers it. */
    public function itemFor(?GradingScheme $scheme, float $total): ?GradingScaleItem
    {
        if (! $scheme) {
            return null;
        }
        $mark = round(max(0.0, min(100.0, $total)), 2);

        return $scheme->items
            ->filter(fn (GradingScaleItem $item) => ! $item->is_special && $item->min_mark !== null)
            ->sortByDesc('min_mark')
            ->first(fn (GradingScaleItem $item) => $mark >= $item->min_mark);
    }

    /**
     * The codes the exams office may give a student instead of a mark: the
     * scheme's special codes, but P and NP, which are what a pass/fail
     * subject's total comes to, not a decision.
     *
     * @return Collection<int, GradingScaleItem>
     */
    public function codes(?GradingScheme $scheme): Collection
    {
        return ($scheme?->items ?? collect())
            ->filter(fn (GradingScaleItem $item) => $item->is_special && ! in_array($item->letter, self::FROM_MARKS, true))
            ->sortBy('sort')
            ->values();
    }

    /** The letter, "F" when there is no scheme at all (one not migrated yet). */
    public function letterFor(?GradingScheme $scheme, float $total): string
    {
        return $this->itemFor($scheme, $total)?->letter ?? 'F';
    }

    /**
     * A scheme's graded letters as a mark sheet's preview needs them, and the
     * codes that may be given instead of a mark, with what each means.
     *
     * @return array{id: string, pass_mark: float, letters: list<array{letter: string, min: float, passing: bool}>, codes: list<array<string, mixed>>}
     */
    public static function compact(GradingScheme $scheme): array
    {
        return [
            'id' => (string) $scheme->id,
            'pass_mark' => (float) $scheme->pass_mark,
            'codes' => (new self)->codes($scheme)
                ->map(fn (GradingScaleItem $item) => [
                    'letter' => $item->letter,
                    'name_ar' => $item->description_ar,
                    'name_en' => $item->description_en,
                    'passing' => (bool) $item->is_passing,
                    'in_gpa' => (bool) $item->counts_in_gpa,
                    'earned' => (bool) $item->counts_as_earned,
                ])
                ->values()
                ->all(),
            'letters' => $scheme->items
                ->filter(fn (GradingScaleItem $item) => ! $item->is_special && $item->min_mark !== null)
                ->sortByDesc('min_mark')
                ->map(fn (GradingScaleItem $item) => [
                    'letter' => $item->letter,
                    'min' => (float) $item->min_mark,
                    'passing' => (bool) $item->is_passing,
                ])
                ->values()
                ->all(),
        ];
    }
}
