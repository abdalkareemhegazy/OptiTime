<?php

namespace Tests\Feature\System;

use App\Models\Course;
use App\Models\Instructor;
use App\Models\Room;
use App\Models\Specialization;
use App\Models\Student;
use App\Models\User;
use App\Services\GlobalSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The search box in the top bar, which until now caught the "/" key and did
 * nothing with what was typed.
 */
class GlobalSearchTest extends TestCase
{
    use RefreshDatabase;
    use SystemTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSystemWorld();

        Course::query()->create([
            'department_id' => $this->department->id,
            'code' => 'CE101',
            'name_ar' => 'مبادئ الهندسة',
            'name_en' => 'Engineering principles',
            'required_hours' => 3,
        ]);
        Course::query()->create([
            'department_id' => $this->department->id,
            'code' => 'CE202',
            'name_ar' => 'ميكانيك التربة',
            'name_en' => 'Soil mechanics',
            'required_hours' => 3,
        ]);

        Room::query()->create([
            'faculty_id' => $this->faculty->id,
            'name_ar' => 'مخبر الفيزياء',
            'name_en' => 'Physics lab',
            'type' => 'lab',
            'capacity' => 24,
            'status' => 'available',
        ]);
        Room::query()->create([
            'faculty_id' => $this->faculty->id,
            'name_ar' => 'مدرج المحاضرات',
            'name_en' => 'Lecture hall',
            'type' => 'hall',
            'capacity' => 200,
            'status' => 'available',
        ]);

        $specialization = Specialization::query()->create([
            'code' => 'STR', 'name_ar' => 'إنشاءات', 'name_en' => 'Structures',
        ]);
        $teacher = $this->makeUser('instructor', ['full_name' => 'Rania Haddad', 'email' => 'rania@example.edu']);
        Instructor::query()->create(['user_id' => $teacher->id, 'specialization_id' => $specialization->id]);

        $learner = $this->makeUser('student', ['full_name' => 'Omar Nasser', 'email' => 'omar@example.edu']);
        Student::query()->create([
            'user_id' => $learner->id,
            'university_number' => '20219988',
            'year_level' => 2,
            'study_status' => 'regular',
        ]);
    }

    public function test_it_finds_things_by_name_code_and_number(): void
    {
        $token = $this->adminToken();

        $courses = $this->bearer($token)->getJson('/api/search?q=CE101')->assertOk();
        $this->assertSame('course', $courses->json('groups.0.type'));
        $this->assertSame('CE101', $courses->json('groups.0.items.0.badge'));

        $rooms = $this->bearer($token)->getJson('/api/search?q=Physics')->assertOk();
        $this->assertSame('room', $rooms->json('groups.0.type'));
        $this->assertSame(24, $rooms->json('groups.0.items.0.meta.capacity'));

        // A student is reached by their university number as readily as by name.
        $byNumber = $this->bearer($token)->getJson('/api/search?q=20219988')->assertOk();
        $students = collect($byNumber->json('groups'))->firstWhere('type', 'student');
        $this->assertSame('Omar Nasser', $students['items'][0]['title']);

        $byName = $this->bearer($token)->getJson('/api/search?q=Omar')->assertOk();
        $this->assertNotNull(collect($byName->json('groups'))->firstWhere('type', 'student'));
    }

    public function test_every_word_has_to_appear_somewhere(): void
    {
        $token = $this->adminToken();

        // "physics lab" is the physics lab, not every lab in the university.
        $both = $this->bearer($token)->getJson('/api/search?q=physics+lab')->assertOk();
        $rooms = collect($both->json('groups'))->firstWhere('type', 'room');
        $this->assertCount(1, $rooms['items']);
        $this->assertSame('Physics lab', $rooms['items'][0]['title']);

        $one = $this->bearer($token)->getJson('/api/search?q=lab')->assertOk();
        $this->assertCount(1, collect($one->json('groups'))->firstWhere('type', 'room')['items']);
    }

    public function test_a_short_term_searches_nothing(): void
    {
        $answer = $this->bearer($this->adminToken())->getJson('/api/search?q=a')->assertOk();

        $this->assertSame([], $answer->json('groups'));
        $this->assertSame(0, $answer->json('total'));
        $this->assertSame(GlobalSearch::MIN_LENGTH, $answer->json('min_length'));
    }

    public function test_wildcards_a_person_types_are_only_text(): void
    {
        Course::query()->create([
            'department_id' => $this->department->id,
            'code' => 'CE%99',
            'name_ar' => 'مقرر خاص',
            'name_en' => 'Special topic',
            'required_hours' => 2,
        ]);

        $answer = $this->bearer($this->adminToken())->getJson('/api/search?q='.urlencode('CE%'))->assertOk();
        $courses = collect($answer->json('groups'))->firstWhere('type', 'course');

        // Not all three courses: only the one whose code really holds a "%".
        $this->assertCount(1, $courses['items']);
        $this->assertSame('CE%99', $courses['items'][0]['badge']);
    }

    public function test_it_shows_only_what_the_permissions_already_allow(): void
    {
        // A teacher may not open the users screen, so no student or colleague
        // record is reachable through the search either.
        $teacherToken = $this->tokenFor('instructor', ['email' => 'other.teacher@example.edu']);
        $answer = $this->bearer($teacherToken)->getJson('/api/search?q=Omar')->assertOk();

        $this->assertNull(collect($answer->json('groups'))->firstWhere('type', 'student'));
        $this->assertNull(collect($answer->json('groups'))->firstWhere('type', 'user'));
    }

    public function test_it_never_answers_a_stranger(): void
    {
        $this->getJson('/api/search?q=CE101')->assertStatus(401);
    }

    public function test_a_group_says_when_there_is_more_than_it_shows(): void
    {
        for ($i = 1; $i <= 8; $i++) {
            Course::query()->create([
                'department_id' => $this->department->id,
                'code' => 'ZZ'.str_pad((string) $i, 3, '0', STR_PAD_LEFT),
                'name_ar' => 'مقرر '.$i,
                'name_en' => 'Filler course '.$i,
                'required_hours' => 1,
            ]);
        }

        $answer = $this->bearer($this->adminToken())->getJson('/api/search?q=ZZ')->assertOk();
        $courses = collect($answer->json('groups'))->firstWhere('type', 'course');

        $this->assertCount(GlobalSearch::PER_GROUP, $courses['items']);
        $this->assertTrue($courses['more']);
    }

    public function test_staff_are_found_without_being_hidden_by_teachers_and_students(): void
    {
        User::query()->where('email', 'root@example.edu')->update(['full_name' => 'Layla Registrar']);

        $answer = $this->bearer($this->adminToken())->getJson('/api/search?q=Layla')->assertOk();
        $users = collect($answer->json('groups'))->firstWhere('type', 'user');

        $this->assertSame('Layla Registrar', $users['items'][0]['title']);
    }
}
