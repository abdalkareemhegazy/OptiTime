<?php

namespace Tests\Feature\Identity;

use App\Models\Instructor;
use App\Models\Specialization;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Every staff account — a teacher or any other employee — has an employee
 * number to sign in with, as a student has a university number.
 */
class EmployeeNumberTest extends TestCase
{
    use IdentityTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpIdentityWorld();
    }

    private function adminToken(): string
    {
        $admin = $this->makeUser('admin', ['email' => 'root@example.edu']);
        $token = $this->signIn($admin->email)->json('token');
        $this->bearer($token)->postJson('/api/auth/step-up', ['password' => self::PASSWORD])->assertOk();

        return $token;
    }

    public function test_a_new_staff_account_gets_the_next_number_and_a_student_none(): void
    {
        $first = $this->makeUser('coordinator');
        $second = $this->makeUser('librarian');
        $this->assertMatchesRegularExpression('/^EMP-\d{6}$/', $first->employee_number);
        $this->assertSame(
            (int) substr($first->employee_number, 4) + 1,
            (int) substr($second->employee_number, 4),
        );

        // A student account is known as one from its role, before anything else says so.
        $student = $this->makeUser('student');
        $this->assertNull($student->employee_number);
        $this->assertSame('student', $student->user_type);
    }

    public function test_staff_sign_in_with_their_number_in_any_case(): void
    {
        $teacher = $this->makeUser('instructor');

        $this->signIn($teacher->employee_number)->assertOk()->assertJsonPath('user.id', $teacher->id);
        $this->signIn(strtolower($teacher->employee_number))->assertOk();
        $this->signIn('EMP-999999')->assertStatus(401);
    }

    public function test_a_number_can_be_given_by_hand_but_not_one_somebody_signs_in_with(): void
    {
        $token = $this->adminToken();
        $clerk = $this->makeUser('employee');
        $other = $this->makeUser('employee', ['username' => 'fin-7']);

        $this->bearer($token)->putJson('/api/admin/users/'.$clerk->id, ['employee_number' => 'hr 100'])
            ->assertOk()->assertJsonPath('employee_number', 'HR100');
        $this->signIn('hr100')->assertOk()->assertJsonPath('user.id', $clerk->id);

        // Another's number, another's username, a student's university number.
        $this->bearer($token)->putJson('/api/admin/users/'.$other->id, ['employee_number' => 'HR100'])
            ->assertUnprocessable()->assertJsonValidationErrors('employee_number');
        $this->bearer($token)->putJson('/api/admin/users/'.$clerk->id, ['employee_number' => 'FIN-7'])
            ->assertUnprocessable()->assertJsonValidationErrors('employee_number');
        $student = $this->makeUser('student');
        Student::query()->create(['user_id' => $student->id, 'university_number' => 'UNI-20260001', 'year_level' => 1]);
        $this->bearer($token)->putJson('/api/admin/users/'.$clerk->id, ['employee_number' => 'UNI-20260001'])
            ->assertUnprocessable()->assertJsonValidationErrors('employee_number');
        // And the other way: a username may not read like an employee number.
        $this->bearer($token)->putJson('/api/admin/users/'.$other->id, ['username' => $clerk->fresh()->employee_number])
            ->assertUnprocessable()->assertJsonValidationErrors('username');

        // Only staff have one.
        $this->bearer($token)->putJson('/api/admin/users/'.$student->id, ['employee_number' => 'ST-1'])
            ->assertUnprocessable()->assertJsonValidationErrors('employee_number');
    }

    public function test_the_teachers_screen_issues_the_number_and_shows_it(): void
    {
        $token = $this->adminToken();
        $specialization = Specialization::query()->create(['code' => 'AI', 'name_ar' => 'ذكاء', 'name_en' => 'AI', 'is_active' => true]);

        $response = $this->bearer($token)->postJson('/api/admin/instructors', [
            'full_name' => 'د. خالد يوسف',
            'email' => 'khaled@example.edu',
            'password' => 'a-good-password-1',
            'department_id' => $this->department->id,
            'specialization_id' => $specialization->id,
            'min_work_hours_per_week' => 6,
            'max_work_hours_per_week' => 12,
        ])->assertCreated();
        $number = $response->json('employee_number');
        $this->assertMatchesRegularExpression('/^EMP-\d{6}$/', (string) $number);

        $row = collect($this->bearer($token)->getJson('/api/admin/instructors')->assertOk()->json())
            ->firstWhere('email', 'khaled@example.edu');
        $this->assertSame($number, $row['employee_number']);

        $instructor = Instructor::query()->where('user_id', $response->json('user_id'))->firstOrFail();
        $this->bearer($token)->putJson('/api/admin/instructors/'.$instructor->id, ['employee_number' => 't-42'])
            ->assertOk()->assertJsonPath('employee_number', 'T-42');
    }

    public function test_the_migration_numbers_existing_staff_in_order_and_the_sequence_carries_on(): void
    {
        $older = $this->makeUser('coordinator');
        $newer = $this->makeUser('employee');
        $student = $this->makeUser('student');
        User::query()->whereKey($older->id)->update(['created_at' => now()->subYear()]);
        DB::table('users')->update(['employee_number' => null]);
        DB::table('number_sequences')->where('key', 'employee')->delete();

        $migration = require database_path('migrations/2026_09_29_000300_add_employee_numbers.php');
        (fn () => $this->numberExistingStaff())->call($migration);

        $numbers = User::query()->where('user_type', 'staff')->orderBy('created_at')->pluck('employee_number')->all();
        $this->assertSame('EMP-000001', $older->fresh()->employee_number);
        $this->assertSame('EMP-00000'.count($numbers), end($numbers));
        $this->assertNull($student->fresh()->employee_number);
        $this->assertNotNull($newer->fresh()->employee_number);

        // The next account continues the sequence rather than starting it again.
        $next = $this->makeUser('employee');
        $this->assertSame(sprintf('EMP-%06d', count($numbers) + 1), $next->employee_number);
    }

    public function test_staff_are_found_by_their_number(): void
    {
        $token = $this->adminToken();
        $clerk = $this->makeUser('employee', ['full_name' => 'موظف الأرشيف']);

        $groups = collect($this->bearer($token)->getJson('/api/search?q='.$clerk->employee_number)->assertOk()->json('groups'))->keyBy('type');
        $this->assertSame($clerk->id, $groups['user']['items'][0]['id'] ?? null);
    }

    public function test_an_import_takes_a_number_or_issues_the_next(): void
    {
        $token = $this->adminToken();
        $csv = implode("\n", [
            'الاسم,البريد الإلكتروني,الدور,الرقم الوظيفي',
            'موظف أول,first@example.edu,employee,hr-500',
            'موظف ثان,second@example.edu,employee,',
        ]);
        $upload = $this->bearer($token)->post('/api/imports', [
            'type' => 'users',
            'file' => UploadedFile::fake()->createWithContent('users.csv', $csv),
        ], ['Accept' => 'application/json'])->assertCreated();
        $this->assertSame(3, $upload->json('mapping.employee_number'));

        $id = $upload->json('id');
        $this->bearer($token)->postJson("/api/imports/$id/mapping", ['mapping' => $upload->json('mapping')])
            ->assertOk()->assertJsonPath('valid_rows', 2);
        $this->bearer($token)->postJson("/api/imports/$id/commit")->assertOk();

        $this->assertSame('HR-500', User::query()->where('email', 'first@example.edu')->value('employee_number'));
        $this->assertMatchesRegularExpression('/^EMP-\d{6}$/', (string) User::query()->where('email', 'second@example.edu')->value('employee_number'));
    }
}
