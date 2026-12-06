<?php

namespace Database\Seeders;

use App\Models\Faculty;
use App\Models\Resource;
use App\Models\Room;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The buildings, the halls and labs inside them, and the kit installed in each.
 *
 * There is no `buildings` table in this schema — a building is the `location` a
 * room carries, and the rooms screen groups and filters on it. The buildings
 * below are therefore a shape given to the room list rather than rows of their
 * own, and every room in one gets the same location written in both languages.
 *
 * Rooms and equipment may belong to a college or to none. A laboratory belongs
 * to the college whose work it is fitted out for, and a lecture hall belongs to
 * nobody because every college teaches in it; the generator and the screens both
 * read null as "shared", so the halls stay available to everyone while the labs
 * do not. The same split applies to the equipment: a theodolite set belongs to
 * civil engineering, a projector belongs to the central store.
 *
 * The sizes are not arbitrary. With the seeded catalogue the week has to hold
 * 138 hours of lectures and 94 hours of practicals, a teaching room is free for
 * 35 slots a week, and the largest lecture seats 120. Fourteen teaching rooms
 * and eight labs put both at roughly a third full, which leaves a generator room
 * to move things around instead of handing it a problem with one answer. Two
 * rooms are deliberately not perfect — one has no projector, one is out for
 * maintenance — because a campus where everything works tests nothing.
 */
class CampusSeeder extends Seeder
{
    /**
     * The kit, keyed by a slug the rooms below refer to.
     *
     * [name_ar, name_en, type, spares, owning faculty code]. The quantity
     * recorded is what is installed plus the spares, so the inventory and the
     * rooms cannot contradict each other. A null owner means the central store,
     * which every college draws on.
     *
     * @var array<string, array{0:string,1:string,2:string,3:int,4:?string}>
     */
    public const RESOURCES = [
        'projector' => ['جهاز عرض', 'Projector', 'projector', 4, null],
        'whiteboard' => ['سبورة بيضاء', 'Whiteboard', 'whiteboard', 2, null],
        'screen' => ['شاشة عرض كبيرة', 'Large Display Screen', 'screen', 1, null],
        'speaker' => ['نظام صوتي', 'Sound System', 'speaker', 1, null],
        'microphone' => ['ميكروفون لاسلكي', 'Wireless Microphone', 'microphone', 3, null],
        'computer' => ['حاسوب مكتبي', 'Desktop Computer', 'computer', 12, null],
        'network' => ['تجهيزات شبكات', 'Networking Equipment', 'network', 2, 'informatics'],
        'printer' => ['طابعة ليزرية', 'Laser Printer', 'printer', 1, null],
        'materials_kit' => ['جهاز فحص الخرسانة', 'Concrete Testing Rig', 'lab-kit', 1, 'civil'],
        'soil_kit' => ['جهاز فحص الترب', 'Soil Testing Apparatus', 'lab-kit', 1, 'civil'],
        'survey_kit' => ['جهاز مساحة تيودوليت', 'Theodolite Surveying Set', 'lab-kit', 4, 'civil'],
        'lab_benches' => ['طاولات مخبرية', 'Laboratory Benches', 'furniture', 6, null],
        'trading_sim' => ['محاكي تداول مالي', 'Financial Trading Simulator', 'computer', 1, 'business'],
        'eye_tracker' => ['جهاز تتبع بصري', 'Eye-Tracking Unit', 'lab-kit', 1, 'business'],
    ];

