<?php

namespace Tests\Feature\System;

use App\Models\Course;
use App\Models\Import;
use App\Models\Room;
use App\Models\Specialization;
use App\Models\Student;
use App\Models\User;
use App\Support\Spreadsheet\SpreadsheetReader;
use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImportTest extends TestCase
{
    use RefreshDatabase;
    use SystemTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->setUpSystemWorld();
    }

    public function test_the_spreadsheet_reader_reads_back_what_the_writer_wrote(): void
    {
        $bytes = (new XlsxWriter)->sheet('ورقة', ['الاسم', 'Number', 'Empty', 'Big'], [
            ['سارة', 3, '', 20231234],
            ['Omar', 4.5, 'x', '00123'],
        ], rtl: true)->toString();
        $path = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
        file_put_contents($path, $bytes);

        $rows = SpreadsheetReader::read($path, 'xlsx');
        $this->assertSame([
            ['الاسم', 'Number', 'Empty', 'Big'],
            ['سارة', '3', '', '20231234'],
            ['Omar', '4.5', 'x', '00123'],
        ], $rows);
    }

    public function test_a_csv_saved_by_arabic_excel_is_read_as_utf8(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'c').'.csv';
        file_put_contents($path, iconv('UTF-8', 'CP1256', "الاسم;البريد\nسارة;s@x.edu\n"));

        $this->assertSame([['الاسم', 'البريد'], ['سارة', 's@x.edu']], SpreadsheetReader::read($path, 'csv'));
    }

    public function test_a_student_template_has_the_columns_in_the_readers_language(): void
    {
        $response = $this->bearer($this->adminToken())->withHeader('Accept-Language', 'ar')
            ->get('/api/imports/templates/students')->assertOk();
        $path = tempnam(sys_get_temp_dir(), 't').'.xlsx';
        file_put_contents($path, $response->getContent());

        $rows = SpreadsheetReader::read($path, 'xlsx');
        $this->assertSame('الرقم الجامعي', $rows[0][0]);
        $this->assertSame('الاسم الكامل (بالعربية)', $rows[0][1]);
    }

    public function test_students_are_checked_then_imported_and_must_choose_a_password(): void
    {
        $token = $this->adminToken();
        $csv = implode("\n", [
            'الرقم الجامعي,الاسم,البريد الإلكتروني,القسم,السنة الدراسية,الحالة الدراسية',
            '20260001,سارة أحمد,sara@example.edu,CE,2,منتظم',
            ',عمر علي,omar@example.edu,الهندسة المدنية,1,regular',
            '20260003,بلا قسم,nodept@example.edu,,1,regular',
            '20260004,سنة خاطئة,bad.year@example.edu,CE,12,regular',
            '20260005,مكرر,sara@example.edu,CE,1,regular',
        ]);

        $upload = $this->bearer($token)->post('/api/imports', [
            'type' => 'students',
            'file' => UploadedFile::fake()->createWithContent('students.csv', $csv),
        ], ['Accept' => 'application/json'])->assertCreated();

        $mapping = $upload->json('mapping');
        $this->assertSame(0, $mapping['university_number']);
        $this->assertSame(1, $mapping['full_name']);
        $this->assertSame(2, $mapping['email']);
        $this->assertSame(3, $mapping['department_code']);
        $this->assertSame(5, $upload->json('total_rows'));
        $this->assertStringStartsWith('IMP-', $upload->json('number'));

        $id = $upload->json('id');
        $checked = $this->bearer($token)->postJson("/api/imports/$id/mapping", ['mapping' => $mapping])->assertOk();
        $this->assertSame(2, $checked->json('valid_rows'));
        $this->assertSame(3, $checked->json('failed_rows'));
        $errors = collect($checked->json('errors'))->keyBy('row');
        $this->assertSame('required_for_regular', $errors[4]['code']);
        $this->assertSame('max:10', $errors[5]['code']);
        $this->assertSame('duplicate_in_file:2', $errors[6]['code']);
        $this->assertSame(0, Student::query()->count(), 'Checking writes nothing.');

        $done = $this->bearer($token)->postJson("/api/imports/$id/commit")->assertOk();
        $this->assertSame(Import::COMPLETED, $done->json('status'));
        $this->assertSame(2, $done->json('imported_rows'));

        $sara = User::query()->where('email', 'sara@example.edu')->firstOrFail();
        $this->assertTrue($sara->must_change_password);
        $this->assertSame($this->department->id, $sara->department_id);
        $this->assertSame('20260001', $sara->student->university_number);
        $this->assertStringStartsWith('UNI-', User::query()->where('email', 'omar@example.edu')->firstOrFail()->student->university_number);

        // The problems as a spreadsheet, in the reader's language.
        $report = $this->bearer($token)->withHeader('Accept-Language', 'en')->get("/api/imports/$id/errors")->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'r').'.xlsx';
        file_put_contents($path, $report->getContent());
        $rows = SpreadsheetReader::read($path, 'xlsx');
        $this->assertSame(['Row', 'Field', 'Column in the file', 'Problem', 'Value in the file'], $rows[0]);
        $this->assertSame('Must be at most 10.', $rows[2][3]);
    }

    public function test_existing_records_are_skipped_or_updated_as_asked(): void
    {
        $token = $this->adminToken();
        $csv = "university_number,full_name,email,department_code,year_level\n20260001,سارة,sara@example.edu,CE,1\n";
        $this->importCsv($token, 'students', $csv);

        // Every row already exists: the check says so, and there is nothing to import.
        $upload = $this->bearer($token)->post('/api/imports', [
            'type' => 'students',
            'file' => UploadedFile::fake()->createWithContent('again.csv', "university_number,full_name,email,department_code,year_level\n20260001,سارة,sara@example.edu,CE,3\n"),
        ], ['Accept' => 'application/json'])->assertCreated();
        $id = $upload->json('id');
        $checked = $this->bearer($token)->postJson("/api/imports/$id/mapping", ['mapping' => $upload->json('mapping')])->assertOk();
        $this->assertSame(1, $checked->json('skipped_rows'));
        $this->assertSame(0, $checked->json('valid_rows'));
        $this->bearer($token)->postJson("/api/imports/$id/commit")->assertStatus(422)->assertJsonPath('code', 'IMP_NO_VALID_ROWS');
        $this->assertSame(1, Student::query()->firstOrFail()->year_level);

        $updated = $this->importCsv($token, 'students', "university_number,full_name,email,department_code,year_level\n20260001,سارة,sara@example.edu,CE,3\n", ['on_existing' => 'update']);
        $this->assertSame(1, $updated['updated_rows']);
        $this->assertSame(3, Student::query()->firstOrFail()->year_level);
    }

    public function test_all_or_nothing_writes_nothing_when_one_row_is_bad(): void
    {
        $result = $this->importCsv($this->adminToken(), 'rooms', "name_ar,name_en,type,capacity\nقاعة 1,Room 1,class,40\nقاعة 2,Room 2,stadium,40\n", ['mode' => 'all_or_nothing']);

        $this->assertSame(Import::FAILED, $result['status']);
        $this->assertSame(0, Room::query()->count());
    }

    public function test_courses_come_with_their_first_sections(): void
    {
        $result = $this->importCsv($this->adminToken(), 'courses', implode("\n", [
            'department_code,code,name_ar,name_en,required_hours,theory_sections,lab_sections,section_capacity',
            'CE,CE101,مقدمة,Introduction,3,2,1,35',
        ]));

        $this->assertSame(1, $result['imported_rows']);
        $course = Course::query()->where('code', 'CE101')->firstOrFail();
        $this->assertSame(3, $course->sections()->count());
        $this->assertTrue((bool) $course->has_lab_component);
    }

    public function test_instructors_need_an_active_specialization(): void
    {
        Specialization::query()->create(['code' => 'OLD', 'name_ar' => 'قديم', 'name_en' => 'Old', 'is_active' => false]);
        Specialization::query()->create(['code' => 'AI', 'name_ar' => 'ذكاء اصطناعي', 'name_en' => 'AI', 'is_active' => true]);

        $result = $this->importCsv($this->adminToken(), 'instructors', implode("\n", [
            'full_name,email,specialization_code,min_work_hours_per_week,max_work_hours_per_week',
            'خالد,khaled@example.edu,AI,6,12',
            'منى,mona@example.edu,OLD,6,12',
            'هادي,hadi@example.edu,AI,14,12',
        ]));

        $this->assertSame(1, $result['imported_rows']);
        $codes = collect($result['errors'])->pluck('code', 'row')->all();
        $this->assertSame(['3' => 'inactive', '4' => 'below_minimum'], array_map('strval', $codes));
    }

    public function test_staff_imports_never_create_administrators(): void
    {
        $result = $this->importCsv($this->adminToken(), 'users', implode("\n", [
            'full_name,email,role_code',
            'منسق,coord@example.edu,coordinator',
            'مدير,boss@example.edu,admin',
        ]));

        $this->assertSame(1, $result['imported_rows']);
        $this->assertSame('role_not_importable', $result['errors'][0]['code']);
        $this->assertFalse(User::query()->where('email', 'boss@example.edu')->exists());
    }

    public function test_each_kind_of_import_needs_the_permission_that_creates_it(): void
    {
        $coordinator = $this->tokenFor('coordinator');

        $types = collect($this->bearer($coordinator)->getJson('/api/imports/types')->assertOk()->json())->pluck('type')->all();
        $this->assertEqualsCanonicalizing(['courses', 'rooms'], $types);
        $this->bearer($coordinator)->get('/api/imports/templates/students', ['Accept' => 'application/json'])->assertStatus(403);
        $this->bearer($this->tokenFor('student'))->getJson('/api/imports/types')->assertStatus(403);
    }

    /** @return array<string, mixed> the finished import */
    private function importCsv(string $token, string $type, string $csv, array $options = []): array
    {
        $upload = $this->bearer($token)->post('/api/imports', [
            'type' => $type,
            'file' => UploadedFile::fake()->createWithContent($type.'.csv', $csv),
        ], ['Accept' => 'application/json'])->assertCreated();
        $id = $upload->json('id');
        $this->bearer($token)->postJson("/api/imports/$id/mapping", ['mapping' => $upload->json('mapping'), 'options' => $options])->assertOk();

        return $this->bearer($token)->postJson("/api/imports/$id/commit")->assertOk()->json();
    }
}
