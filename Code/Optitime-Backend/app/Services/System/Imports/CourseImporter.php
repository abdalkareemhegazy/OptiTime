<?php

namespace App\Services\System\Imports;

use App\Models\Course;
use App\Models\CourseConstraint;
use App\Models\User;
use App\Services\CourseStructureService;
use Illuminate\Database\Eloquent\Model;

/**
 * Courses, as the courses screen creates them (AdminCourseController): a code
 * unique within its department, both names, hours, the year levels allowed
 * to take it, and optionally a number of theory and lab sections to start
 * with. Sections of an existing course are left alone on update; they are
 * edited on the course screen, where their teachers and lectures are shown.
 */
final class CourseImporter extends Importer
{
    public const MAX_HOURS = 30;

    public const MAX_YEAR_LEVEL = 10;

    public const MAX_SECTIONS = 20;

    public function __construct(private readonly CourseStructureService $structure) {}

    public function type(): string
    {
        return 'courses';
    }

    public function permission(): string
    {
        return 'courses.create';
    }

    public function fields(): array
    {
        return [
            'department_code' => ['required' => true, 'synonyms' => ['department', 'dept', 'القسم', 'رمز القسم'], 'example' => 'CS'],
            'code' => ['required' => true, 'synonyms' => ['course code', 'رمز المقرر', 'الرمز', 'رمز المادة'], 'example' => 'CS101'],
            'name_ar' => ['required' => true, 'synonyms' => ['arabic name', 'name', 'اسم المقرر', 'الاسم', 'اسم المادة'], 'example' => 'مقدمة في البرمجة'],
            'name_en' => ['required' => true, 'synonyms' => ['english name', 'course name', 'الاسم بالانجليزية'], 'example' => 'Introduction to Programming'],
            'required_hours' => ['required' => true, 'synonyms' => ['credit hours', 'credits', 'hours', 'الساعات', 'الساعات المعتمدة'], 'example' => '3'],
            'room_consumed_hours' => ['synonyms' => ['theory hours', 'lecture hours', 'ساعات النظري'], 'example' => '3'],
            'lab_consumed_hours' => ['synonyms' => ['lab hours', 'ساعات العملي'], 'example' => '2'],
            'min_student_year_level' => ['synonyms' => ['min year', 'from year', 'من السنة'], 'example' => '1'],
            'max_student_year_level' => ['synonyms' => ['max year', 'to year', 'الى السنة'], 'example' => ''],
            'theory_sections' => ['synonyms' => ['sections', 'room sections', 'شعب النظري', 'عدد الشعب'], 'example' => '2'],
            'lab_sections' => ['synonyms' => ['lab sections', 'شعب العملي'], 'example' => '1'],
            'section_capacity' => ['synonyms' => ['capacity', 'seats', 'السعة', 'سعة الشعبة'], 'example' => '40'],
        ];
    }

    public function prepare(ImportContext $context): void
    {
        $context->remember('departments', DepartmentLookup::map());
        $courses = [];
        foreach (Course::query()->get(['id', 'department_id', 'code']) as $course) {
            $courses[$course->department_id.'|'.mb_strtolower($course->code)] = $course->id;
        }
        $context->remember('courses', $courses);
    }

