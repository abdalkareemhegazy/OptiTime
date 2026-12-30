<?php

namespace App\Services\System\Imports;

use App\Models\Department;
use App\Models\Room;
use App\Models\User;
use App\Support\Resources\RoomCodes;
use Illuminate\Database\Eloquent\Model;

/**
 * Halls, classrooms, labs and the other rooms, as the rooms screen creates
 * them (RoomController). A room is recognised by its code when the row
 * gives one, else by its Arabic name within its faculty. A room without a
 * faculty is shared by the whole institution; a home department puts it in
 * that department's faculty. Its building is named by code or name and must
 * already exist. What a row leaves out is filled in as on the screen: a code
 * from the building and the room's number, the floor that number gives, half
 * the seats for exams, and the switches its kind usually has.
 * Equipment is not imported here; it is placed on the rooms screen, which
 * checks the stock.
 */
final class RoomImporter extends Importer
{
    public const STATUSES = ['available', 'maintenance', 'unavailable'];

    /** v1's three kinds and the words people write for each kind. */
    private const TYPE_ALIASES = [
        'class' => 'classroom',
        'hall' => 'lecture_hall',
        'lab' => 'computer_lab',
        'قاعة' => 'classroom',
        'قاعة دراسية' => 'classroom',
        'صف' => 'classroom',
        'lecture hall' => 'lecture_hall',
        'مدرج' => 'lecture_hall',
        'مسرح' => 'auditorium',
        'laboratory' => 'computer_lab',
        'مختبر' => 'computer_lab',
        'معمل' => 'computer_lab',
        'مختبر حاسوب' => 'computer_lab',
        'computer lab' => 'computer_lab',
        'مختبر علوم' => 'science_lab',
        'science lab' => 'science_lab',
        'مختبر هندسي' => 'engineering_lab',
        'engineering lab' => 'engineering_lab',
        'ورشة' => 'workshop',
        'قاعة امتحانات' => 'exam_hall',
        'قاعة مؤتمرات' => 'auditorium',
        'exam hall' => 'exam_hall',
        'قاعة مطالعة' => 'study_room',
        'study room' => 'study_room',
        'قاعة اجتماعات' => 'meeting_room',
        'meeting room' => 'meeting_room',
    ];

    private const STATUS_ALIASES = [
        'متاحة' => 'available',
        'متاح' => 'available',
        'صيانة' => 'maintenance',
        'غير متاحة' => 'unavailable',
        'غير متاح' => 'unavailable',
        // As the export writes them, so an exported file goes back in.
        'قيد الصيانة' => 'maintenance',
        'under maintenance' => 'maintenance',
    ];

    public function type(): string
    {
        return 'rooms';
    }

    public function permission(): string
    {
        return 'rooms.create';
    }

    public function fields(): array
    {
        return [
            // Not "code": column labels are shared by every import, and that one is a course's.
            'room_code' => ['synonyms' => ['code', 'room code', 'رمز القاعة', 'الرمز'], 'example' => 'B1-101'],
            'faculty_code' => ['synonyms' => ['faculty', 'college', 'الكلية', 'رمز الكلية'], 'example' => ''],
            'department_code' => ['synonyms' => ['department', 'home department', 'القسم', 'رمز القسم'], 'example' => ''],
            'name_ar' => ['required' => true, 'synonyms' => ['arabic name', 'name', 'room', 'اسم القاعة', 'القاعة', 'الاسم'], 'example' => 'قاعة 101'],
            'name_en' => ['required' => true, 'synonyms' => ['english name', 'room name', 'الاسم بالانجليزية'], 'example' => 'Room 101'],
            'type' => ['required' => true, 'synonyms' => ['room type', 'kind', 'النوع', 'نوع القاعة'], 'options' => array_keys(Room::TYPES), 'example' => 'classroom'],
            'capacity' => ['required' => true, 'synonyms' => ['seats', 'size', 'السعة', 'عدد المقاعد'], 'example' => '40'],
            'exam_capacity' => ['synonyms' => ['exam seats', 'سعة الامتحان', 'مقاعد الامتحان'], 'example' => '20'],
            'building_code' => ['synonyms' => ['building', 'building code', 'المبنى', 'رمز المبنى'], 'example' => 'B1'],
            'floor' => ['synonyms' => ['level', 'الطابق'], 'example' => '1'],
            'location_ar' => ['synonyms' => ['location', 'place', 'wing', 'الموقع', 'المكان', 'الجناح'], 'example' => 'الجناح الشرقي'],
            'location_en' => ['synonyms' => ['location en', 'place en', 'الموقع بالانجليزية'], 'example' => 'East wing'],
            'seat_rows' => ['synonyms' => ['rows', 'صفوف المقاعد'], 'example' => ''],
            'seat_columns' => ['synonyms' => ['columns', 'أعمدة المقاعد'], 'example' => ''],
            'status' => ['synonyms' => ['room status', 'الحالة'], 'options' => self::STATUSES, 'example' => 'available'],
            'is_accessible' => ['synonyms' => ['accessible', 'مهيأة لذوي الإعاقة'], 'example' => 'yes'],
            'is_schedulable' => ['synonyms' => ['schedulable', 'on the timetable', 'on the weekly timetable', 'في الجدول', 'في الجدول الأسبوعي'], 'example' => 'yes'],
            'is_bookable' => ['synonyms' => ['bookable', 'قابلة للحجز'], 'example' => 'no'],
            'notes_ar' => ['synonyms' => ['notes', 'ملاحظات'], 'example' => ''],
            'notes_en' => ['synonyms' => ['notes en', 'ملاحظات بالانجليزية'], 'example' => ''],
        ];
    }

