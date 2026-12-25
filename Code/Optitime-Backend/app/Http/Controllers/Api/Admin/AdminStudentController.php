<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\FinalGrade;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use App\Models\UserSetting;
use App\Services\AuditLogger;
use App\Services\Identity\PasswordPolicy;
use App\Support\Organization\ProgramPlacement;
use App\Support\Scheduling\Seats;
use App\Support\Students\StudentDetails;
use App\Support\Students\StudentDirectory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminStudentController extends Controller
{
    public const STUDY_STATUSES = ['regular', 'suspended', 'graduated'];

    /** Matches programs.total_credit_hours: no degree here takes more. */
    public const MAX_COMPLETED_HOURS = 400;

    /** Matches the most years a programme counts (Program::MAX_LEVELS). */
    public const MAX_YEAR_LEVEL = 12;

    /** A page of the student body, found and narrowed as the request says, with the whole of it in figures. */
    public function index(Request $request): JsonResponse
    {
        return response()->json(StudentDirectory::page($request->validate(StudentDirectory::rules()), function (Collection $students) {
            $rosters = $this->rosterCounts($students->modelKeys());

            return $students->map(fn (Student $student) => $this->toResource($student, $rosters));
        }));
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
                'name_en' => $data['name_en'] ?? null,
                'phone' => $data['phone'] ?? null,
                'email' => $data['email'],
                'password_hash' => Hash::make($data['password']),
                'password_updated_at' => now(),
                'is_active' => $data['is_active'] ?? true,
            ]);
            UserSetting::query()->firstOrCreate(['user_id' => $user->id]);

            $student = new Student([
                'user_id' => $user->id,
                'program_id' => $data['program_id'] ?? null,
                'university_number' => $universityNumber,
                'completed_hours' => $data['completed_hours'],
                'year_level' => $data['year_level'],
                'study_status' => $data['study_status'],
            ]);
            StudentDetails::fill($student, $data);
            $student->save();

            AuditLogger::log($request->user(), 'students.create', Student::class, $student->user_id, [
                'email' => $user->email,
                'university_number' => $universityNumber,
            ], $request);

            return $student->load(['user.role', 'program']);
        });

        return response()->json($this->toResource($student, full: true), 201);
    }

    /** One student with their whole record, for their panel. */
    public function show(string $id): JsonResponse
    {
        $student = Student::query()
            ->with(['user.role', 'program'])
            ->where('user_id', $id)
            ->firstOrFail();

        return response()->json($this->toResource($student, full: true));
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
            foreach (['name_en', 'phone'] as $field) {
                if (array_key_exists($field, $data)) {
                    $userData[$field] = $data[$field];
                }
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
            foreach (['program_id', 'university_number', 'completed_hours', 'year_level', 'study_status'] as $field) {
                if (array_key_exists($field, $data)) {
                    $profile[$field] = $data[$field];
                }
            }
            $student->fill($profile);
            StudentDetails::fill($student, $data);
            if ($student->isDirty()) {
                $student->save();
            }

            // Which fields changed, never what they hold: no password, and no
            // identity document, reaches the trail.
            AuditLogger::log($request->user(), 'students.update', Student::class, $student->user_id, [
                'fields' => array_values(array_diff(array_keys($data), ['password', 'id_document_clear'])),
            ], $request);
        });

        $fresh = $student->fresh()->load(['user.role', 'program']);

        return response()->json($this->toResource($fresh, full: true));
    }

    /**
     * Deleting a student takes their subjects and their grades with them
     * (`enrollments`, `final_grades`). A student who has been graded is never
     * deleted by a click: their record is kept and the account is switched off
     * instead.
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $student = Student::query()->with(['user.role'])->where('user_id', $id)->firstOrFail();
        abort_if($student->user?->role?->code !== 'student', 404);

        // A grade in any subject, even one still part-way, keeps the record.
        $graded = FinalGrade::query()->held()->where('student_id', $student->user_id)->count();

        if ($graded > 0) {
            return response()->json([
                'code' => 'has_grades',
                'message' => 'This student has recorded grades and cannot be deleted.',
                'graded_count' => $graded,
                'sessions_count' => Seats::join(DB::table('schedule_sessions as lecture'), byStudent: true)
                    ->where('seat.student_id', $student->user_id)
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

        $request->merge(StudentDetails::tidy($request->only([
            ...StudentDetails::FIELDS, 'id_document_type', 'id_document_number', 'id_document_clear', 'name_en', 'phone',
        ])));

        $data = $request->validate([
            'full_name' => $required.'|string|max:150',
            'name_en' => 'sometimes|nullable|string|max:150',
            'phone' => ['sometimes', 'nullable', 'string', 'regex:'.StudentDetails::PHONE],
            'email' => [$creating ? 'required' : 'sometimes', 'email', 'max:190',
                Rule::unique('users', 'email')->ignore($student?->user_id)],
            // The one password rule (eight characters, a letter and a digit).
            'password' => array_merge([$creating ? 'required' : 'nullable'], array_slice(PasswordPolicy::rules(false), 1)),
            'department_id' => 'nullable|uuid|exists:departments,id',
            // Checked against the department below (ProgramPlacement).
            'program_id' => 'sometimes|nullable|uuid',
            'is_active' => 'sometimes|boolean',
            'university_number' => [$creating ? 'nullable' : 'sometimes', 'nullable', 'string', 'max:40',
                Rule::unique('students', 'university_number')->ignore($student?->user_id, 'user_id'),
                // Typed into the same sign-in box as an employee's number.
                Rule::unique('users', 'employee_number')],
            'completed_hours' => $required.'|integer|min:0|max:'.self::MAX_COMPLETED_HOURS,
            // Left out when creating, it is read from the hours and the programme.
            'year_level' => ($creating ? 'nullable' : 'sometimes').'|integer|min:1|max:'.self::MAX_YEAR_LEVEL,
            'study_status' => $required.'|string|in:'.implode(',', self::STUDY_STATUSES),
            ...StudentDetails::rules(),
        ]);

        // What one field's rule cannot see, each as a word the screen translates.
        $problems = StudentDetails::problems($data, $student);
        if ($problems !== []) {
            throw ValidationException::withMessages(array_map(fn (string $code) => [$code], $problems));
        }

        $placement = ProgramPlacement::resolve(
            $student,
            array_key_exists('department_id', $data),
            $data['department_id'] ?? null,
            array_key_exists('program_id', $data),
            $data['program_id'] ?? null,
        );
        if ($placement['error'] !== null) {
            // The reason as a word the screen translates, never shown as it is.
            throw ValidationException::withMessages(['program_id' => [$placement['error']]]);
        }
        unset($data['program_id']);
        if ($creating || $placement['department_id'] !== $student?->user?->department_id) {
            $data['department_id'] = $placement['department_id'];
        }
        $program = $placement['program'];
        if ($creating || $program?->id !== $student?->program_id) {
            $data['program_id'] = $program?->id;
        }
        if ($creating && ($data['year_level'] ?? null) === null) {
            $data['year_level'] = $program ? $program->levelFor((int) ($data['completed_hours'] ?? 0)) : 1;
        }
        // No further than the years the programme counts.
        $levels = $program ? count($program->level_thresholds ?? []) : 0;
        $year = $data['year_level'] ?? $student?->year_level;
        if ($levels > 0 && $year !== null && (int) $year > $levels
            && (array_key_exists('year_level', $data) || array_key_exists('program_id', $data))) {
            throw ValidationException::withMessages([
                'year_level' => ['The programme counts '.$levels.' years.'],
            ]);
        }

        // A student is only ever placed on a timetable through their department,
        // so a regular student without one would silently never be scheduled.
        $status = $data['study_status'] ?? $student?->study_status;
        $department = $placement['department_id'];
        if ($status === 'regular' && ($department === null || $department === '')) {
            throw ValidationException::withMessages([
                'department_id' => ['A regular student must belong to a department to be scheduled.'],
            ]);
        }

        return $data;
    }

    /**
     * The lectures some students hold a seat in, in any timetable (all of
     * them go with a deleted student), the subjects those are of, and the
     * subjects they have been graded in, each once.
     *
     * @param  list<string>  $ids
     * @return array<string, array{sessions: int, graded: int, courses: int}>
     */
    private function rosterCounts(array $ids): array
    {
        $seats = Seats::join(DB::table('schedule_sessions as lecture'), byStudent: true)
            ->leftJoin('course_offerings as offering', 'offering.id', '=', 'lecture.course_offering_id')
            ->whereIn('seat.student_id', $ids)
            ->groupBy('seat.student_id')
            ->selectRaw('seat.student_id, count(*) as sessions, count(distinct offering.course_id) as courses')
            ->get()
            ->keyBy('student_id');
        $graded = FinalGrade::query()
            ->whereIn('student_id', $ids)
            ->whereNotNull('graded_at')
            ->groupBy('student_id')
            ->selectRaw('student_id, count(*) as graded')
            ->pluck('graded', 'student_id');

        return array_combine($ids, array_map(fn (string $id) => [
            'sessions' => (int) ($seats->get($id)?->sessions ?? 0),
            'graded' => (int) $graded->get($id, 0),
            'courses' => (int) ($seats->get($id)?->courses ?? 0),
        ], $ids));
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
     * A student as the screen reads them. The list carries the summary of their
     * own record (what it filters and marks by); one student's panel, and the
     * answer to a save, the whole of it.
     *
     * @param  array<string, array{sessions: int, graded: int, courses: int}>|null  $rosters
     * @return array<string, mixed>
     */
    private function toResource(Student $student, ?array $rosters = null, bool $full = false): array
    {
        $user = $student->user;
        $program = $student->program;
        $id = (string) $student->user_id;
        $roster = ($rosters ?? $this->rosterCounts([$id]))[$id];

        return [
            'id' => $student->user_id,
            'user_id' => $student->user_id,
            'name' => $user->full_name,
            'name_en' => $user->name_en,
            'phone' => $user->phone,
            'email' => $user->email,
            'avatar_url' => $user->avatar_url,
            'department_id' => $user->department_id,
            'university_number' => $student->university_number,
            'completed_hours' => (int) $student->completed_hours,
            'year_level' => (int) $student->year_level,
            'program_id' => $student->program_id,
            'program' => $program ? [
                'id' => $program->id,
                'code' => $program->code,
                'name_ar' => $program->name_ar,
                'name_en' => $program->name_en,
                'degree_level' => $program->degree_level,
                'total_credit_hours' => (int) $program->total_credit_hours,
                'duration_semesters' => (int) $program->duration_semesters,
                'level_thresholds' => array_map('intval', $program->level_thresholds ?? []),
                'is_active' => (bool) $program->is_active,
            ] : null,
            // The year the hours put them in, which the screen can offer.
            'expected_level' => $program?->levelFor((int) $student->completed_hours),
            'study_status' => $student->study_status,
            'is_active' => (bool) $user->is_active,
            'last_login_at' => $user->last_login_at,
            'created_at' => $student->created_at,
            // What they already sit on, and what would be lost with them.
            'sessions_count' => $roster['sessions'],
            'graded_count' => $roster['graded'],
            'courses_count' => $roster['courses'],
            'details' => StudentDetails::present($student, $full),
        ];
    }
}
