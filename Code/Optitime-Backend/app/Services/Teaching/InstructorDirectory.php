<?php

namespace App\Services\Teaching;

use App\Models\Specialization;
use App\Models\User;
use App\Support\Access\Reach;
use App\Support\Organization\Colleges;
use App\Support\People\PersonDetails;
use App\Support\Teaching\AvailabilityTerms;
use App\Support\Teaching\AvailabilityTotals;
use App\Support\Teaching\TeachingLoads;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The teachers as the screens list them: the person, their agreed hours, their
 * teaching profile at a glance, what they teach this term, and whether their
 * week for the term being collected is in.
 */
final class InstructorDirectory
{
    /**
     * The teachers' page in one answer: the teachers in reach, the colleges
     * and departments they are filed under, every specialization, and the
     * term whose weeks are being collected.
     *
     * @return array<string, mixed>
     */
    public function register(User $viewer): array
    {
        $reach = Reach::departmentIds($viewer, 'instructors.view');
        $teachers = $this->all($reach);
        // What their own record lacks is said to whoever reads the accounts.
        if ($viewer->canPermission('users.view')) {
            $own = PersonDetails::missingOfMany(array_map(fn (array $one) => (string) $one['user_id'], $teachers));
            $teachers = array_map(fn (array $one) => ['missing' => [...$one['missing'], ...($own[(string) $one['user_id']] ?? [])]] + $one, $teachers);
        }

        return [
            'faculties' => Colleges::within($reach)->all(),
            'specializations' => Specialization::query()->orderBy('code')->get(['id', 'code', 'name_ar', 'name_en', 'is_active'])->all(),
            // What "their week is in" is said of.
            'term' => AvailabilityTerms::target()?->only(['id', 'code', 'name_ar', 'name_en']),
            'teachers' => $teachers,
        ];
    }

    /**
     * @param  list<string>|null  $departmentIds  only their departments' teachers; null for every one
     * @return list<array<string, mixed>>
     */
    public function all(?array $departmentIds = null): array
    {
        return $this->read(null, $departmentIds);
    }

    /** @return array<string, mixed> */
    public function one(string $id): array
    {
        return $this->read($id, null)[0];
    }

    /**
     * @param  list<string>|null  $departmentIds
     * @return list<array<string, mixed>>
     */
    private function read(?string $id, ?array $departmentIds): array
    {
        $term = AvailabilityTerms::target();
        $weeks = $term === null ? [] : AvailabilityTotals::of($term->id, $id);
        $loads = TeachingLoads::of($id);
        $qualified = DB::table('instructor_qualified_courses')
            ->when($id !== null, fn (Builder $query) => $query->where('instructor_id', $id))
            ->groupBy('instructor_id')->selectRaw('instructor_id, count(*) as courses')->pluck('courses', 'instructor_id');
        // Each teacher's degrees are a list on their own row; one with none is not here.
        $degrees = DB::table('instructors')->whereNotNull('degrees')
            ->when($id !== null, fn (Builder $query) => $query->where('id', $id))
            ->pluck('degrees', 'id')
            ->map(fn (string $list) => count(json_decode($list, true) ?: []))
            ->filter();

        return DB::table('instructors as teacher')
            ->join('users as person', 'person.id', '=', 'teacher.user_id')
            ->when($id !== null, fn (Builder $query) => $query->where('teacher.id', $id))
            ->when($departmentIds !== null, fn (Builder $query) => $query->whereIn('person.department_id', $departmentIds))
            ->orderBy('teacher.created_at')->orderBy('teacher.id')
            ->get([
                'teacher.id', 'teacher.user_id', 'person.full_name as name', 'person.email', 'person.employee_number', 'person.avatar_url',
                'person.department_id', 'teacher.specialization_id', 'teacher.min_work_hours_per_week', 'teacher.max_work_hours_per_week',
                'teacher.academic_rank', 'teacher.highest_degree', 'teacher.is_part_time', 'teacher.can_proctor', 'teacher.office_location',
                'person.is_active',
            ])
            ->map(function (object $teacher) use ($weeks, $loads, $qualified, $degrees) {
                $week = $weeks[$teacher->id] ?? null;
                $load = $loads[$teacher->id] ?? ['sections' => 0, 'planned_sections' => 0, 'hours' => 0];

                return [
                    'is_part_time' => (bool) $teacher->is_part_time,
                    'can_proctor' => (bool) $teacher->can_proctor,
                    'is_active' => (bool) $teacher->is_active,
                ] + (array) $teacher + [
                    'qualified_courses_count' => $qualified[$teacher->id] ?? 0,
                    'degrees_count' => (int) ($degrees[$teacher->id] ?? 0),
                    // What their teaching record still lacks.
                    'missing' => array_keys(array_filter([
                        'academic_rank' => $teacher->academic_rank === null,
                        'specialization' => $teacher->specialization_id === null,
                        'degrees' => ! isset($degrees[$teacher->id]),
                    ])),
                    'sections_count' => $load['sections'],
                    'planned_sections_count' => $load['planned_sections'],
                    // Hours, not lectures: a three-hour course costs three hours of the week however it is cut.
                    'planned_weekly_minutes' => $load['hours'] * 60,
                    // No week at all means no restriction, which the page says in so many words.
                    'availability' => [
                        'status' => $week['status'] ?? 'none',
                        'unavailable_minutes' => $week['closed'] ?? 0,
                        'preferred_minutes' => $week['preferred'] ?? 0,
                    ],
                ];
            })
            ->all();
    }
}