    /**
     * Building => its rooms.
     *
     * Each room: [name_ar, name_en, type, seats, resource slugs, options],
     * where options may carry 'status' and 'faculty'. A room with no faculty is
     * shared by the whole institution.
     *
     * @var array<string, array<string, mixed>>
     */
    public const BUILDINGS = [
        'engineering' => [
            'name_ar' => 'مبنى الهندسة',
            'name_en' => 'Engineering Building',
            'rooms' => [
                ['مدرج الهندسة أ', 'Engineering Hall A', 'hall', 150, ['projector', 'screen', 'speaker', 'microphone', 'whiteboard']],
                ['مدرج الهندسة ب', 'Engineering Hall B', 'hall', 120, ['projector', 'screen', 'speaker', 'whiteboard']],
                ['قاعة 101', 'Room 101', 'class', 75, ['projector', 'whiteboard']],
                ['قاعة 102', 'Room 102', 'class', 75, ['projector', 'whiteboard']],
                ['قاعة 201', 'Room 201', 'class', 65, ['projector', 'whiteboard']],
                // No projector in this one: a room that is not quite equipped is
                // worth having in the data.
                ['قاعة 202', 'Room 202', 'class', 65, ['whiteboard']],
                ['مختبر الحاسوب 1', 'Computer Lab 1', 'lab', 28, ['computer', 'projector', 'whiteboard', 'network'], ['faculty' => 'informatics']],
                ['مختبر الحاسوب 2', 'Computer Lab 2', 'lab', 28, ['computer', 'projector', 'whiteboard'], ['faculty' => 'informatics']],
                ['مختبر الشبكات', 'Networks Lab', 'lab', 24, ['computer', 'network', 'projector'], ['faculty' => 'informatics']],
                ['مختبر مقاومة المواد', 'Materials Testing Lab', 'lab', 24, ['materials_kit', 'lab_benches', 'whiteboard'], ['faculty' => 'civil']],
                ['مختبر ميكانيك الترب', 'Soil Mechanics Lab', 'lab', 24, ['soil_kit', 'lab_benches', 'whiteboard'], ['faculty' => 'civil']],
                ['مختبر المساحة', 'Surveying Lab', 'lab', 26, ['survey_kit', 'lab_benches'], ['faculty' => 'civil']],
            ],
        ],
        'business' => [
            'name_ar' => 'مبنى الإدارة والاقتصاد',
            'name_en' => 'Business and Economics Building',
            'rooms' => [
                ['مدرج الاقتصاد', 'Economics Hall', 'hall', 160, ['projector', 'screen', 'speaker', 'microphone'], ['faculty' => 'business']],
                ['قاعة 301', 'Room 301', 'class', 90, ['projector', 'whiteboard'], ['faculty' => 'business']],
                ['قاعة 302', 'Room 302', 'class', 90, ['projector', 'whiteboard'], ['faculty' => 'business']],
                ['قاعة 303', 'Room 303', 'class', 65, ['projector', 'whiteboard']],
                ['مختبر الحاسوب الإداري', 'Business Computer Lab', 'lab', 26, ['computer', 'projector', 'printer', 'trading_sim'], ['faculty' => 'business']],
                ['مختبر بحوث التسويق', 'Marketing Research Lab', 'lab', 24, ['computer', 'projector', 'whiteboard', 'eye_tracker'], ['faculty' => 'business']],
            ],
        ],
        'central' => [
            'name_ar' => 'المبنى المركزي',
            'name_en' => 'Central Building',
            'rooms' => [
                ['مدرج المؤتمرات', 'Conference Hall', 'hall', 200, ['projector', 'screen', 'speaker', 'microphone']],
                ['قاعة متعددة الأغراض 1', 'Multipurpose Room 1', 'class', 100, ['projector', 'whiteboard']],
                ['قاعة متعددة الأغراض 2', 'Multipurpose Room 2', 'class', 100, ['projector', 'whiteboard']],
                ['قاعة الدراسات العليا', 'Postgraduate Room', 'class', 45, ['projector', 'screen', 'whiteboard']],
                // Out of service, so the generator has to work around it and the
                // rooms screen has something to report.
                ['قاعة 404', 'Room 404', 'class', 60, ['whiteboard'], ['status' => 'maintenance']],
            ],
        ],
    ];

