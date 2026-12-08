<?php

namespace App\Services\System\Imports;

use App\Models\Room;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Halls, classrooms and labs, as the rooms screen creates them
 * (AdminEntityController). A room without a faculty is shared by the whole
 * institution. A room is recognised by its Arabic name within its faculty.
 * Equipment is not imported here; it is placed on the rooms screen, which
 * checks the stock.
 */
final class RoomImporter extends Importer
{
    public const TYPES = ['class', 'lab', 'hall'];

    public const STATUSES = ['available', 'maintenance', 'unavailable'];

    private const TYPE_ALIASES = [
        'classroom' => 'class',
        'قاعة' => 'class',
        'قاعة دراسية' => 'class',
        'صف' => 'class',
        'laboratory' => 'lab',
        'مختبر' => 'lab',
        'معمل' => 'lab',
        'مدرج' => 'hall',
        'auditorium' => 'hall',
    ];

    private const STATUS_ALIASES = [
        'متاحة' => 'available',
        'متاح' => 'available',
        'صيانة' => 'maintenance',
        'غير متاحة' => 'unavailable',
        'غير متاح' => 'unavailable',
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
            'faculty_code' => ['synonyms' => ['faculty', 'college', 'الكلية', 'رمز الكلية'], 'example' => ''],
            'name_ar' => ['required' => true, 'synonyms' => ['arabic name', 'name', 'room', 'اسم القاعة', 'القاعة', 'الاسم'], 'example' => 'قاعة 101'],
            'name_en' => ['required' => true, 'synonyms' => ['english name', 'room name', 'الاسم بالانجليزية'], 'example' => 'Room 101'],
            'type' => ['required' => true, 'synonyms' => ['room type', 'kind', 'النوع', 'نوع القاعة'], 'options' => self::TYPES, 'example' => 'class'],
            'capacity' => ['required' => true, 'synonyms' => ['seats', 'size', 'السعة', 'عدد المقاعد'], 'example' => '40'],
            'location_ar' => ['synonyms' => ['location', 'building', 'الموقع', 'المبنى'], 'example' => 'المبنى أ - الطابق الأول'],
            'location_en' => ['synonyms' => ['location en', 'building en', 'الموقع بالانجليزية'], 'example' => 'Building A - First floor'],
            'status' => ['synonyms' => ['room status', 'الحالة'], 'options' => self::STATUSES, 'example' => 'available'],
            'notes_ar' => ['synonyms' => ['notes', 'ملاحظات'], 'example' => ''],
            'notes_en' => ['synonyms' => ['notes en', 'ملاحظات بالانجليزية'], 'example' => ''],
        ];
    }

    public function prepare(ImportContext $context): void
    {
        $context->remember('faculties', DepartmentLookup::faculties());
        $rooms = [];
        foreach (Room::query()->get(['id', 'faculty_id', 'name_ar']) as $room) {
            $rooms[($room->faculty_id ?? 'shared').'|'.Importer::normalize((string) $room->name_ar)] = $room->id;
        }
        $context->remember('rooms', $rooms);
    }

    public function check(array $values, ImportContext $context): array
    {
        $errors = [];
        $data = [];

        $data['faculty_id'] = null;
        if (($values['faculty_code'] ?? '') !== '') {
            $data['faculty_id'] = $context->lookup('faculties', Importer::normalize($values['faculty_code']));
            if (! $data['faculty_id']) {
                $errors['faculty_code'] = 'not_found';
            }
        }

        $data['name_ar'] = self::text($values['name_ar'] ?? '', 190, true, $errors, 'name_ar');
        $data['name_en'] = self::text($values['name_en'] ?? '', 190, true, $errors, 'name_en');
        $data['type'] = self::option($values['type'] ?? '', self::TYPES, true, $errors, 'type', self::TYPE_ALIASES);
        $data['capacity'] = self::integer($values['capacity'] ?? '', 1, 5000, true, $errors, 'capacity');
        $data['location_ar'] = self::text($values['location_ar'] ?? '', 190, false, $errors, 'location_ar');
        $data['location_en'] = self::text($values['location_en'] ?? '', 190, false, $errors, 'location_en');
        $data['status'] = self::option($values['status'] ?? '', self::STATUSES, false, $errors, 'status', self::STATUS_ALIASES);
        $data['notes_ar'] = self::text($values['notes_ar'] ?? '', 2000, false, $errors, 'notes_ar');
        $data['notes_en'] = self::text($values['notes_en'] ?? '', 2000, false, $errors, 'notes_en');

        $data['room_key'] = $data['name_ar'] ? ($data['faculty_id'] ?? 'shared').'|'.Importer::normalize($data['name_ar']) : null;

        return [$data, $errors];
    }

    public function existing(array $data, ImportContext $context): ?Model
    {
        $id = $data['room_key'] ? $context->lookup('rooms', $data['room_key']) : null;

        return $id ? Room::query()->find($id) : null;
    }

    public function create(array $data, ImportContext $context, User $actor): Model
    {
        $room = Room::query()->create([
            'faculty_id' => $data['faculty_id'],
            'name_ar' => $data['name_ar'],
            'name_en' => $data['name_en'],
            'type' => $data['type'],
            'capacity' => $data['capacity'],
            'location_ar' => $data['location_ar'],
            'location_en' => $data['location_en'],
            'status' => $data['status'] ?? 'available',
            'notes_ar' => $data['notes_ar'],
            'notes_en' => $data['notes_en'],
        ]);
        $context->remember('rooms', $context->lookupAll('rooms') + [$data['room_key'] => $room->id]);

        return $room;
    }

    public function update(Model $record, array $data, ImportContext $context, User $actor): void
    {
        $record->fill(array_filter([
            'name_en' => $data['name_en'],
            'type' => $data['type'],
            'capacity' => $data['capacity'],
            'location_ar' => $data['location_ar'],
            'location_en' => $data['location_en'],
            'status' => $data['status'],
            'notes_ar' => $data['notes_ar'],
            'notes_en' => $data['notes_en'],
        ], fn ($v) => $v !== null));
        $record->save();
    }
}
