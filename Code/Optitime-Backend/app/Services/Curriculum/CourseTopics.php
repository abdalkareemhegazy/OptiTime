<?php

namespace App\Services\Curriculum;

use App\Models\Course;
use App\Models\CourseTopic;
use App\Models\Semester;
use Illuminate\Validation\ValidationException;

/**
 * A course's syllabus (plan: `CourseTopic`, `TopicController`): its topics,
 * week by week, in the order they are taught.
 *
 * The syllabus has a part for each way the course is taught: what its
 * lectures cover and what its lab does, each week by week. A theoretical
 * course has only the first, a practical one only the second.
 *
 * The syllabus is saved whole, but a topic sent back with its id keeps it,
 * so what the teaching phase records against a topic survives an edit.
 */
final class CourseTopics
{
    public const MAX_TOPICS = 200;

    public const MAX_WEEK = 60;

    public const MAX_TITLE = 255;

    public const MAX_DESCRIPTION = 2000;

    /** When no term says how many weeks it teaches. */
    public const DEFAULT_WEEKS = 16;

    /**
     * The parts of the syllabus a course has: the lectures' where it has
     * classroom sections, the lab's where it has lab sections, as its
     * category says.
     *
     * @return list<string>
     */
    public static function partsOf(?Course $course): array
    {
        $types = Course::sectionTypesFor((string) ($course?->category ?? 'theoretical'));

        return array_values(array_filter([
            in_array('room', $types, true) ? 'theory' : null,
            in_array('lab', $types, true) ? 'lab' : null,
        ]));
    }

    /**
     * The syllabus, week by week; within a week, the lectures' topics before
     * the lab's, each in their order.
     *
     * @return list<array{id: string, component: string, week_no: int, title_ar: string, title_en: ?string, description: ?string, sort: int}>
     */
    public function forCourse(string $courseId): array
    {
        return CourseTopic::query()
            ->where('course_id', $courseId)
            ->orderBy('week_no')
            ->orderBy('sort')
            ->get()
            ->map(fn (CourseTopic $t) => [
                'id' => (string) $t->id,
                'component' => $t->component === 'lab' ? 'lab' : 'theory',
                'week_no' => (int) $t->week_no,
                'title_ar' => (string) $t->title_ar,
                'title_en' => $t->title_en,
                'description' => $t->description,
                'sort' => (int) $t->sort,
            ])
            ->sortBy(fn (array $t) => [$t['week_no'], array_search($t['component'], CourseTopic::COMPONENTS, true), $t['sort']])
            ->values()
            ->all();
    }