    public function prepare(ImportContext $context): void
    {
        $context->remember('faculties', DepartmentLookup::faculties());
        $context->remember('departments', DepartmentLookup::map());
        $context->remember('department_faculty', Department::query()->pluck('faculty_id', 'id')->map(fn ($id) => (string) $id)->all());
        $context->remember('buildings', DepartmentLookup::buildings());
        $rooms = [];
        $codes = [];
        foreach (Room::query()->get(['id', 'code', 'faculty_id', 'name_ar']) as $room) {
            $rooms[($room->faculty_id ?? 'shared').'|'.Importer::normalize((string) $room->name_ar)] = $room->id;
            if ($room->code) {
                $codes[(string) $room->code] = $room->id;
            }
        }
        $context->remember('rooms', $rooms);
        $context->remember('codes', $codes);
    }

    public function check(array $values, ImportContext $context): array
    {
        $errors = [];
        $data = [];

        $data['code'] = null;
        if (($values['room_code'] ?? '') !== '') {
            $code = RoomCodes::normalize($values['room_code']);
            if (! preg_match(RoomCodes::PATTERN, $code)) {
                $errors['room_code'] = 'room_code';
            } else {
                $data['code'] = $code;
            }
        }

        // The export writes a shared room's faculty as "Shared", and a building
        // as "Name (CODE)"; both are read back.
        $faculty = trim($values['faculty_code'] ?? '');
        if (in_array(Importer::normalize($faculty), self::sharedWords(), true)) {
            $faculty = '';
        }
        $building = trim($values['building_code'] ?? '');
        if (preg_match('/\(([^()]+)\)\s*$/u', $building, $match)) {
            $building = trim($match[1]);
        }

        $data['faculty_id'] = null;
        if ($faculty !== '') {
            $data['faculty_id'] = $context->lookup('faculties', Importer::normalize($faculty));
            if (! $data['faculty_id']) {
                $errors['faculty_code'] = 'not_found';
            }
        }

        $data['department_id'] = null;
        if (($values['department_code'] ?? '') !== '') {
            $data['department_id'] = $context->lookup('departments', Importer::normalize($values['department_code']));
            if (! $data['department_id']) {
                $errors['department_code'] = 'not_found';
            } else {
                // The home department's faculty is the room's.
                $home = $context->lookup('department_faculty', (string) $data['department_id']);
                if ($data['faculty_id'] === null) {
                    $data['faculty_id'] = $home;
                } elseif ((string) $data['faculty_id'] !== (string) $home) {
                    $errors['department_code'] = 'department_faculty';
                }
            }
        }

        $data['building_id'] = null;
        if ($building !== '') {
            $data['building_id'] = $context->lookup('buildings', Importer::normalize($building));
            if (! $data['building_id']) {
                $errors['building_code'] = 'not_found';
            }
        }

        $data['name_ar'] = self::text($values['name_ar'] ?? '', 190, true, $errors, 'name_ar');
        $data['name_en'] = self::text($values['name_en'] ?? '', 190, true, $errors, 'name_en');
        $data['type'] = self::option($values['type'] ?? '', array_keys(Room::TYPES), true, $errors, 'type', self::TYPE_ALIASES);
        $data['capacity'] = self::integer($values['capacity'] ?? '', 1, 5000, true, $errors, 'capacity');
        $data['exam_capacity'] = self::integer($values['exam_capacity'] ?? '', 0, 5000, false, $errors, 'exam_capacity');
        if ($data['exam_capacity'] !== null && $data['capacity'] !== null && $data['exam_capacity'] > $data['capacity']) {
            $errors['exam_capacity'] = 'over_capacity';
        }
        $data['floor'] = self::integer($values['floor'] ?? '', -5, 150, false, $errors, 'floor');
        $data['seat_rows'] = self::integer($values['seat_rows'] ?? '', 1, 100, false, $errors, 'seat_rows');
        $data['seat_columns'] = self::integer($values['seat_columns'] ?? '', 1, 100, false, $errors, 'seat_columns');
        if (($data['seat_rows'] === null) !== ($data['seat_columns'] === null)) {
            $errors['seat_rows'] = 'seat_map_incomplete';
        } elseif ($data['seat_rows'] !== null && $data['seat_rows'] * $data['seat_columns'] < ($data['exam_capacity'] ?? RoomCodes::defaultExamCapacity((string) $data['type'], (int) $data['capacity']))) {
            $errors['seat_rows'] = 'seat_map_small';
        }
        $data['location_ar'] = self::text($values['location_ar'] ?? '', 190, false, $errors, 'location_ar');
        $data['location_en'] = self::text($values['location_en'] ?? '', 190, false, $errors, 'location_en');
        $data['status'] = self::option($values['status'] ?? '', self::STATUSES, false, $errors, 'status', self::STATUS_ALIASES);
        foreach (['is_accessible', 'is_schedulable', 'is_bookable'] as $flag) {
            $data[$flag] = self::bool($values[$flag] ?? '');
            if (($values[$flag] ?? '') !== '' && $data[$flag] === null) {
                $errors[$flag] = 'not_allowed';
            }
        }
        $data['notes_ar'] = self::text($values['notes_ar'] ?? '', 2000, false, $errors, 'notes_ar');
        $data['notes_en'] = self::text($values['notes_en'] ?? '', 2000, false, $errors, 'notes_en');

        // By its code when the row has one; else by its Arabic name in its faculty.
        $data['room_key'] = $data['code']
            ? 'code|'.$data['code']
            : ($data['name_ar'] ? ($data['faculty_id'] ?? 'shared').'|'.Importer::normalize($data['name_ar']) : null);

        return [$data, $errors];
    }

