<?php

namespace Database\Seeders;

use App\Models\Course;
use App\Models\CourseTopic;
use App\Services\Curriculum\CourseTopics;
use Database\Seeders\Curriculum\Syllabi\Syllabi;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Every course's syllabus: what its lectures cover and what its lab does,
 * fifteen topics a part, written for each course in
 * database/seeders/Curriculum/Syllabi, in Arabic and English.
 *
 * The topics are laid over the weeks of the current term (the course
 * editor's own guide, `CourseTopics::weeksGuide`): the week halfway through
 * is the midterm's and the last the final review's (for a lab, its practical
 * tests; for a graduation project, its progress review and defence; for
 * field training, its reports), and the course's own topics fill the weeks
 * between, in order, one a week (two in some weeks when a term is short).
 *
 * Each syllabus goes through the editor's check (`CourseTopics::resolve`)
 * before anything is stored: a part the course does not teach, a week the
 * term does not have or a title too long stops the seeder, and nothing is
 * written. A course that already has a syllabus keeps it.
 */
class SyllabusSeeder extends Seeder
{
    /** The midterm week and the last week, by what the part is. */
    public const MILESTONES = [
        'theory' => [
            'midterm' => ['مراجعة وامتحان منتصف الفصل', 'Review and midterm exam'],
            'final' => ['مراجعة عامة للمقرر', 'Course review'],
        ],
        'lab' => [
            'midterm' => ['اختبار عملي منتصف الفصل', 'Midterm practical test'],
            'final' => ['الامتحان العملي النهائي', 'Final practical exam'],
        ],
        'project' => [
            'midterm' => ['العرض المرحلي أمام المشرف', 'Progress review with the supervisor'],
            'final' => ['عرض المشروع ومناقشته أمام اللجنة', 'Presenting and defending the project before the committee'],
        ],
        'training' => [
            'midterm' => ['تقرير منتصف التدريب', 'The mid-training report'],
            'final' => ['تسليم التقرير النهائي وعرض التدريب', 'Handing in the final report and presenting the training'],
        ],
    ];

    public function run(): void
    {
        $editor = app(CourseTopics::class);
        $weeks = $editor->weeksGuide();
        $now = now();
        $rows = [];
        $summary = [];
        $byFaculty = [];

        foreach (CurriculumSeeder::catalogue() as $key => $entry) {
            $department = AcademicStructureSeeder::department($key);
            if (! $department) {
                continue;
            }
            $syllabi = $byFaculty[$entry['faculty']] ??= Syllabi::of($entry['faculty']);
            $courses = Course::query()->where('department_id', $department->id)->get()->keyBy('code');
            $written = CourseTopic::query()->whereIn('course_id', $courses->pluck('id'))->distinct()->pluck('course_id')
                ->map(fn ($id) => (string) $id)->flip();
            $made = ['courses' => 0, 'theory' => 0, 'lab' => 0, 'kept' => 0];

            foreach ($entry['courses'] as $course) {
                $model = $courses[$department->code.$course['suffix']] ?? null;
                if ($model === null) {
                    continue;
                }
                if (isset($written[(string) $model->id])) {
                    $made['kept']++;

                    continue;
                }
                $found = Syllabi::find($syllabi, $entry['faculty'], $key, $course);
                if ($found === null) {
                    throw new RuntimeException("No syllabus is written for {$model->code} ({$course['name_en']}).");
                }

                // Every part written is laid out, so the editor's check refuses one the course does not teach.
                $items = [];
                foreach (CourseTopic::COMPONENTS as $part) {
                    if (isset($found[$part])) {
                        $items = [...$items, ...$this->laidOut($found[$part], $part, $course['kind'], $weeks)];
                    } elseif (in_array($part, CourseTopics::partsOf($model), true)) {
                        throw new RuntimeException("The syllabus {$found['key']} has no {$part} part, which {$model->code} teaches.");
                    }
                }
                try {
                    $clean = $editor->resolve((string) $model->id, $items);
                } catch (ValidationException $e) {
                    throw new RuntimeException("The syllabus of {$model->code} breaks the course editor's rules: "
                        .json_encode($e->errors(), JSON_UNESCAPED_UNICODE));
                }

                foreach ($clean as $topic) {
                    $rows[] = [
                        'id' => (string) Str::uuid7(),
                        'course_id' => (string) $model->id,
                        'component' => $topic['component'],
                        'week_no' => $topic['week_no'],
                        'title_ar' => $topic['title_ar'],
                        'title_en' => $topic['title_en'],
                        'description' => $topic['description'],
                        'sort' => $topic['sort'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                    $made[$topic['component']]++;
                }
                $made['courses']++;
            }
            $summary[] = [$department->code, $made['courses'], $made['theory'], $made['lab'], $made['kept']];
        }

        DB::transaction(function () use ($rows) {
            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('course_topics')->insert($chunk);
            }
        });

        $this->report($summary, $weeks);
    }

    /**
     * One part of a syllabus over the term's weeks: the midterm halfway, the
     * last week's milestone at the end, and the topics in the weeks between.
     *
     * @param  list<string>  $topics  «Arabic | English»
     * @return list<array{component: string, week_no: int, title_ar: string, title_en: string}>
     */
    private function laidOut(array $topics, string $part, ?string $kind, int $weeks): array
    {
        $milestones = self::MILESTONES[in_array($kind, ['project', 'training'], true) ? $kind : $part];
        $weeks = max(1, $weeks);
        $midterm = $weeks >= 3 ? (int) ceil($weeks / 2) : null;
        $final = $weeks >= 3 ? $weeks : null;
        $slots = array_values(array_filter(range(1, $weeks), fn (int $week) => $week !== $midterm && $week !== $final));

        $items = [];
        $count = count($topics);
        foreach (array_values($topics) as $i => $topic) {
            // Spread evenly: one a week while there are weeks enough, more in some when not.
            $week = $slots[intdiv($i * count($slots), max(1, $count))];
            [$ar, $en] = Syllabi::titles($topic);
            $items[] = ['component' => $part, 'week_no' => $week, 'title_ar' => $ar, 'title_en' => $en];
        }
        foreach (['midterm' => $midterm, 'final' => $final] as $milestone => $week) {
            if ($week !== null) {
                [$ar, $en] = $milestones[$milestone];
                $items[] = ['component' => $part, 'week_no' => $week, 'title_ar' => $ar, 'title_en' => $en];
            }
        }

        return $items;
    }

    /** @param list<array{0: string, 1: int, 2: int, 3: int, 4: int}> $summary */
    private function report(array $summary, int $weeks): void
    {
        if (! $this->command) {
            return;
        }
        $this->command->table(['Department', 'Courses given a syllabus', 'Lecture topics', 'Lab topics', 'Kept as they were'], $summary);
        $this->command->info(sprintf(
            'Syllabi: %d courses, %d topics, laid over the %d weeks of the term.',
            array_sum(array_column($summary, 1)),
            array_sum(array_column($summary, 2)) + array_sum(array_column($summary, 3)),
            $weeks,
        ));
    }
}
