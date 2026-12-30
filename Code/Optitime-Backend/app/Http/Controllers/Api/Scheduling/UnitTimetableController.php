<?php

namespace App\Http\Controllers\Api\Scheduling;

use App\Http\Controllers\Controller;
use App\Models\SemesterSchedulePlan;
use App\Scheduling\TimeUtil;
use App\Services\ScheduleSettingAdminSerializer;
use App\Services\WeeklyScheduleSemesterResolver;
use App\Support\Access\Reach;
use App\Support\Access\UnitChoice;
use App\Support\Scheduling\TimetableInForce;
use App\Support\Scheduling\WeekLectures;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The published week of one faculty or one department, to read (plan:
 * cohort timetables; here for the people who lead a faculty or department).
 *
 * `GET /timetables/unit?faculty_id=` or `?department_id=`. A dean reaches their
 * faculty and its departments, a head their department; someone whose view
 * reaches everything may pick any, or the whole institution when neither is
 * given. Only the published timetable is shown: drafts are the coordinator's
 * working copies.
 *
 * The lectures come as every weekly screen reads them (WeekLectures), with what
 * this page reads the week by (Phase 6, step 10): the course's year, so a
 * department's years each have their week; the teacher's department and most
 * hours a week; the room's seats and building.
 */
class UnitTimetableController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'faculty_id' => ['nullable', 'uuid', 'exists:faculties,id'],
            'department_id' => ['nullable', 'uuid', 'exists:departments,id'],
            'semester_id' => ['nullable', 'uuid', 'exists:semesters,id'],
        ]);

        $units = UnitChoice::reachable($user, 'schedules.view');
        $global = Reach::isGlobal($user, 'schedules.view');
        $unit = UnitChoice::chosen($data, $units, $global);
        UnitChoice::assertCovers($user, 'schedules.view', $unit);

        $semesterId = WeeklyScheduleSemesterResolver::resolveSemesterId($request);
        $board = ScheduleSettingAdminSerializer::toWeeklyBoardContext();
        unset($board['settings_id']);

        $base = [
            'semester' => WeeklyScheduleSemesterResolver::semesterPayload($semesterId),
            'board' => $board,
            'units' => $units,
            'unit' => $unit,
            // Whether the whole institution may be chosen.
            'global' => $global,
        ];

        if ($semesterId === null) {
            return $this->answer($base, 'no_semester');
        }

        // Every version in force for the term, one for each scope: the whole
        // institution, or a faculty (Phase 6, step 5). The newest names it.
        $planIds = TimetableInForce::planIds((string) $semesterId);
        $plan = $planIds === [] ? null : SemesterSchedulePlan::query()->find($planIds[0]);
        if (! $plan) {
            return $this->answer($base, 'not_published');
        }

        // The whole institution (null) for someone whose view reaches it; nothing when nothing is reached.
        $departmentIds = UnitChoice::departmentIds($unit);

        $week = WeekLectures::of($planIds, $departmentIds);

        return $this->answer($base, $week['lectures'] === [] ? 'empty' : 'published', $week, [
            'id' => (string) $plan->id,
            'status' => (string) $plan->status,
            'generated_at' => $plan->generated_at?->toIso8601String(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>|null  $week
     * @param  array<string, mixed>|null  $schedule
     */
    private function answer(array $base, string $state, ?array $week = null, ?array $schedule = null): JsonResponse
    {
        $week ??= WeekLectures::of([]);

        return response()->json($base + ['state' => $state, 'schedule' => $schedule, 'totals' => $this->totals($week['lectures'])] + $week);
    }

    /**
     * @param  list<array<string, mixed>>  $lectures
     * @return array<string, int|float>
     */
    private function totals(array $lectures): array
    {
        $minutes = 0;
        foreach ($lectures as $lecture) {
            $minutes += TimeUtil::toMinutes($lecture['end']) - TimeUtil::toMinutes($lecture['start']);
        }

        return [
            'lectures' => count($lectures),
            'courses' => count(array_unique(array_column($lectures, 'course_id'))),
            'teachers' => count(array_unique(array_column($lectures, 'teacher_id'))),
            'rooms' => count(array_unique(array_filter(array_column($lectures, 'room_id')))),
            'hours' => round($minutes / 60, 1),
        ];
    }
}
