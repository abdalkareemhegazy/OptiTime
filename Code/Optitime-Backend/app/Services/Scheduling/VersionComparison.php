<?php

namespace App\Services\Scheduling;

use App\Models\ScheduleSession;
use App\Models\SemesterSchedulePlan;
use App\Scheduling\DayMapping;
use Illuminate\Support\Collection;

/**
 * Two versions of a term's timetable side by side (Phase 6, step 5; plan:
 * `GET /schedule-versions/compare?a=&b=`): section by section, the lectures
 * that stayed as they were, those that moved to another time, another room or
 * another teacher, or to other weeks (Phase 6, step 6), and those only one of
 * them has.
 */
final class VersionComparison
{
    /**
     * @return array{summary: array<string, int>, courses: list<array<string, mixed>>}
     */
    public function compare(SemesterSchedulePlan $a, SemesterSchedulePlan $b): array
    {
        $before = $this->lectures($a)->groupBy('section_id');
        $after = $this->lectures($b)->groupBy('section_id');
        $summary = ['unchanged' => 0, 'changed' => 0, 'time' => 0, 'weeks' => 0, 'room' => 0, 'teacher' => 0, 'added' => 0, 'removed' => 0];
        $courses = [];

        foreach ($before->keys()->merge($after->keys())->unique() as $sectionId) {
            $left = ($before[$sectionId] ?? collect())->values()->all();
            $right = ($after[$sectionId] ?? collect())->values()->all();
            $rows = [];

            // The same lecture in both: as it was.
            foreach ($left as $i => $lecture) {
                foreach ($right as $j => $other) {
                    if ($this->same($lecture, $other)) {
                        $summary['unchanged']++;
                        unset($left[$i], $right[$j]);

                        break;
                    }
                }
            }
            // The rest in order: changed while both have one, then added or removed.
            $left = array_values($left);
            $right = array_values($right);
            $pairs = min(count($left), count($right));
            for ($k = 0; $k < $pairs; $k++) {
                $fields = $this->differences($left[$k], $right[$k]);
                foreach ($fields as $field) {
                    $summary[$field]++;
                }
                $summary['changed']++;
                $rows[] = ['change' => 'changed', 'fields' => $fields, 'before' => $left[$k], 'after' => $right[$k]];
            }
            foreach (array_slice($left, $pairs) as $lecture) {
                $summary['removed']++;
                $rows[] = ['change' => 'removed', 'fields' => [], 'before' => $lecture, 'after' => null];
            }
            foreach (array_slice($right, $pairs) as $lecture) {
                $summary['added']++;
                $rows[] = ['change' => 'added', 'fields' => [], 'before' => null, 'after' => $lecture];
            }
            if ($rows === []) {
                continue;
            }

            $sample = $rows[0]['before'] ?? $rows[0]['after'];
            $key = $sample['course']['id'] ?? '';
            $courses[$key] ??= ['course' => $sample['course'], 'sections' => []];
            $courses[$key]['sections'][] = ['section' => $sample['section'], 'rows' => $rows];
        }

        $courses = array_values($courses);
        usort($courses, fn ($x, $y) => strcmp((string) ($x['course']['code'] ?? ''), (string) ($y['course']['code'] ?? '')));

        return ['summary' => $summary, 'courses' => $courses];
    }

    /** @return Collection<int, array<string, mixed>> */
    private function lectures(SemesterSchedulePlan $version): Collection
    {
        return ScheduleSession::query()
            ->where('schedule_plan_id', $version->id)
            ->with([
                'courseOffering.course:id,code,name_ar,name_en',
                'sectionInstructor.section:id,section_name,section_number,component',
                'sectionInstructor.instructor.user:id,full_name,name_en',
                'room:id,name_ar,name_en,code',
            ])
            ->orderBy('day_value')->orderBy('start_time')->orderBy('id')
            ->get()
            ->map(fn (ScheduleSession $s) => [
                'id' => (string) $s->id,
                'section_id' => (string) $s->sectionInstructor?->section_id,
                'course' => [
                    'id' => (string) $s->courseOffering?->course?->id,
                    'code' => $s->courseOffering?->course?->code,
                    'name_ar' => $s->courseOffering?->course?->name_ar,
                    'name_en' => $s->courseOffering?->course?->name_en,
                ],
                'section' => [
                    'id' => (string) $s->sectionInstructor?->section_id,
                    'name' => $s->sectionInstructor?->section?->section_name,
                    'number' => $s->sectionInstructor?->section?->section_number,
                    'component' => $s->sectionInstructor?->section?->component,
                ],
                'day' => DayMapping::toShort((string) $s->day_value),
                'start' => substr((string) $s->start_time, 0, 5),
                'end' => substr((string) $s->end_time, 0, 5),
                'weeks' => $s->weeks(),
                'room' => $s->room ? ['id' => (string) $s->room->id, 'code' => $s->room->code, 'name_ar' => $s->room->name_ar, 'name_en' => $s->room->name_en] : null,
                'teacher' => [
                    'id' => (string) $s->sectionInstructor?->instructor_id,
                    'name' => $s->sectionInstructor?->instructor?->user?->full_name,
                    'name_en' => $s->sectionInstructor?->instructor?->user?->name_en,
                ],
            ]);
    }

    /** @param  array<string, mixed>  $x */
    private function same(array $x, array $y): bool
    {
        return $this->differences($x, $y) === [];
    }

    /**
     * What differs between two lectures of a section: their time (day, start
     * or end), their weeks, their room, their teacher.
     *
     * @return list<string>
     */
    private function differences(array $x, array $y): array
    {
        $fields = [];
        if ($x['day'] !== $y['day'] || $x['start'] !== $y['start'] || $x['end'] !== $y['end']) {
            $fields[] = 'time';
        }
        if ($x['weeks'] !== $y['weeks']) {
            $fields[] = 'weeks';
        }
        if (($x['room']['id'] ?? null) !== ($y['room']['id'] ?? null)) {
            $fields[] = 'room';
        }
        if ($x['teacher']['id'] !== $y['teacher']['id']) {
            $fields[] = 'teacher';
        }

        return $fields;
    }
}
