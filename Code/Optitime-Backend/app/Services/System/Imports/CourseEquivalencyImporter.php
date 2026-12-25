<?php

namespace App\Services\System\Imports;

use App\Models\CourseEquivalency;
use App\Models\CoursePrerequisite;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * An equivalency table, one pair of courses a row, as a curriculum revision
 * hands it over: the course, the course whose pass counts for it, and
 * whether it works both ways. The same checks as the course screen
 * (CourseEquivalencies): two different courses, neither required by the
 * other, and another department's course only for someone who may change it.
 *
 * A course is found by its code; the department is needed only when two
 * departments use the same code.
 */
final class CourseEquivalencyImporter extends Importer
{
    public const DIRECTIONS = ['both', 'one_way'];

    private const DIRECTION_ALIASES = [
        'two way' => 'both',
        'both ways' => 'both',
        'two ways' => 'both',
        'mutual' => 'both',
        'bidirectional' => 'both',
        'باتجاهين' => 'both',
        'بالاتجاهين' => 'both',
        'متبادل' => 'both',
        'متبادلة' => 'both',
        'كلاهما' => 'both',
        'one way' => 'one_way',
        'oneway' => 'one_way',
        'باتجاه واحد' => 'one_way',
        'اتجاه واحد' => 'one_way',
    ];

    public function type(): string
    {
        return 'course_equivalencies';
    }

    public function permission(): string
    {
        return 'courses.update';
    }

    public function fields(): array
    {
        return [
            'course_code' => ['required' => true, 'synonyms' => ['course', 'new course', 'المقرر', 'رمز المقرر', 'المقرر الجديد'], 'example' => 'SW110'],
            'course_department' => ['synonyms' => ['course department', 'department', 'قسم المقرر', 'القسم'], 'example' => 'SE'],
            'equivalent_code' => ['required' => true, 'synonyms' => ['equivalent', 'equivalent course', 'old course', 'المقرر المعادل', 'رمز المقرر المعادل', 'المقرر القديم'], 'example' => 'SW101'],
            'equivalent_department' => ['synonyms' => ['equivalent department', 'قسم المقرر المعادل'], 'example' => ''],
            'direction' => ['synonyms' => ['way', 'counts', 'الاتجاه', 'نوع المعادلة'], 'options' => self::DIRECTIONS, 'example' => 'both'],
            'notes' => ['synonyms' => ['note', 'reason', 'ملاحظات', 'السبب'], 'example' => ''],
        ];
    }

    public function prepare(ImportContext $context): void
    {
        CourseLookup::prepare($context);
        $pairs = [];
        foreach (CoursePrerequisite::query()->get(['course_id', 'prerequisite_course_id']) as $row) {
            $pairs[self::pairKey((string) $row->course_id, (string) $row->prerequisite_course_id)] = true;
        }
        $context->remember('requirement_pairs', $pairs);
    }

    public function check(array $values, ImportContext $context): array
    {
        $errors = [];
        $data = [];

        $data['course_id'] = CourseLookup::find($values, 'course_code', 'course_department', $context, $errors);
        $data['equivalent_course_id'] = CourseLookup::find($values, 'equivalent_code', 'equivalent_department', $context, $errors);
        $data['direction'] = self::option($values['direction'] ?? '', self::DIRECTIONS, false, $errors, 'direction', self::DIRECTION_ALIASES) ?? 'both';
        $data['notes'] = self::text($values['notes'] ?? '', 500, false, $errors, 'notes');

        $data['pair_key'] = null;
        if ($data['course_id'] && $data['equivalent_course_id']) {
            if ($data['course_id'] === $data['equivalent_course_id']) {
                $errors['equivalent_code'] = 'same_course';
            } else {
                $data['pair_key'] = self::pairKey($data['course_id'], $data['equivalent_course_id']);
                if ($context->lookup('requirement_pairs', $data['pair_key'])) {
                    $errors['equivalent_code'] = 'equivalency_requirement';
                }
            }
        }

        return [$data, $errors];
    }

    public function existing(array $data, ImportContext $context): ?Model
    {
        if (! $data['pair_key']) {
            return null;
        }

        return CourseEquivalency::query()
            ->where(fn ($q) => $q->where('course_id', $data['course_id'])->where('equivalent_course_id', $data['equivalent_course_id']))
            ->orWhere(fn ($q) => $q->where('course_id', $data['equivalent_course_id'])->where('equivalent_course_id', $data['course_id']))
            ->first();
    }

    public function create(array $data, ImportContext $context, User $actor): Model
    {
        return CourseEquivalency::query()->create([
            'course_id' => $data['course_id'],
            'equivalent_course_id' => $data['equivalent_course_id'],
            'is_bidirectional' => $data['direction'] === 'both',
            'notes' => $data['notes'],
        ]);
    }

    public function update(Model $record, array $data, ImportContext $context, User $actor): void
    {
        /** @var CourseEquivalency $record */
        // Written the way the row says: the equivalent counts for the course.
        $record->forceFill([
            'course_id' => $data['course_id'],
            'equivalent_course_id' => $data['equivalent_course_id'],
            'is_bidirectional' => $data['direction'] === 'both',
            'notes' => $data['notes'] ?? $record->notes,
        ])->save();
    }

    private static function pairKey(string $a, string $b): string
    {
        return strcmp($a, $b) < 0 ? $a.'|'.$b : $b.'|'.$a;
    }
}
