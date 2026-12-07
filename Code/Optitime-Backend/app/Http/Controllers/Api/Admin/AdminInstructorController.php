<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\CourseSectionInstructor;
use App\Models\Instructor;
use App\Models\Role;
use App\Models\ScheduleSession;
use App\Models\Semester;
use App\Models\Specialization;
use App\Models\User;
use App\Models\UserSetting;
use App\Services\AuditLogger;
use App\Services\Identity\PasswordPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AdminInstructorController extends Controller
{
    /** Nobody teaches more than this in a week; it keeps typing slips out. */
    private const MAX_WEEKLY_HOURS = 60;

    public function index(): JsonResponse
    {
        $rows = Instructor::query()
            ->with(['user.role', 'specialization'])
            ->orderBy('created_at')
            ->get();

        $loads = $this->teachingLoads();
        $availability = $this->availabilitySummaries();

        return response()->json(
            $rows->map(fn (Instructor $instructor) => $this->toResource($instructor, $loads, $availability))->values()->all()
        );
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validateInstructor($request, null);

        $roleId = Role::query()->where('code', 'instructor')->value('id');
        abort_if(! $roleId, 500, 'Instructor role is not configured.');

        $instructor = DB::transaction(function () use ($data, $roleId, $request) {
            $user = User::query()->create([
                'role_id' => $roleId,
                'department_id' => $data['department_id'] ?? null,
                'full_name' => $data['full_name'],
                'email' => $data['email'],
                'password_hash' => Hash::make($data['password']),
                'password_updated_at' => now(),
                'is_active' => $data['is_active'] ?? true,
            ]);
            UserSetting::query()->firstOrCreate(['user_id' => $user->id]);

            $row = Instructor::query()->create([
                'user_id' => $user->id,
                'specialization_id' => $data['specialization_id'],
                'min_work_hours_per_week' => $data['min_work_hours_per_week'],
                'max_work_hours_per_week' => $data['max_work_hours_per_week'],
            ]);

            AuditLogger::log($request->user(), 'instructors.create', Instructor::class, $row->id, ['email' => $user->email], $request);

            return $row->load(['user.role', 'specialization']);
        });

        return response()->json($this->toResource($instructor), 201);
    }

    public function show(string $id): JsonResponse
    {
        $instructor = Instructor::query()->with(['user.role', 'specialization'])->findOrFail($id);

        return response()->json($this->toResource($instructor));
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $instructor = Instructor::query()->with('user.role')->findOrFail($id);
        $user = $instructor->user;
        abort_if($user->role?->code !== 'instructor', 404);

        $data = $this->validateInstructor($request, $instructor);

        DB::transaction(function () use ($data, $user, $instructor, $request) {
            $userData = [];
            foreach (['full_name', 'email'] as $field) {
                if (isset($data[$field])) {
                    $userData[$field] = $data[$field];
                }
            }
            if (isset($data['password'])) {
                $userData['password_hash'] = Hash::make($data['password']);
                $userData['password_updated_at'] = now();
            }
            if (array_key_exists('department_id', $data)) {
                $userData['department_id'] = $data['department_id'];
            }
            if (array_key_exists('is_active', $data)) {
                $userData['is_active'] = $data['is_active'];
            }
            if ($userData !== []) {
                $user->update($userData);
            }

            $profile = [];
            foreach (['specialization_id', 'min_work_hours_per_week', 'max_work_hours_per_week'] as $field) {
                if (isset($data[$field])) {
                    $profile[$field] = $data[$field];
                }
            }
            if ($profile !== []) {
                $instructor->update($profile);
            }

            AuditLogger::log($request->user(), 'instructors.update', Instructor::class, $instructor->id, array_diff_key($data, ['password' => null]), $request);
        });

        return response()->json($this->toResource($instructor->fresh()->load(['user.role', 'specialization'])));
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $instructor = Instructor::query()->with('user.role')->findOrFail($id);
        abort_if($instructor->user?->role?->code !== 'instructor', 404);

        // Deleting the account would take the section assignments and every
        // lecture of theirs on the timetable with it.
        $assignmentIds = CourseSectionInstructor::query()->where('instructor_id', $instructor->id)->pluck('id');
        if ($assignmentIds->isNotEmpty()) {
            return response()->json([
                'message' => 'This instructor still teaches sections.',
                'code' => 'has_dependents',
                'sections_count' => $assignmentIds->count(),
                'sessions_count' => ScheduleSession::query()->whereIn('section_instructor_id', $assignmentIds)->count(),
            ], 422);
        }

        $userId = $instructor->user_id;
        DB::transaction(fn () => $instructor->user->delete());
        AuditLogger::log($request->user(), 'instructors.delete', Instructor::class, $id, ['user_id' => $userId], $request);

        return response()->json(['deleted' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateInstructor(Request $request, ?Instructor $instructor): array
    {
        $editing = $instructor !== null;
        $sometimes = $editing ? 'sometimes|' : 'required|';

        $data = $request->validate([
            'full_name' => $sometimes.'string|max:150',
            'email' => $sometimes.'email|max:190|unique:users,email'.($editing ? ','.$instructor->user_id : ''),
            // The one password rule (eight characters, a letter and a digit).
            'password' => array_merge([$editing ? 'sometimes' : 'required'], array_slice(PasswordPolicy::rules(false), 1)),
            'department_id' => 'nullable|uuid|exists:departments,id',
            'is_active' => 'sometimes|boolean',
            'specialization_id' => $sometimes.'uuid|exists:specializations,id',
            'min_work_hours_per_week' => $sometimes.'integer|min:0|max:'.self::MAX_WEEKLY_HOURS,
            'max_work_hours_per_week' => $sometimes.'integer|min:1|max:'.self::MAX_WEEKLY_HOURS,
        ]);

        // A switched-off specialization is one the screens no longer offer; it
        // was still accepted here, which put new staff under a retired heading.
        if (array_key_exists('specialization_id', $data)) {
            $unchanged = $instructor !== null
                && (string) $instructor->specialization_id === (string) $data['specialization_id'];
            $active = (bool) Specialization::query()->whereKey($data['specialization_id'])->value('is_active');
            if (! $unchanged && ! $active) {
                throw ValidationException::withMessages([
                    'specialization_id' => ['This specialization is switched off.'],
                ]);
            }
        }

        $min = $data['min_work_hours_per_week'] ?? $instructor?->min_work_hours_per_week ?? 0;
        $max = $data['max_work_hours_per_week'] ?? $instructor?->max_work_hours_per_week ?? 0;
        if ((int) $min > (int) $max) {
            // A field error, so the form can point at the box that is wrong.
            throw ValidationException::withMessages([
                'max_work_hours_per_week' => ['The maximum weekly hours must be at least the minimum.'],
            ]);
        }

        return $data;
    }

    /**
     * What each instructor is already booked to teach this semester, counted in
     * the hours a week every section they hold carries. Hours, not lectures:
     * a three-hour course is one three-hour lecture or three of an hour, and
     * either way it costs them three hours of the week.
     *
     * @return array<string, array{sections:int, planned_sections:int, hours:int}>
     */
    private function teachingLoads(?string $instructorId = null): array
    {
        $semesterId = Semester::query()->where('is_active', true)->value('id');

        $rows = DB::table('course_section_instructors as csi')
            ->join('course_sections as cs', 'cs.id', '=', 'csi.section_id')
            ->join('courses as c', 'c.id', '=', 'cs.course_id')
            ->leftJoin('course_offerings as co', function ($join) use ($semesterId) {
                $join->on('co.course_id', '=', 'c.id')
                    ->where('co.semester_id', '=', $semesterId)
                    ->where('co.is_active', '=', true);
            })
            ->when($instructorId !== null, fn ($query) => $query->where('csi.instructor_id', $instructorId))
            ->select([
                'csi.instructor_id',
                'cs.section_type',
                'c.required_hours',
                'c.room_consumed_hours',
                'c.lab_consumed_hours',
                DB::raw('co.id as offering_id'),
            ])
            ->get();

        $loads = [];
        foreach ($rows as $row) {
            $key = (string) $row->instructor_id;
            $loads[$key] ??= ['sections' => 0, 'planned_sections' => 0, 'hours' => 0];
            $loads[$key]['sections']++;

            // Only courses actually offered this semester reach the timetable.
            if ($row->offering_id === null) {
                continue;
            }
            $raw = $row->section_type === 'lab'
                ? ($row->lab_consumed_hours ?? $row->required_hours)
                : ($row->room_consumed_hours ?? $row->required_hours);
            $loads[$key]['planned_sections']++;
            $loads[$key]['hours'] += max(1, (int) $raw);
        }

        return $loads;
    }

    /**
     * The hours each instructor has marked on their availability grid. No grid
     * at all means no restriction, which the page says in so many words.
     *
     * @return array<string, array{has_profile:bool, unavailable_minutes:int, preferred_minutes:int}>
     */
    private function availabilitySummaries(?string $instructorId = null): array
    {
        $profiles = DB::table('instructor_availability_profiles')
            ->when($instructorId !== null, fn ($query) => $query->where('instructor_id', $instructorId))
            ->pluck('id', 'instructor_id');

        $summaries = [];
        foreach ($profiles as $instructor => $profileId) {
            $summaries[(string) $instructor] = ['has_profile' => true, 'unavailable_minutes' => 0, 'preferred_minutes' => 0];
        }
        if ($profiles->isEmpty()) {
            return $summaries;
        }

        $cells = DB::table('instructor_availability_cells')
            ->whereIn('availability_profile_id', $profiles->values())
            ->select(['availability_profile_id', 'status', 'start_time', 'end_time'])
            ->get();

        $byProfile = $profiles->flip();
        foreach ($cells as $cell) {
            $instructor = (string) ($byProfile[$cell->availability_profile_id] ?? '');
            if ($instructor === '') {
                continue;
            }
            $minutes = $this->minutesBetween((string) $cell->start_time, (string) $cell->end_time);
            $bucket = strtolower(trim((string) $cell->status)) === 'unavailable' ? 'unavailable_minutes' : 'preferred_minutes';
            $summaries[$instructor][$bucket] += $minutes;
        }

        return $summaries;
    }

    private function minutesBetween(string $start, string $end): int
    {
        $toMinutes = static function (string $time): int {
            [$hours, $minutes] = array_pad(array_map('intval', explode(':', substr($time, 0, 5))), 2, 0);

            return $hours * 60 + $minutes;
        };

        return max(0, $toMinutes($end) - $toMinutes($start));
    }

    /**
     * @param  array<string, mixed>|null  $loads
     * @param  array<string, mixed>|null  $availability
     * @return array<string, mixed>
     */
    private function toResource(Instructor $instructor, ?array $loads = null, ?array $availability = null): array
    {
        $user = $instructor->user;
        $loads ??= $this->teachingLoads($instructor->id);
        $availability ??= $this->availabilitySummaries($instructor->id);

        $load = $loads[(string) $instructor->id] ?? ['sections' => 0, 'planned_sections' => 0, 'hours' => 0];
        $grid = $availability[(string) $instructor->id] ?? ['has_profile' => false, 'unavailable_minutes' => 0, 'preferred_minutes' => 0];

        return [
            'id' => $instructor->id,
            'user_id' => $user->id,
            'name' => $user->full_name,
            'email' => $user->email,
            'avatar_url' => $user->avatar_url,
            'department_id' => $user->department_id,
            'specialization_id' => $instructor->specialization_id,
            'specialization' => $instructor->specialization ? [
                'id' => $instructor->specialization->id,
                'code' => $instructor->specialization->code,
                'name_ar' => $instructor->specialization->name_ar,
                'name_en' => $instructor->specialization->name_en,
            ] : null,
            'min_work_hours_per_week' => $instructor->min_work_hours_per_week,
            'max_work_hours_per_week' => $instructor->max_work_hours_per_week,
            'is_active' => $user->is_active,
            'last_login_at' => $user->last_login_at,
            'created_at' => $instructor->created_at,
            // What they already hold, and what it will cost in the timetable.
            'sections_count' => $load['sections'],
            'planned_sections_count' => $load['planned_sections'],
            // Their week costs what the courses carry, not what a standard
            // lecture used to last.
            'planned_weekly_minutes' => $load['hours'] * 60,
            'availability' => [
                'has_profile' => (bool) ($grid['has_profile'] ?? false),
                'unavailable_minutes' => (int) ($grid['unavailable_minutes'] ?? 0),
                'preferred_minutes' => (int) ($grid['preferred_minutes'] ?? 0),
            ],
        ];
    }
}