    public function run(): void
    {
        // Codes, not names: a college renamed keeps its rooms.
        $faculties = Faculty::query()->pluck('id', 'code')->all();

        $resources = $this->resources($faculties);

        $made = ['rooms' => 0, 'links' => 0];
        $installed = [];

        foreach (self::BUILDINGS as $building) {
            foreach ($building['rooms'] as $definition) {
                [$nameAr, $nameEn, $type, $seats, $kit] = $definition;
                $options = $definition[5] ?? [];
                $status = $options['status'] ?? 'available';
                $facultyCode = $options['faculty'] ?? null;

                // Rooms have no code of their own, so the Arabic name is what
                // identifies one; a second run finds it rather than repeating it.
                $room = Room::query()->firstOrCreate(
                    ['name_ar' => $nameAr],
                    [
                        'name_en' => $nameEn,
                        'type' => $type,
                        'capacity' => $seats,
                        'location_ar' => $building['name_ar'],
                        'location_en' => $building['name_en'],
                        'status' => $status,
                        // Null is deliberate: a room every college may use.
                        'faculty_id' => $facultyCode ? ($faculties[$facultyCode] ?? null) : null,
                    ],
                );
                $made['rooms'] += $room->wasRecentlyCreated ? 1 : 0;

                // A campus seeded before rooms had colleges has them all shared.
                // Fill in the intended owner, but only where nobody has chosen
                // one: a room somebody deliberately reassigned stays where they
                // put it rather than being dragged back on the next run.
                if (! $room->wasRecentlyCreated && $room->faculty_id === null && $facultyCode) {
                    $room->forceFill(['faculty_id' => $faculties[$facultyCode] ?? null])->save();
                }

                foreach ($kit as $slug) {
                    if (! isset($resources[$slug])) {
                        continue;
                    }
                    $installed[$slug] = ($installed[$slug] ?? 0) + 1;

                    $exists = DB::table('room_resources')
                        ->where('room_id', $room->id)
                        ->where('resource_id', $resources[$slug])
                        ->exists();
                    if ($exists) {
                        continue;
                    }

                    DB::table('room_resources')->insert([
                        'id' => (string) Str::uuid(),
                        'room_id' => $room->id,
                        'resource_id' => $resources[$slug],
                        'created_at' => now(),
                    ]);
                    $made['links']++;
                }
            }
        }

        $this->stockToMatch($resources, $installed);

        $this->command?->info(sprintf(
            'Campus: %d room(s) in %d building(s), %d resource(s), %d installation(s).',
            $made['rooms'],
            count(self::BUILDINGS),
            count($resources),
            $made['links'],
        ));
    }

    /**
     * The inventory itself.
     *
     * @return array<string, string> slug => resource id
     */
    private function resources(array $faculties): array
    {
        $ids = [];
        foreach (self::RESOURCES as $slug => [$nameAr, $nameEn, $type, , $owner]) {
            $resource = Resource::query()->firstOrCreate(
                ['name_ar' => $nameAr],
                [
                    'name_en' => $nameEn,
                    'type' => $type,
                    'quantity' => 0,
                    'location_ar' => 'المستودع المركزي',
                    'location_en' => 'Central Store',
                    'status' => 'available',
                    'faculty_id' => $owner ? ($faculties[$owner] ?? null) : null,
                ],
            );
            if (! $resource->wasRecentlyCreated && $resource->faculty_id === null && $owner) {
                $resource->forceFill(['faculty_id' => $faculties[$owner] ?? null])->save();
            }

            $ids[$slug] = (string) $resource->id;
        }

        return $ids;
    }

    /**
     * Records at least as many of each thing as are actually installed.
     *
     * An inventory that says three projectors while eighteen rooms have one is
     * worse than no inventory, and the resources report reads the quantity.
     *
     * @param  array<string, string>  $resources
     * @param  array<string, int>  $installed
     */
    private function stockToMatch(array $resources, array $installed): void
    {
        foreach (self::RESOURCES as $slug => [, , , $spares]) {
            if (! isset($resources[$slug])) {
                continue;
            }
            $inRooms = $installed[$slug] ?? 0;
            // A computer lab holds a room full of them, not one.
            $perRoom = in_array($slug, ['computer', 'lab_benches', 'survey_kit'], true) ? 20 : 1;

            Resource::query()->whereKey($resources[$slug])->update([
                'quantity' => $inRooms * $perRoom + $spares,
            ]);
        }
    }
}
