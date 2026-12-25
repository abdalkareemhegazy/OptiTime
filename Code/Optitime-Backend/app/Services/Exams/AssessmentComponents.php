<?php

namespace App\Services\Exams;

use App\Models\AssessmentComponent;
use App\Models\CourseAssessmentComponent;
use App\Models\CourseOffering;
use App\Models\FinalGrade;
use App\Models\GradeMark;
use App\Models\GradeSheet;
use App\Models\Student;
use App\Services\Curriculum\GradeScaleResolver;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * What a subject's grade is made of, and what a student's marks come to.
 *
 * A subject's components in a term are made the first time they are needed —
 * its sheet opened, its components edited — from the course's usual ones, or
 * from the standard four when the course has none. Each component counts for
 * its weight out of 100 and is entered out of its own maximum, so a final
 * exam marked out of 100 can count for 40: the total is the sum of
 * mark ÷ maximum × weight.
 *
 * A student's grade is complete once every component has a mark. Only then
 * does it get a letter and the stamp every screen reads as "graded"; until
 * then its total is the running sum of what has been entered. A pass/fail
 * course gives P or NP instead of a letter, on the student's pass mark.
 */
final class AssessmentComponents
{
    public const TYPES = [
        'theory', 'oral', 'lab', 'attendance', 'participation', 'quiz',
        'assignment', 'project', 'presentation', 'midterm', 'final', 'other',
    ];

    public const MAX_COMPONENTS = 12;

    public const MAX_MARK = 1000;

    /** The four parts every mark used to be split into: [ar, en, type, weight, out of, final exam]. */
    public const STANDARD = [
        ['شفهي', 'Oral', 'oral', 25, 25, false],
        ['مخبري', 'Lab', 'lab', 25, 25, false],
        ['امتحان منتصف الفصل', 'Midterm exam', 'midterm', 25, 25, false],
        ['الامتحان النهائي', 'Final exam', 'final', 25, 25, true],
    ];

    /** @var array<string, string> course id → its grading mode */
    private array $courseModes = [];

    public function __construct(private readonly GradeScaleResolver $scales) {}

    /**
     * The subject's components this term, in order, made now if they were
     * never needed before.
     *
     * @return Collection<int, AssessmentComponent>
     */
    public function forOffering(string $offeringId): Collection
    {
        $existing = $this->stored($offeringId);
        if ($existing->isNotEmpty()) {
            return $existing;
        }

        return DB::transaction(function () use ($offeringId) {
            // Two officers opening the same subject at once make one set.
            $offering = CourseOffering::query()->whereKey($offeringId)->lockForUpdate()->firstOrFail();
            $again = $this->stored($offeringId);
            if ($again->isNotEmpty()) {
                return $again;
            }

            foreach ($this->startingSet((string) $offering->course_id) as $sort => $item) {
                AssessmentComponent::query()->create($item + [
                    'course_offering_id' => $offeringId,
                    'sort' => $sort,
                ]);
            }

            return $this->stored($offeringId);
        });
    }

    /**
     * What a new term of the course starts from: its usual components, or the
     * standard four.
     *
     * @return list<array{name_ar: string, name_en: string, type: string, weight: float, max_mark: float, is_final_exam: bool}>
     */
    public function startingSet(string $courseId): array
    {
        $template = CourseAssessmentComponent::query()
            ->where('course_id', $courseId)
            ->orderBy('sort')
            ->get();
        if ($template->isNotEmpty()) {
            return $template->map(fn (CourseAssessmentComponent $row) => [
                'name_ar' => (string) $row->name_ar,
                'name_en' => (string) $row->name_en,
                'type' => (string) $row->type,
                'weight' => (float) $row->weight,
                'max_mark' => (float) $row->max_mark,
                'is_final_exam' => (bool) $row->is_final_exam,
            ])->values()->all();
        }

        return self::standard();
    }

    /** @return list<array{name_ar: string, name_en: string, type: string, weight: float, max_mark: float, is_final_exam: bool}> */
    public static function standard(): array
    {
        return array_map(fn (array $row) => [
            'name_ar' => $row[0],
            'name_en' => $row[1],
            'type' => $row[2],
            'weight' => (float) $row[3],
            'max_mark' => (float) $row[4],
            'is_final_exam' => $row[5],
        ], self::STANDARD);
    }

    /**
     * The standard four as the first of the ready-made sets: always there,
     * never changed.
     *
     * @return array{id: string, name_ar: string, name_en: string, is_standard: bool, items: list<array<string, mixed>>}
     */
    public static function standardSet(): array
    {
        return [
            'id' => 'standard',
            'name_ar' => 'المعيارية: أربعة من 25',
            'name_en' => 'Standard: four of 25',
            'is_standard' => true,
            'items' => self::standard(),
        ];
    }

