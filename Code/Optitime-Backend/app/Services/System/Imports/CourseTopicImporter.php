<?php

namespace App\Services\System\Imports;

use App\Models\Course;
use App\Models\CourseTopic;
use App\Models\User;
use App\Services\Curriculum\CourseTopics;
use Illuminate\Database\Eloquent\Model;

/**
 * Syllabi from a spreadsheet, one topic a row: the course, the part (its
 * lectures' or its lab's), the week, the titles and a description, in the
 * order they are taught. A topic already in that course, part and week
 * under the same Arabic title is the same topic: updated when the import is
 * asked to update, else left as it is.
 */
final class CourseTopicImporter extends Importer
{
    /** The words a file may use for each part, as the export writes them too. */
    private const PART_ALIASES = [
        'نظري' => 'theory',
        'النظري' => 'theory',
        'محاضرات' => 'theory',
        'lecture' => 'theory',
        'lectures' => 'theory',
        'عملي' => 'lab',
        'العملي' => 'lab',
        'مخبر' => 'lab',
        'practical' => 'lab',
        'laboratory' => 'lab',
    ];

    public function type(): string
    {
        return 'course_topics';
    }

    public function permission(): string
    {
        return 'courses.update';
    }

    public function fields(): array
    {
        return [
            'course_code' => ['required' => true, 'synonyms' => ['course', 'المقرر', 'رمز المقرر'], 'example' => 'SW101'],
            'course_department' => ['synonyms' => ['course department', 'department', 'قسم المقرر', 'القسم'], 'example' => ''],
            'component' => ['synonyms' => ['part', 'theory or lab', 'الجزء', 'نظري أو عملي'], 'options' => CourseTopic::COMPONENTS, 'example' => 'theory'],
            'week_no' => ['required' => true, 'synonyms' => ['week', 'week number', 'الأسبوع', 'رقم الأسبوع'], 'example' => '1'],
            'title_ar' => ['required' => true, 'synonyms' => ['topic', 'title', 'الموضوع', 'العنوان', 'المفردة'], 'example' => 'مدخل إلى الخوارزميات'],
            'title_en' => ['synonyms' => ['english title', 'topic in english', 'العنوان بالانجليزية'], 'example' => 'Introduction to algorithms'],
            'description' => ['synonyms' => ['details', 'notes', 'الوصف', 'التفاصيل'], 'example' => ''],
        ];
    }

    public function prepare(ImportContext $context): void
    {
        CourseLookup::prepare($context);
    }

    public function check(array $values, ImportContext $context): array
    {
        $errors = [];
        $data = [];
        $data['course_id'] = CourseLookup::find($values, 'course_code', 'course_department', $context, $errors);
        // A row that names no part is the lectures', or the lab's on a course with no lectures.
        $parts = $data['course_id'] ? CourseTopics::partsOf(Course::query()->find($data['course_id'])) : CourseTopic::COMPONENTS;
        $data['component'] = self::option($values['component'] ?? '', CourseTopic::COMPONENTS, false, $errors, 'component', self::PART_ALIASES) ?? $parts[0];
        if (! isset($errors['component']) && ! in_array($data['component'], $parts, true)) {
            $errors['component'] = 'part_not_taught';
        }
        $data['week_no'] = self::integer($values['week_no'] ?? '', 1, CourseTopics::MAX_WEEK, true, $errors, 'week_no');
        $data['title_ar'] = self::text($values['title_ar'] ?? '', CourseTopics::MAX_TITLE, true, $errors, 'title_ar');
        $data['title_en'] = self::text($values['title_en'] ?? '', CourseTopics::MAX_TITLE, false, $errors, 'title_en');
        $data['description'] = self::text($values['description'] ?? '', CourseTopics::MAX_DESCRIPTION, false, $errors, 'description');

        // The same topic twice in one file.
        $data['topic_key'] = $data['course_id'] && $data['week_no'] && $data['title_ar']
            ? $data['course_id'].'|'.$data['component'].'|'.$data['week_no'].'|'.Importer::normalize($data['title_ar'])
            : null;

        return [$data, $errors];
    }

    public function existing(array $data, ImportContext $context): ?Model
    {
        if (! $data['topic_key']) {
            return null;
        }

        return CourseTopic::query()
            ->where('course_id', $data['course_id'])->where('component', $data['component'])
            ->where('week_no', $data['week_no'])
            ->get()
            ->first(fn (CourseTopic $t) => Importer::normalize((string) $t->title_ar) === Importer::normalize($data['title_ar']));
    }

    public function create(array $data, ImportContext $context, User $actor): Model
    {
        $sort = (int) CourseTopic::query()->where('course_id', $data['course_id'])->where('week_no', $data['week_no'])->where('component', $data['component'])->max('sort');

        return CourseTopic::query()->create([
            'course_id' => $data['course_id'],
            ...(['component' => $data['component']]),
            'week_no' => $data['week_no'],
            'title_ar' => trim($data['title_ar']),
            'title_en' => $data['title_en'] !== null ? trim($data['title_en']) : null,
            'description' => $data['description'],
            'sort' => $sort + 1,
        ]);
    }

    public function update(Model $record, array $data, ImportContext $context, User $actor): void
    {
        /** @var CourseTopic $record */
        $record->fill(array_filter([
            'title_ar' => trim($data['title_ar']),
            'title_en' => $data['title_en'] !== null ? trim($data['title_en']) : null,
            'description' => $data['description'],
        ], fn ($v) => $v !== null))->save();
    }
}
