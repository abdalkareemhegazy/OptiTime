<?php

namespace Tests\Feature\System;

use App\Models\Equipment;
use App\Models\EquipmentEvent;
use App\Models\EquipmentLoan;
use App\Models\Room;
use App\Support\Spreadsheet\SpreadsheetReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Equipment read from a file, and written to one that can be read again. */
class EquipmentTransfersTest extends TestCase
{
    use RefreshDatabase;
    use SystemTestHelpers;

    private Room $room;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->setUpSystemWorld();
        Equipment::query()->delete();
        $this->room = Room::query()->create(['code' => 'ENG-101', 'name_ar' => 'قاعة 101', 'name_en' => 'Room 101', 'type' => 'classroom', 'capacity' => 40]);
    }

    /** @param  list<string>  $rows */
    private function import(array $rows, array $options = []): array
    {
        return $this->importCsv($this->adminToken(), 'equipment', implode("\n", [
            'رقم الأصل,الجهاز,english name,الفئة,القاعة,الحالة,maker,الرقم التسلسلي,السعر,العملة,تاريخ الشراء,الكفالة حتى', ...$rows,
        ]), $options);
    }

    public function test_each_row_is_a_unit_put_on_record_as_the_page_would(): void
    {
        $result = $this->import([
            ',حاسوب مكتبي,Desktop,حواسيب,ENG-101,,Dell,SN-1,"1,250.5",usd,20/08/2025,2028-08-20',
            ',حاسوب مكتبي,Desktop,computer,قاعة 101,يعمل,Dell,SN-2,900,,,',
            'prj 9,جهاز عرض,Projector,أجهزة عرض,المستودع,معطّل,Epson,,,,,',
        ]);

        $this->assertSame([3, 0], [$result['imported_rows'], $result['failed_rows']]);
        $first = Equipment::query()->where('serial_number', 'SN-1')->firstOrFail();
        $this->assertSame(['CMP-0001', 'computer', $this->room->id, 'available'], [$first->asset_tag, $first->category, $first->room_id, $first->status]);
        $this->assertSame(['1250.50', 'USD', '2025-08-20'], [$first->price, $first->currency, $first->purchased_on->toDateString()]);
        $this->assertSame(['CMP-0002', 'USD'], array_values(Equipment::query()->where('serial_number', 'SN-2')->firstOrFail()->only(['asset_tag', 'currency'])));
        $projector = Equipment::query()->where('asset_tag', 'PRJ-9')->firstOrFail();
        $this->assertSame([null, 'out_of_service'], [$projector->room_id, $projector->status]);
        // Its story starts with the file.
        $this->assertSame(['added' => 3], EquipmentEvent::query()->get()->countBy('kind')->all());
    }

    public function test_a_row_that_does_not_fit_says_why(): void
    {
        $result = $this->import([
            'X*1,حاسوب,PC,computer,,,,,,,,',
            ',حاسوب,PC,شيء,NOWHERE,,,,,,,',
            ',حاسوب,PC,computer,,معار,,,,,2025-01-10,2024-01-10',
            'CMP-7,حاسوب,PC,computer,,,,,,,,',
            'CMP-7,حاسوب,PC,computer,,,,,,,,',
            ',حاسوب,PC,computer,,,,SN-5,,,,',
            ',حاسوب,PC,computer,,,,sn 5,,,,',
        ]);

        $this->assertSame(2, $result['imported_rows']);
        $problems = collect($result['errors'])->map(fn (array $error) => [$error['row'], $error['column'], $error['code']])->all();
        $this->assertSame([
            [2, 'asset_tag', 'asset_tag'],
            [3, 'equipment_category', 'not_allowed'],
            [3, 'kept_in', 'not_found'],
            [4, 'warranty_until', 'before_purchase'],
            [4, 'unit_status', 'lent_by_hand'],
            [6, 'asset_tag', 'duplicate_in_file:5'],
            [8, 'serial_number', 'duplicate_in_file:7'],
        ], $problems);
    }

    public function test_an_exported_file_goes_back_in_as_it_was(): void
    {
        $this->import([
            ',حاسوب محمول,Laptop,computer,ENG-101,,Dell,SN-1,900,USD,2024-08-20,2027-08-20',
            ',جهاز عرض,Projector,projector,,,Epson,,,,,',
        ]);
        $lent = Equipment::query()->where('serial_number', 'SN-1')->firstOrFail();
        EquipmentLoan::query()->create(['equipment_id' => $lent->id, 'borrower_name' => 'سامر', 'taken_at' => now(), 'due_on' => now()->addWeek()]);
        $lent->update(['status' => 'in_use']);

        $token = $this->adminToken();
        $id = $this->bearer($token)->withHeader('Accept-Language', 'ar')->postJson('/api/exports', ['type' => 'equipment', 'format' => 'csv'])
            ->assertCreated()->assertJsonPath('rows_count', 2)->json('id');
        $link = $this->bearer($token)->getJson("/api/exports/$id/download")->json('url');
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $csv = $this->get($link)->streamedContent();
        $path = tempnam(sys_get_temp_dir(), 'q').'.csv';
        file_put_contents($path, $csv);
        [$headers, $laptop] = SpreadsheetReader::read($path, 'csv');
        $read = array_combine($headers, $laptop);
        $this->assertSame(['CMP-0001', 'حواسيب', 'المستودع المركزي', 'ENG-101', 'معار', 'سامر'], [
            $read['رقم الأصل'], $read['فئة الجهاز'], $read['الكلية'], $read['مكانه (رمز القاعة)'], $read['حالة الجهاز'], $read['عند من'],
        ]);

        $before = Equipment::query()->orderBy('asset_tag')->get()->makeHidden(['updated_at'])->toArray();
        $result = $this->importCsv($token = $this->adminToken(), 'equipment', $csv, ['on_existing' => 'update']);
        $this->assertSame([[], 0, 2], [$result['errors'], $result['imported_rows'], $result['updated_rows']]);
        $this->assertSame($before, Equipment::query()->orderBy('asset_tag')->get()->makeHidden(['updated_at'])->toArray());

        // One in somebody's hands is not moved by a file.
        $moved = $this->importCsv($token, 'equipment', "asset_tag,name_ar,name_en,category,room,status\nPRJ-0001,جهاز عرض,Projector,projector,ENG-101,\nCMP-0001,حاسوب محمول,Laptop,computer,,broken\n", ['on_existing' => 'update']);
        $this->assertSame([1, 'unit_lent'], [$moved['updated_rows'], $moved['errors'][0]['code']]);
        $this->assertSame($this->room->id, Equipment::query()->where('asset_tag', 'PRJ-0001')->value('room_id'));
    }
}
