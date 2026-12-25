<?php

namespace App\Services\Curriculum;

use App\Exceptions\BusinessRuleException;
use App\Models\Course;
use App\Models\CoursePrerequisite;
use App\Models\GradingScaleItem;
use App\Models\GradingScheme;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A course's requirements (plan: `SyncPrerequisitesAction`,
 * `PrerequisiteGraphService`).
 *
 * Two kinds: prerequisites, passed before the course, and co-requisites,
 * taken with it at the latest. Each kind is a list of groups: every group is
 * needed, and within a group any one course will do. A prerequisite may ask
 * for a minimum letter, read on the student's own scale.
 *
 * The check for loops looks at the whole catalogue: courses that can each
 * reach the others through requirements form a knot, and a knot held
 * together by at least one prerequisite can never be entered — every course
 * in it waits for another to be passed first. Two courses that are each
 * other's co-requisites are taken together, which is fine.
 */
final class CourseRequirements
{
    public const MAX_GROUPS = 10;

    public const MAX_PER_GROUP = 12;

    /**
     * A kind of requirement as it was sent, checked, and made tidy.
     *
     * Empty groups are dropped. Problems are added to `$errors` under
     * `{field}`, `{field}.{group}` or `{field}.{group}.{item}.{course_id|min_grade}`
     * with a reason the screen translates: `too_many`, `missing`, `self`,
     * `duplicate`, `both`, `archived`, `min_grade`, `equivalent`.
     *
     * @param  list<string>  $otherKind  course ids already required the other way
     * @param  list<string>  $kept  course ids the course requires already (an archived one may stay)
     * @param  list<string>  $equivalents  course ids equivalent to the course, which cannot be required of it
     * @return list<list<array{course_id: string, min_grade: ?string}>>
     */
    public function clean(string $field, mixed $groups, ?string $courseId, array $otherKind, array $kept, array &$errors, array $equivalents = []): array
    {
        if (! is_array($groups)) {
            return [];
        }
        $groups = array_values(array_filter($groups, fn ($g) => is_array($g) && $g !== []));
        if (count($groups) > self::MAX_GROUPS) {
            $errors[$field][] = 'too_many';

            return [];
        }

        $ids = collect($groups)->flatten(1)->pluck('course_id')->filter()->map(fn ($id) => (string) $id)->unique()->values();
        $known = Course::query()->whereIn('id', $ids)->get(['id', 'is_active'])->keyBy(fn ($c) => (string) $c->id);
        $letters = $this->letters();
        $isPrerequisite = $field === 'prerequisites';

        $seen = [];
        $clean = [];
        foreach ($groups as $g => $group) {
            if (count($group) > self::MAX_PER_GROUP) {
                $errors["$field.$g"][] = 'too_many';

                continue;
            }
            $items = [];
            foreach (array_values($group) as $i => $item) {
                $id = is_array($item) ? (string) ($item['course_id'] ?? '') : (string) $item;
                $path = "$field.$g.$i";
                $course = $known->get($id);
                if ($id === '' || ! $course) {
                    $errors["$path.course_id"][] = 'missing';

                    continue;
                }
                if ($id === $courseId) {
                    $errors["$path.course_id"][] = 'self';

                    continue;
                }
                if (isset($seen[$id])) {
                    $errors["$path.course_id"][] = 'duplicate';

                    continue;
                }
                if (in_array($id, $otherKind, true)) {
                    $errors["$path.course_id"][] = 'both';

                    continue;
                }
                // Passing one counts as passing the other: one cannot come before the other.
                if (in_array($id, $equivalents, true)) {
                    $errors["$path.course_id"][] = 'equivalent';

                    continue;
                }
                // An archived course is taken no more: a new requirement on it
                // could never be met. One already there may stay.
                if ($course->is_active === false && ! in_array($id, $kept, true)) {
                    $errors["$path.course_id"][] = 'archived';

                    continue;
                }
                $seen[$id] = true;

                $min = is_array($item) ? strtoupper(trim((string) ($item['min_grade'] ?? ''))) : '';
                if ($min !== '' && (! $isPrerequisite || ! in_array($min, $letters, true))) {
                    $errors["$path.min_grade"][] = 'min_grade';
                    $min = '';
                }
                $items[] = ['course_id' => $id, 'min_grade' => $min !== '' ? $min : null];
            }
            if ($items !== []) {
                $clean[] = $items;
            }
        }

        return $clean;
    }