    /**
     * A syllabus from a request, checked. Each topic goes to its week and its
     * part (the lectures' when none is given) in the order it was sent.
     * Refused with a reason per topic, under `topics.{i}.{field}`:
     * `required`, `too_long`, `week` (outside 1 to MAX_WEEK), `missing` (an id
     * that is not one of this course's topics), `duplicate` (an id sent
     * twice), `component` (neither part) or `not_taught` (a part the course
     * does not have: lab topics on a theoretical course, say); or `too_many`
     * under `topics`.
     *
     * @return list<array{id: ?string, component: string, week_no: int, title_ar: string, title_en: ?string, description: ?string, sort: int}>
     */
    public function resolve(string $courseId, mixed $items): array
    {
        $items = is_array($items) ? array_values($items) : [];
        if (count($items) > self::MAX_TOPICS) {
            throw ValidationException::withMessages(['topics' => ['too_many']]);
        }
        $own = CourseTopic::query()->where('course_id', $courseId)->pluck('id')->map(fn ($id) => (string) $id)->flip();
        $parts = self::partsOf(Course::query()->find($courseId));

        $errors = [];
        $clean = [];
        $seenIds = [];
        foreach ($items as $i => $item) {
            $item = is_array($item) ? $item : [];
            $path = "topics.$i";
            $id = isset($item['id']) && $item['id'] !== '' && $item['id'] !== null ? (string) $item['id'] : null;
            if ($id !== null) {
                if (! $own->has($id)) {
                    $errors["$path.id"][] = 'missing';
                } elseif (isset($seenIds[$id])) {
                    $errors["$path.id"][] = 'duplicate';
                }
                $seenIds[$id] = true;
            }

            $component = trim((string) ($item['component'] ?? '')) ?: 'theory';
            if (! in_array($component, CourseTopic::COMPONENTS, true)) {
                $errors["$path.component"][] = 'component';
            } elseif (! in_array($component, $parts, true)) {
                $errors["$path.component"][] = 'not_taught';
            }

            $week = filter_var($item['week_no'] ?? null, FILTER_VALIDATE_INT);
            if ($week === false || $week < 1 || $week > self::MAX_WEEK) {
                $errors["$path.week_no"][] = 'week';
            }
            $titleAr = trim((string) ($item['title_ar'] ?? ''));
            if ($titleAr === '') {
                $errors["$path.title_ar"][] = 'required';
            } elseif (mb_strlen($titleAr) > self::MAX_TITLE) {
                $errors["$path.title_ar"][] = 'too_long';
            }
            $titleEn = trim((string) ($item['title_en'] ?? ''));
            if (mb_strlen($titleEn) > self::MAX_TITLE) {
                $errors["$path.title_en"][] = 'too_long';
            }
            $description = trim((string) ($item['description'] ?? ''));
            if (mb_strlen($description) > self::MAX_DESCRIPTION) {
                $errors["$path.description"][] = 'too_long';
            }

            $clean[] = [
                'id' => $id,
                // Before the parts' migration every topic is the lectures'.
                'component' => $component === 'lab' ? 'lab' : 'theory',
                'week_no' => (int) $week,
                'title_ar' => $titleAr,
                'title_en' => $titleEn !== '' ? $titleEn : null,
                'description' => $description !== '' ? $description : null,
                'order' => $i,
            ];
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        // By week and part, keeping the order sent within each.
        $partOrder = array_flip(CourseTopic::COMPONENTS);
        usort($clean, fn ($a, $b) => [$a['week_no'], $partOrder[$a['component']], $a['order']] <=> [$b['week_no'], $partOrder[$b['component']], $b['order']]);
        $sorts = [];
        foreach ($clean as &$topic) {
            $key = $topic['week_no'].'|'.$topic['component'];
            $sorts[$key] = ($sorts[$key] ?? 0) + 1;
            $topic['sort'] = $sorts[$key];
            unset($topic['order']);
        }
        unset($topic);

        return $clean;
    }

    /**
     * Replaces the syllabus: topics sent with an id are updated in place,
     * the others created, and the ones not sent removed.
     *
     * @param  list<array{id: ?string, component?: string, week_no: int, title_ar: string, title_en: ?string, description: ?string, sort: int}>  $topics
     */
    public function sync(Course $course, array $topics): void
    {
        $kept = array_values(array_filter(array_column($topics, 'id')));
        CourseTopic::query()->where('course_id', $course->id)->whereNotIn('id', $kept)->delete();
        foreach ($topics as $topic) {
            $values = [
                ...(['component' => ($topic['component'] ?? 'theory') === 'lab' ? 'lab' : 'theory']),
                'week_no' => $topic['week_no'],
                'title_ar' => $topic['title_ar'],
                'title_en' => $topic['title_en'],
                'description' => $topic['description'],
                'sort' => $topic['sort'],
            ];
            if ($topic['id'] !== null) {
                CourseTopic::query()->where('course_id', $course->id)->whereKey($topic['id'])->update($values);
            } else {
                CourseTopic::query()->create($values + ['course_id' => $course->id]);
            }
        }
    }

    /**
     * The syllabus as the audit trail keeps it: "3 · Arrays", or «3 · عملي ·
     * …» for a topic of the lab, with the English title and the start of the
     * description when there is one.
     *
     * @return list<string>
     */
    public function summary(string $courseId): array
    {
        return array_map(
            fn (array $t) => $t['week_no'].' · '.($t['component'] === 'lab' ? 'عملي · ' : '').$t['title_ar']
                .($t['title_en'] ? ' / '.$t['title_en'] : '')
                .($t['description'] ? ' — '.mb_substr($t['description'], 0, 80) : ''),
            $this->forCourse($courseId),
        );
    }

    /** How many weeks a term teaches: the current term's, else the latest term's, else 16. */
    public function weeksGuide(): int
    {
        $weeks = Semester::query()->where('is_active', true)->value('weeks_count')
            ?? Semester::query()->whereNotNull('weeks_count')->orderByDesc('start_date')->value('weeks_count');

        return $weeks ? (int) $weeks : self::DEFAULT_WEEKS;
    }
}