    /**
     * Checks a whole set as the editor sends it, and returns it cleaned.
     *
     * Every problem is answered with a reason the screen translates, on the
     * row and field it belongs to:
     * - `too_few`, `too_many`, `weights_total`, `final_twice` on `items`;
     * - `required`, `duplicate`, `type`, `weight`, `max_mark`, `unknown`, and
     *   `below_marks` (the maximum is under a mark already entered) on a row.
     *
     * @param  list<string>  $existingIds  the components the subject has now
     * @param  array<string, float>  $highest  component id → the highest mark entered in it
     * @return list<array{id: ?string, name_ar: string, name_en: string, type: string, weight: float, max_mark: float, is_final_exam: bool}>
     */
    public function validateSet(mixed $items, array $existingIds, array $highest): array
    {
        $errors = [];
        if (! is_array($items) || $items === []) {
            throw ValidationException::withMessages(['items' => ['too_few']]);
        }
        if (count($items) > self::MAX_COMPONENTS) {
            throw ValidationException::withMessages(['items' => ['too_many']]);
        }

        $clean = [];
        $seenAr = [];
        $seenEn = [];
        $finals = 0;
        $weights = 0.0;
        foreach (array_values($items) as $i => $item) {
            $item = is_array($item) ? $item : [];
            $id = isset($item['id']) && is_string($item['id']) && $item['id'] !== '' ? $item['id'] : null;
            if ($id !== null && ! in_array($id, $existingIds, true)) {
                $errors["items.$i.id"][] = 'unknown';
            }

            $nameAr = trim((string) ($item['name_ar'] ?? ''));
            $nameEn = trim((string) ($item['name_en'] ?? ''));
            foreach (['name_ar' => $nameAr, 'name_en' => $nameEn] as $field => $name) {
                if ($name === '') {
                    $errors["items.$i.$field"][] = 'required';
                } elseif (mb_strlen($name) > 100) {
                    $errors["items.$i.$field"][] = 'too_long';
                }
            }
            $keyAr = mb_strtolower($nameAr);
            $keyEn = mb_strtolower($nameEn);
            if ($nameAr !== '' && isset($seenAr[$keyAr])) {
                $errors["items.$i.name_ar"][] = 'duplicate';
            }
            if ($nameEn !== '' && isset($seenEn[$keyEn])) {
                $errors["items.$i.name_en"][] = 'duplicate';
            }
            $seenAr[$keyAr] = true;
            $seenEn[$keyEn] = true;

            $type = (string) ($item['type'] ?? '');
            if (! in_array($type, self::TYPES, true)) {
                $errors["items.$i.type"][] = 'type';
            }

            $weight = is_numeric($item['weight'] ?? null) ? round((float) $item['weight'], 2) : null;
            if ($weight === null || $weight <= 0 || $weight > 100) {
                $errors["items.$i.weight"][] = 'weight';
            }
            $max = is_numeric($item['max_mark'] ?? null) ? round((float) $item['max_mark'], 2) : null;
            if ($max === null || $max <= 0 || $max > self::MAX_MARK) {
                $errors["items.$i.max_mark"][] = 'max_mark';
            } elseif ($id !== null && isset($highest[$id]) && $highest[$id] > $max + 0.0001) {
                $errors["items.$i.max_mark"][] = 'below_marks';
            }

            $final = filter_var($item['is_final_exam'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $finals += $final ? 1 : 0;
            $weights += (float) ($weight ?? 0);

            $clean[] = [
                'id' => $id,
                'name_ar' => $nameAr,
                'name_en' => $nameEn,
                'type' => $type,
                'weight' => (float) ($weight ?? 0),
                'max_mark' => (float) ($max ?? 0),
                'is_final_exam' => $final,
            ];
        }

        if ($finals > 1) {
            $errors['items'][] = 'final_twice';
        }
        if (abs($weights - 100) > 0.005) {
            $errors['items'][] = 'weights_total';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $clean;
    }

    /**
     * A student's grade in a subject, from its marks: the total out of 100 (the
     * running sum of what has been entered), and once every component has a
     * mark the letter, its points, whether it passes and the moment it was
     * complete.
     *
     * @param  Collection<int, AssessmentComponent>  $components
     * @param  Collection<int, GradeMark>|null  $marks  the grade's marks, when already loaded
     * @param  bool  $entered  marks were just entered, so a complete grade is stamped now
     */
    public function recomputeGrade(FinalGrade $grade, Collection $components, ?Collection $marks = null, bool $entered = false): void
    {
        $marks ??= GradeMark::query()->where('final_grade_id', $grade->id)->get();
        $byComponent = $marks->keyBy(fn (GradeMark $mark) => (string) $mark->assessment_component_id);

        $total = 0.0;
        $complete = $components->isNotEmpty();
        foreach ($components as $component) {
            $mark = $byComponent->get((string) $component->id)?->mark;
            if ($mark === null) {
                $complete = false;

                continue;
            }
            $total += (float) $mark / max(0.01, (float) $component->max_mark) * (float) $component->weight;
        }
        $total = round(min(100.0, $total), 2);
        if ($grade->isCoded()) {
            $grade->forceFill(['total' => $total])->save();

            return;
        }
        $result = $complete
            ? $this->resultFor($grade->student()->first(), $this->gradingModeOfCourse((string) $grade->course_id), $total)
            : ['letter' => '', 'points' => null, 'passed' => null];

        $grade->forceFill([
            'total' => $total,
            'letter' => $result['letter'],
            'grade_points' => $result['points'],
            'is_passed' => $result['passed'],
            'graded_at' => $complete ? ($entered ? now() : ($grade->graded_at ?? now())) : null,
        ])->save();
    }

    /**
     * What a complete total earns a student: the letter on their scale (P or NP
     * for a pass/fail course), its grade points where it counts in the GPA,
     * and whether it passes.
     *
     * @return array{letter: string, points: ?float, passed: bool}
     */
    public function resultFor(?Student $student, string $mode, float $total): array
    {
        $scheme = $this->scales->forStudent($student);
        if ($mode === 'pass_fail') {
            $passed = $total >= (float) ($scheme?->pass_mark ?? 60);

            return ['letter' => $passed ? 'P' : 'NP', 'points' => null, 'passed' => $passed];
        }
        $item = $this->scales->itemFor($scheme, $total);
        $letter = $item?->letter ?? 'F';

        return [
            'letter' => $letter,
            'points' => $item !== null && $item->counts_in_gpa && $item->grade_points !== null ? (float) $item->grade_points : null,
            'passed' => $this->scales->passes($scheme, $letter, $total),
        ];
    }

    /**
     * After a course moved between letters and pass/fail: its complete grades
     * in subjects still open are given again. A closed subject's are final.
     */
    public function relabelCourse(string $courseId): void
    {
        $this->courseModes = [];
        $mode = $this->gradingModeOfCourse($courseId);
        FinalGrade::query()
            ->where('course_id', $courseId)
            ->whereNotNull('graded_at')
            ->whereNotIn('course_offering_id', GradeSheet::query()->where('status', GradeSheet::CLOSED)->select('course_offering_id'))
            ->with('student')
            ->orderBy('id')
            ->chunk(200, function ($grades) use ($mode) {
                foreach ($grades as $grade) {
                    $result = $this->resultFor($grade->student, $mode, (float) $grade->total);
                    $grade->forceFill(['letter' => $result['letter'], 'grade_points' => $result['points'], 'is_passed' => $result['passed']])->save();
                }
            });

    }

    /** Every grade of the subject in its term, after its components changed. */
    public function recomputeOffering(string $offeringId): void
    {
        $components = $this->stored($offeringId);
        FinalGrade::query()
            ->where('course_offering_id', $offeringId)
            ->with('marks')
            ->orderBy('id')
            ->chunk(200, function ($grades) use ($components) {
                foreach ($grades as $grade) {
                    $this->recomputeGrade($grade, $components, $grade->marks);
                }
            });

    }

    /**
     * How many marks each component holds, and the highest.
     *
     * @param  list<string>  $componentIds
     * @return array<string, array{count: int, highest: float}>
     */
    public function markStats(array $componentIds): array
    {
        if ($componentIds === []) {
            return [];
        }

        return GradeMark::query()
            ->whereIn('assessment_component_id', $componentIds)
            ->whereNotNull('mark')
            ->groupBy('assessment_component_id')
            ->selectRaw('assessment_component_id, count(*) as marks, max(mark) as highest')
            ->get()
            ->mapWithKeys(fn ($row) => [(string) $row->assessment_component_id => [
                'count' => (int) $row->marks,
                'highest' => (float) $row->highest,
            ]])
            ->all();
    }

    /** A course's grading mode: letters, or pass/fail. */
    public function gradingModeOfCourse(string $courseId): string
    {
        return $this->courseModes[$courseId] ??= (string) (DB::table('courses')->where('id', $courseId)->value('grading_mode') ?: 'letter');
    }

    /** @return Collection<int, AssessmentComponent> */
    private function stored(string $offeringId): Collection
    {
        return AssessmentComponent::query()
            ->where('course_offering_id', $offeringId)
            ->orderBy('sort')
            ->get();
    }
}