    /**
     * The letters a minimum grade may name: every graded letter of every scheme.
     *
     * @return list<string>
     */
    public function letters(): array
    {
        return GradingScaleItem::query()
            ->where('is_special', false)
            ->whereNotNull('min_mark')
            ->orderByDesc('min_mark')
            ->pluck('letter')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Replaces a course's requirements of both kinds.
     *
     * @param  list<list<array{course_id: string, min_grade: ?string}>>  $prerequisites
     * @param  list<list<array{course_id: string, min_grade: ?string}>>  $corequisites
     */
    public function sync(Course $course, array $prerequisites, array $corequisites): void
    {
        CoursePrerequisite::query()->where('course_id', $course->id)->delete();
        foreach (['prerequisite' => $prerequisites, 'corequisite' => $corequisites] as $type => $groups) {
            foreach (array_values($groups) as $g => $group) {
                foreach ($group as $item) {
                    CoursePrerequisite::query()->create([
                        'course_id' => $course->id,
                        'prerequisite_course_id' => $item['course_id'],
                        'type' => $type,
                        'group_no' => $g + 1,
                        'min_grade' => $type === 'prerequisite' ? $item['min_grade'] : null,
                    ]);
                }
            }
        }
    }

    /**
     * Both kinds from a request, checked; a kind not sent keeps what the
     * course has. Refused with the reasons of `clean`, or with
     * `CUR_REQUIREMENT_LOOP` naming the courses a loop would tie together.
     *
     * @param  array{prerequisites?: mixed, corequisites?: mixed}  $input
     * @param  list<string>|null  $equivalents  the course's equivalents when they are being saved with it; else its saved ones
     * @return array{0: list<list<array{course_id: string, min_grade: ?string}>>, 1: list<list<array{course_id: string, min_grade: ?string}>>}
     */
    public function resolve(?Course $course, array $input, ?array $equivalents = null): array
    {
        $stored = $course ? $this->present($course) : ['prerequisites' => [], 'corequisites' => []];
        $asInput = fn (array $groups) => array_map(
            fn (array $group) => array_map(fn (array $item) => ['course_id' => $item['course_id'], 'min_grade' => $item['min_grade']], $group),
            $groups,
        );
        $pre = array_key_exists('prerequisites', $input) ? $input['prerequisites'] : $asInput($stored['prerequisites']);
        $co = array_key_exists('corequisites', $input) ? $input['corequisites'] : $asInput($stored['corequisites']);
        $idsOf = fn ($groups) => collect(is_array($groups) ? $groups : [])
            ->flatten(1)
            ->map(fn ($item) => is_array($item) ? (string) ($item['course_id'] ?? '') : (string) $item)
            ->filter()
            ->values()
            ->all();
        $kept = array_merge($idsOf($asInput($stored['prerequisites'])), $idsOf($asInput($stored['corequisites'])));

        $equivalents ??= $course ? app(CourseEquivalencies::class)->idsFor((string) $course->id) : [];

        $errors = [];
        $cleanPre = $this->clean('prerequisites', $pre, $course?->id, [], $kept, $errors, $equivalents);
        $cleanCo = $this->clean('corequisites', $co, $course?->id, $idsOf($pre), $kept, $errors, $equivalents);
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $knot = $course ? $this->loopFor((string) $course->id, $cleanPre, $cleanCo) : null;
        if ($knot !== null) {
            throw BusinessRuleException::of('CUR_REQUIREMENT_LOOP', 422, details: [
                'courses' => Course::query()->whereIn('id', $knot)->orderBy('code')->get(['id', 'code', 'name_ar', 'name_en'])
                    ->map(fn (Course $c) => ['id' => (string) $c->id, 'code' => (string) $c->code, 'name_ar' => $c->name_ar, 'name_en' => $c->name_en])
                    ->all(),
            ]);
        }

        return [$cleanPre, $cleanCo];
    }

    /**
     * A course's requirements in course codes, for the audit trail:
     * `{prerequisites: [["CS101 ≥ C"], ["CS102", "CS103"]], corequisites: …}`.
     *
     * @return array<string, list<list<string>>>
     */
    public function summary(Course $course): array
    {
        return array_map(
            fn (array $groups) => array_map(fn (array $group) => array_map(
                fn (array $item) => $item['code'].($item['min_grade'] ? ' ≥ '.$item['min_grade'] : ''),
                $group,
            ), $groups),
            $this->present($course),
        );
    }

    /**
     * Both kinds as groups, each course with its code and names.
     *
     * @return array{prerequisites: list<array<string, mixed>>, corequisites: list<array<string, mixed>>}
     */
    public function present(Course $course): array
    {
        return $this->fromRows(CoursePrerequisite::query()
            ->where('course_id', $course->id)
            ->with('prerequisiteCourse:id,code,name_ar,name_en,is_active')
            ->get());
    }

    /**
     * The same, from rows already loaded (a list of courses reads them all at once).
     *
     * @param  Collection<int, CoursePrerequisite>  $rows
     * @return array{prerequisites: list<array<string, mixed>>, corequisites: list<array<string, mixed>>}
     */
    public function fromRows($rows): array
    {
        $rows = $rows->sortBy([['group_no', 'asc'], ['created_at', 'asc']]);

        $out = ['prerequisites' => [], 'corequisites' => []];
        foreach (['prerequisite' => 'prerequisites', 'corequisite' => 'corequisites'] as $type => $key) {
            $out[$key] = $rows->where('type', $type)
                ->groupBy('group_no')
                ->values()
                ->map(fn ($group) => $group->map(fn (CoursePrerequisite $row) => [
                    'course_id' => (string) $row->prerequisite_course_id,
                    'code' => (string) ($row->prerequisiteCourse?->code ?? ''),
                    'name_ar' => $row->prerequisiteCourse?->name_ar,
                    'name_en' => $row->prerequisiteCourse?->name_en,
                    'is_active' => $row->prerequisiteCourse?->is_active !== false,
                    'min_grade' => $row->min_grade,
                ])->values()->all())
                ->all();
        }

        return $out;
    }

    /**
     * Every requirement in the catalogue as edges from a course to what it
     * requires, with one course's own replaced by a proposal.
     *
     * @param  list<list<array{course_id: string}>>|null  $prerequisites
     * @param  list<list<array{course_id: string}>>|null  $corequisites
     * @return array<string, list<array{to: string, type: string}>>
     */
    public function edges(?string $replacing = null, ?array $prerequisites = null, ?array $corequisites = null): array
    {
        $edges = [];
        foreach (DB::table('course_prerequisites')->get(['course_id', 'prerequisite_course_id', 'type']) as $row) {
            $from = (string) $row->course_id;
            if ($from === $replacing) {
                continue;
            }
            $edges[$from][] = ['to' => (string) $row->prerequisite_course_id, 'type' => (string) ($row->type ?: 'prerequisite')];
        }
        if ($replacing !== null) {
            foreach (['prerequisite' => $prerequisites ?? [], 'corequisite' => $corequisites ?? []] as $type => $groups) {
                foreach ($groups as $group) {
                    foreach ($group as $item) {
                        $edges[$replacing][] = ['to' => (string) $item['course_id'], 'type' => $type];
                    }
                }
            }
        }

        return $edges;
    }

    /**
     * The knots no student could get through: groups of courses that each
     * reach the others, held together by at least one prerequisite.
     *
     * @param  array<string, list<array{to: string, type: string}>>  $edges
     * @return list<list<string>> the course ids of each knot
     */
    public function loops(array $edges): array
    {
        $index = 0;
        $stack = [];
        $onStack = [];
        $indices = [];
        $low = [];
        $component = [];
        $components = [];

        $nodes = array_keys($edges);
        foreach ($edges as $list) {
            foreach ($list as $edge) {
                $nodes[] = $edge['to'];
            }
        }
        $nodes = array_values(array_unique($nodes));

        // Tarjan's strongly connected components.
        $visit = function (string $v) use (&$visit, &$index, &$stack, &$onStack, &$indices, &$low, &$component, &$components, $edges) {
            $indices[$v] = $low[$v] = $index++;
            $stack[] = $v;
            $onStack[$v] = true;
            foreach ($edges[$v] ?? [] as $edge) {
                $w = $edge['to'];
                if (! isset($indices[$w])) {
                    $visit($w);
                    $low[$v] = min($low[$v], $low[$w]);
                } elseif (! empty($onStack[$w])) {
                    $low[$v] = min($low[$v], $indices[$w]);
                }
            }
            if ($low[$v] === $indices[$v]) {
                $members = [];
                do {
                    $w = array_pop($stack);
                    $onStack[$w] = false;
                    $component[$w] = count($components);
                    $members[] = $w;
                } while ($w !== $v);
                $components[] = $members;
            }
        };
        foreach ($nodes as $node) {
            if (! isset($indices[$node])) {
                $visit($node);
            }
        }

        $knots = [];
        foreach ($edges as $from => $list) {
            foreach ($list as $edge) {
                if ($edge['type'] === 'prerequisite' && isset($component[$from], $component[$edge['to']])
                    && $component[$from] === $component[$edge['to']]) {
                    $knots[$component[$from]] = $components[$component[$from]];
                }
            }
        }

        return array_values($knots);
    }

    /**
     * The knot a proposal would tie a course into, or null.
     *
     * @return list<string>|null
     */
    public function loopFor(string $courseId, array $prerequisites, array $corequisites): ?array
    {
        foreach ($this->loops($this->edges($courseId, $prerequisites, $corequisites)) as $knot) {
            if (in_array($courseId, $knot, true)) {
                return $knot;
            }
        }

        return null;
    }

    /** The lowest mark a letter starts at on a scheme, or on the default one when it has none. */
    public function minMarkFor(?GradingScheme $scheme, string $letter): ?float
    {
        $item = $scheme?->items->first(fn (GradingScaleItem $i) => ! $i->is_special && $i->letter === $letter);
        if ($item === null) {
            $item = GradingScheme::default()?->items->first(fn (GradingScaleItem $i) => ! $i->is_special && $i->letter === $letter);
        }

        return $item?->min_mark !== null ? (float) $item->min_mark : null;
    }
}