    /** "Shared", in both languages, as the export writes it. */
    private static function sharedWords(): array
    {
        return array_map(fn (string $locale) => Importer::normalize((string) trans('exports.values.shared', [], $locale)), ['ar', 'en']);
    }

    public function existing(array $data, ImportContext $context): ?Model
    {
        if (! $data['room_key']) {
            return null;
        }
        $id = str_starts_with($data['room_key'], 'code|')
            ? $context->lookup('codes', $data['code'])
            : $context->lookup('rooms', $data['room_key']);

        return $id ? Room::query()->find($id) : null;
    }

    public function create(array $data, ImportContext $context, User $actor): Model
    {
        // What the row left out is left out here too, for the room to fill in.
        $room = Room::query()->create(array_filter([
            'code' => $data['code'],
            'faculty_id' => $data['faculty_id'],
            'department_id' => $data['department_id'],
            'building_id' => $data['building_id'],
            'floor' => $data['floor'],
            'name_ar' => $data['name_ar'],
            'name_en' => $data['name_en'],
            'type' => $data['type'],
            'capacity' => $data['capacity'],
            'exam_capacity' => $data['exam_capacity'],
            'seat_rows' => $data['seat_rows'],
            'seat_columns' => $data['seat_columns'],
            'location_ar' => $data['location_ar'],
            'location_en' => $data['location_en'],
            'status' => $data['status'] ?? 'available',
            'is_accessible' => $data['is_accessible'],
            'is_schedulable' => $data['is_schedulable'],
            'is_bookable' => $data['is_bookable'],
            'notes_ar' => $data['notes_ar'],
            'notes_en' => $data['notes_en'],
        ], fn ($v) => $v !== null));

        $context->remember('rooms', $context->lookupAll('rooms') + [($room->faculty_id ?? 'shared').'|'.Importer::normalize((string) $room->name_ar) => $room->id]);
        $context->remember('codes', $context->lookupAll('codes') + [(string) $room->code => $room->id]);

        return $room;
    }

    public function update(Model $record, array $data, ImportContext $context, User $actor): void
    {
        $record->fill(array_filter([
            'department_id' => $data['department_id'],
            'building_id' => $data['building_id'],
            'floor' => $data['floor'],
            'name_en' => $data['name_en'],
            'type' => $data['type'],
            'capacity' => $data['capacity'],
            'exam_capacity' => $data['exam_capacity'],
            'seat_rows' => $data['seat_rows'],
            'seat_columns' => $data['seat_columns'],
            'location_ar' => $data['location_ar'],
            'location_en' => $data['location_en'],
            'status' => $data['status'],
            'is_accessible' => $data['is_accessible'],
            'is_schedulable' => $data['is_schedulable'],
            'is_bookable' => $data['is_bookable'],
            'notes_ar' => $data['notes_ar'],
            'notes_en' => $data['notes_en'],
        ], fn ($v) => $v !== null));
        // A room shrunk below its old exam capacity keeps an exam capacity it can seat.
        if ((int) $record->exam_capacity > (int) $record->capacity) {
            $record->exam_capacity = (int) $record->capacity;
        }
        $record->save();
    }
}
