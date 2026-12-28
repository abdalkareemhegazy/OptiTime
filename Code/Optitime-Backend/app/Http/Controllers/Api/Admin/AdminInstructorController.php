<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\CourseSectionInstructor;
use App\Models\Instructor;
use App\Models\Role;
use App\Models\ScheduleSession;
use App\Models\Specialization;
use App\Models\User;
use App\Models\UserSetting;
use App\Services\AuditLogger;
use App\Services\Identity\PasswordPolicy;
use App\Services\Teaching\InstructorDirectory;
use App\Services\Teaching\TeachingProfiles;
use App\Support\Access\Reach;
use App\Support\Identity\EmployeeNumbers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AdminInstructorController extends Controller
{
    /** Nobody teaches more than this in a week; it keeps typing slips out. */
    private const MAX_WEEKLY_HOURS = 60;

    public function __construct(private readonly InstructorDirectory $directory) {}

    public function index(Request $request): JsonResponse
    {
        // A dean or head sees the teachers of their own faculty or department.
        return response()->json($this->directory->all(Reach::departmentIds($request->user(), 'instructors.view')));
    }

    /** `GET /admin/instructors/register`: the teachers' page in one answer, with what their profiles may hold. */
    public function register(Request $request, TeachingProfiles $profiles): JsonResponse
    {
        return response()->json($this->directory->register($request->user()) + ['options' => $profiles->options()]);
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
                // Left out, the next number is issued as the account is made.
                'employee_number' => $data['employee_number'] ?? null,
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

            return $row;
        });

        return response()->json($this->directory->one($instructor->id), 201);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        Reach::assertCovers($request->user(), 'instructors.view', Instructor::query()->with('user')->findOrFail($id)->user?->department_id);

        return response()->json($this->directory->one($id));
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $instructor = Instructor::query()->with('user.role')->findOrFail($id);
        $user = $instructor->user;
        abort_if($user->role?->code !== 'instructor', 404);

        $data = $this->validateInstructor($request, $instructor);

        DB::transaction(function () use ($data, $user, $instructor, $request) {
            $userData = [];
            foreach (['full_name', 'email', 'employee_number'] as $field) {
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

        return response()->json($this->directory->one($id));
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

        if ($request->has('employee_number')) {
            $request->merge(['employee_number' => EmployeeNumbers::normalize($request->input('employee_number'))]);
        }

        $data = $request->validate([
            'full_name' => $sometimes.'string|max:150',
            // What the teacher signs in with besides the e-mail; issued when left out.
            'employee_number' => ['sometimes', ...EmployeeNumbers::rules($instructor?->user_id)],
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
}
