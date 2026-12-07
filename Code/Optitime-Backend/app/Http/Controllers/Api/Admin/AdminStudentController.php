<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use App\Models\UserSetting;
use App\Services\AuditLogger;
use App\Services\Identity\PasswordPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminStudentController extends Controller
{
    private const STUDY_STATUSES = ['regular', 'suspended', 'graduated'];

    /** Matches faculties.graduation_hours, which is the degree a student is working towards. */
    private const MAX_COMPLETED_HOURS = 400;

    /** Matches faculties.studying_level: no programme here runs longer than this. */
    private const MAX_YEAR_LEVEL = 10;

    public function index(): JsonResponse
    {
        $rows = Student::query()
            ->with(['user.role'])
            ->orderBy('created_at')
            ->get();

        $rosters = $this->rosterCounts();

        return response()->json(
            $rows->map(fn (Student $student) => $this->toResource($student, $rosters))->values()->all()
        );
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validateStudent($request, null);

        $roleId = Role::query()->where('code', 'student')->value('id');
        abort_if(! $roleId, 500, 'Student role is not configured.');

        $universityNumber = trim((string) ($data['university_number'] ?? ''));
        if ($universityNumber === '') {
            $universityNumber = $this->generateUniqueUniversityNumber();
        }

        $student = DB::transaction(function () use ($data, $roleId, $universityNumber, $request) {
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

            $student = Student::query()->create([
                'user_id' => $user->id,
                'university_number' => $universityNumber,
                'completed_hours' => $data['completed_hours'],
                'year_level' => $data['year_level'],
                'study_status' => $data['study_status'],
            ]);

            AuditLogger::log($request->user(), 'students.create', Student::class, $student->user_id, [
                'email' => $user->email,
                'university_number' => $universityNumber,
            ], $request);

            return $student->load(['user.role']);
        });

        return response()->json($this->toResource($student), 201);
    }

    public function show(string $id): JsonResponse
    {
        $student = Student::query()
            ->with(['user.role'])
            ->where('user_id', $id)
            ->firstOrFail();

        return response()->json($this->toResource($student));
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $student = Student::query()->with(['user.role'])->where('user_id', $id)->firstOrFail();
        $user = $student->user;
        abort_if($user?->role?->code !== 'student', 404);

        $data = $this->validateStudent($request, $student);

        DB::transaction(function () use ($data, $user, $student, $request) {
            $userData = [];
            if (array_key_exists('full_name', $data)) {
                $userData['full_name'] = $data['full_name'];
            }
            if (array_key_exists('email', $data)) {
                $userData['email'] = $data['email'];
            }
            if (! empty($data['password'])) {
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
            foreach (['university_number', 'completed_hours', 'year_level', 'study_status'] as $field) {
                if (array_key_exists($field, $data)) {
                    $profile[$field] = $data[$field];
                }
            }
            if ($profile !== []) {
                $student->update($profile);
            }

            // The password is never written to the trail.
            AuditLogger::log($request->user(), 'students.update', Student::class, $student->user_id, [
                'fields' => array_values(array_diff(array_keys($data), ['password'])),
            ], $request);
        });

        $fresh = $student->fresh()->load(['user.role']);

        return response()->json($this->toResource($fresh));
    }

    /**
     * Deleting a student cascades to schedule_session_students, which is where
     * their marks live. A student who has been graded is never deleted by a
     * click: their record is kept and the account is switched off instead.
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $student = Student::query()->with(['user.role'])->where('user_id', $id)->firstOrFail();
        abort_if($student->user?->role?->code !== 'student', 404);

        $graded = DB::table('schedule_session_students')
            ->where('student_id', $student->user_id)
            ->whereNotNull('grade_entered_at')
            ->count();

        if ($graded > 0) {
            return response()->json([
                'code' => 'has_grades',
                'message' => 'This student has recorded grades and cannot be deleted.',
                'graded_count' => $graded,
                'sessions_count' => (int) DB::table('schedule_session_students')
                    ->where('student_id', $student->user_id)
                    ->count(),
            ], 409);
        }

        $email = $student->user?->email;
        $student->user->delete();
        AuditLogger::log($request->user(), 'students.delete', Student::class, $id, ['email' => $email], $request);

        return response()->json(['deleted' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateStudent(Request $request, ?Student $student): array
    {
        $creating = $student === null;
        $required = $creating ? 'required' : 'sometimes';

        $data = $request->validate([
            'full_name' => $required.'|string|max:150',
            'email' => [$creating ? 'required' : 'sometimes', 'email', 'max:190',
                Rule::unique('users', 'email')->ignore($student?->user_id)],
            // The one password rule (eight characters, a letter and a digit).
            'password' => array_merge([$creating ? 'required' : 'nullable'], array_slice(PasswordPolicy::rules(false), 1)),
            'department_id' => 'nullable|uuid|exists:departments,id',
            'is_active' => 'sometimes|boolean',
            'university_number' => [$creating ? 'nullable' : 'sometimes', 'nullable', 'string', 'max:40',
                Rule::unique('students', 'university_number')->ignore($student?->user_id, 'user_id')],
            'completed_hours' => $required.'|integer|min:0|max:'.self::MAX_COMPLETED_HOURS,
            'year_level' => $required.'|integer|min:1|max:'.self::MAX_YEAR_LEVEL,
            'study_status' => $required.'|string|in:'.implode(',', self::STUDY_STATUSES),
        ]);

        // A student is only ever placed on a timetable through their department,
        // so a regular student without one would silently never be scheduled.
        $status = $data['study_status'] ?? $student?->study_status;
        $department = array_key_exists('department_id', $data)
            ? $data['department_id']
            : ($student?->user?->department_id);
        if ($status === 'regular' && ($department === null || $department === '')) {
            throw ValidationException::withMessages([
                'department_id' => ['A regular student must belong to a department to be scheduled.'],
            ]);
        }

        return $data;
    }

    /**
     * How many sessions each student sits on, and how many carry a mark.
     *
     * @return array<string, array{sessions: int, graded: int, courses: int}>
     */
    private function rosterCounts(?string $studentId = null): array
    {
        $rows = DB::table('schedule_session_students as sss')
            ->leftJoin('schedule_sessions as ss', 'ss.id', '=', 'sss.schedule_session_id')
            ->leftJoin('course_offerings as co', 'co.id', '=', 'ss.course_offering_id')
            ->when($studentId !== null, fn ($query) => $query->where('sss.student_id', $studentId))
            ->get(['sss.student_id', 'sss.grade_entered_at', 'co.course_id']);

        $counts = [];
        $courses = [];
        foreach ($rows as $row) {
            $key = (string) $row->student_id;
            if ($key === '') {
                continue;
            }
            $counts[$key] ??= ['sessions' => 0, 'graded' => 0, 'courses' => 0];
            $counts[$key]['sessions']++;
            if ($row->grade_entered_at !== null) {
                $counts[$key]['graded']++;
            }
            if ($row->course_id !== null) {
                $courses[$key][(string) $row->course_id] = true;
            }
        }
        foreach ($courses as $key => $set) {
            $counts[$key]['courses'] = count($set);
        }

        return $counts;
    }

    private function generateUniqueUniversityNumber(): string
    {
        $year = (int) date('Y');
        for ($i = 0; $i < 20; $i++) {
            $suffix = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
            $candidate = 'UNI-'.$year.$suffix;
            if (! Student::query()->where('university_number', $candidate)->exists()) {
                return $candidate;
            }
        }

        return 'UNI-'.$year.uniqid();
    }

    /**
     * @param  array<string, array{sessions: int, graded: int, courses: int}>|null  $rosters
     * @return array<string, mixed>
     */
    private function toResource(Student $student, ?array $rosters = null): array
    {
        $user = $student->user;
        $rosters ??= $this->rosterCounts($student->user_id);
        $roster = $rosters[(string) $student->user_id] ?? ['sessions' => 0, 'graded' => 0, 'courses' => 0];

        return [
            'id' => $student->user_id,
            'user_id' => $student->user_id,
            'name' => $user->full_name,
            'email' => $user->email,
            'avatar_url' => $user->avatar_url,
            'department_id' => $user->department_id,
            'university_number' => $student->university_number,
            'completed_hours' => (int) $student->completed_hours,
            'year_level' => (int) $student->year_level,
            'study_status' => $student->study_status,
            'is_active' => (bool) $user->is_active,
            'last_login_at' => $user->last_login_at,
            'created_at' => $student->created_at,
            // What they already sit on, and what would be lost with them.
            'sessions_count' => $roster['sessions'],
            'graded_count' => $roster['graded'],
            'courses_count' => $roster['courses'],
        ];
    }
}