    public function check(array $values, ImportContext $context): array
    {
        $errors = [];
        $data = [];

        $data['department_id'] = null;
        $departmentText = $values['department_code'] ?? '';
        if ($departmentText === '') {
            $errors['department_code'] = 'required';
        } else {
            $data['department_id'] = $context->lookup('departments', Importer::normalize($departmentText));
            if (! $data['department_id']) {
                $errors['department_code'] = 'not_found';
            }
        }

        $data['code'] = self::text($values['code'] ?? '', 50, true, $errors, 'code');
        $data['name_ar'] = self::text($values['name_ar'] ?? '', 190, true, $errors, 'name_ar');
        $data['name_en'] = self::text($values['name_en'] ?? '', 190, true, $errors, 'name_en');
        $data['required_hours'] = self::integer($values['required_hours'] ?? '', 1, self::MAX_HOURS, true, $errors, 'required_hours');
        // Zero is refused: the generator turns it into one lecture anyway.
        $data['room_consumed_hours'] = self::integer($values['room_consumed_hours'] ?? '', 1, self::MAX_HOURS, false, $errors, 'room_consumed_hours');
        $data['lab_consumed_hours'] = self::integer($values['lab_consumed_hours'] ?? '', 1, self::MAX_HOURS, false, $errors, 'lab_consumed_hours');
        $data['min_student_year_level'] = self::integer($values['min_student_year_level'] ?? '', 1, self::MAX_YEAR_LEVEL, false, $errors, 'min_student_year_level');
        $data['max_student_year_level'] = self::integer($values['max_student_year_level'] ?? '', 1, self::MAX_YEAR_LEVEL, false, $errors, 'max_student_year_level');
        if ($data['min_student_year_level'] !== null && $data['max_student_year_level'] !== null
            && $data['min_student_year_level'] > $data['max_student_year_level'] && ! isset($errors['max_student_year_level'])) {
            $errors['max_student_year_level'] = 'below_minimum';
        }

        $data['theory_sections'] = self::integer($values['theory_sections'] ?? '', 0, self::MAX_SECTIONS, false, $errors, 'theory_sections');
        $data['lab_sections'] = self::integer($values['lab_sections'] ?? '', 0, self::MAX_SECTIONS, false, $errors, 'lab_sections');
        $data['section_capacity'] = self::integer($values['section_capacity'] ?? '', 1, 5000, false, $errors, 'section_capacity');
        if (($data['theory_sections'] ?? 0) + ($data['lab_sections'] ?? 0) > 0 && $data['section_capacity'] === null && ! isset($errors['section_capacity'])) {
            $errors['section_capacity'] = 'required';
        }

        // Unique within the department, which is what the course screen checks.
        $data['code_key'] = $data['department_id'] && $data['code'] ? $data['department_id'].'|'.mb_strtolower($data['code']) : null;

        return [$data, $errors];
    }

    public function existing(array $data, ImportContext $context): ?Model
    {
        $id = $data['code_key'] ? $context->lookup('courses', $data['code_key']) : null;

        return $id ? Course::query()->find($id) : null;
    }

    public function create(array $data, ImportContext $context, User $actor): Model
    {
        $course = Course::query()->create([
            'department_id' => $data['department_id'],
            'code' => trim($data['code']),
            'name_ar' => trim($data['name_ar']),
            'name_en' => trim($data['name_en']),
            'required_hours' => $data['required_hours'],
            'room_consumed_hours' => $data['room_consumed_hours'],
            'lab_consumed_hours' => $data['lab_consumed_hours'],
            'has_lab_component' => false,
        ]);
        $this->constraint($course, $data);

        $sections = [];
        for ($i = 1; $i <= (int) ($data['theory_sections'] ?? 0); $i++) {
            $sections[] = ['section_name' => "شعبة نظري {$i}", 'section_type' => 'room', 'capacity' => $data['section_capacity'], 'instructor_ids' => []];
        }
        for ($i = 1; $i <= (int) ($data['lab_sections'] ?? 0); $i++) {
            $sections[] = ['section_name' => "شعبة عملي {$i}", 'section_type' => 'lab', 'capacity' => $data['section_capacity'], 'instructor_ids' => []];
        }
        if ($sections !== []) {
            $this->structure->syncSections($course, $sections);
        }
        $course->forceFill(['has_lab_component' => $course->sections()->where('section_type', 'lab')->exists()])->saveQuietly();

        $context->remember('courses', $context->lookupAll('courses') + [$data['code_key'] => $course->id]);

        return $course;
    }

    public function update(Model $record, array $data, ImportContext $context, User $actor): void
    {
        /** @var Course $record */
        $record->fill(array_filter([
            'name_ar' => $data['name_ar'],
            'name_en' => $data['name_en'],
            'required_hours' => $data['required_hours'],
            'room_consumed_hours' => $data['room_consumed_hours'],
            'lab_consumed_hours' => $data['lab_consumed_hours'],
        ], fn ($v) => $v !== null));
        $record->save();
        $this->constraint($record, $data);
    }

    private function constraint(Course $course, array $data): void
    {
        if ($data['min_student_year_level'] === null && $data['max_student_year_level'] === null) {
            return;
        }
        $current = CourseConstraint::query()->where('course_id', $course->id)->first();
        CourseConstraint::query()->updateOrCreate(['course_id' => $course->id], [
            'min_student_year_level' => $data['min_student_year_level'] ?? $current?->min_student_year_level,
            'max_student_year_level' => $data['max_student_year_level'] ?? $current?->max_student_year_level,
        ]);
    }
}
