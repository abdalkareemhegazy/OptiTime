<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\CourseOffering;
use App\Models\CourseSection;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Resource;
use App\Models\Room;
use App\Models\ScheduleSetting;
use App\Services\AuditLogger;
use App\Services\CourseStructureService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminEntityController extends Controller
{
    /**
     * Codes these tables keep unique. Without the rule a duplicate reaches the
     * database and comes back as a server error instead of a field message.
     */
    private const UNIQUE_CODE = ['faculties', 'departments'];

    /** An icon is stored inline, and the column holds about 64KB. */
    private const ICON_MAX_CHARS = 60000;

    /**
     * The states a room or a piece of equipment can be in. The column is free
     * text, so without this rule any string was accepted and the screens showed
     * a blank label for whatever they did not recognise.
     */
    private const STATUSES = ['available', 'maintenance', 'unavailable'];

    /** A stock count past this is a typing slip, not an inventory. */
    private const MAX_QUANTITY = 10000;

    /** No teaching room seats more than this; past it the number is a slip. */
    private const MAX_ROOM_CAPACITY = 5000;

    /** Both are the same for every row, so each is read once per request. */
    private ?array $weekShape = null;

    private ?array $roomLoads = null;

    private const COLOR_RULE = 'regex:/^#[0-9a-fA-F]{6}$/';

    /**
     * Admin routes use ->defaults('resource', $name); that value must be read here.
     * Relying on method injection for `string $resource` can yield an empty value (e.g. name clash
     * with the Resource model), which triggers "Unknown resource".
     */
    private function resourceKey(Request $request): string
    {
        $key = $request->route()?->parameter('resource');
        if (is_string($key) && $key !== '') {
            return $key;
        }
        $path = '/'.$request->path();
        if (preg_match('#/admin/([^/]+)#', $path, $m)) {
            return $m[1];
        }

        abort(404, 'Unknown resource');
    }

    private function meta(string $resource): array
    {
        return match ($resource) {
            'faculties' => [
                'model' => Faculty::class,
                'perm' => 'faculties',
                'rules' => [
                    'code' => 'required|string|max:50',
                    'name_ar' => 'required|string|max:150',
                    'name_en' => 'required|string|max:150',
                    'graduation_hours' => 'nullable|integer|min:0|max:400',
                    'studying_level' => 'nullable|integer|min:1|max:10',
                    'color' => ['nullable', 'string', self::COLOR_RULE],
                    'icon_url' => ['nullable', 'string', 'max:'.self::ICON_MAX_CHARS],
                    'is_active' => 'boolean',
                ],
            ],
            'departments' => [
                'model' => Department::class,
                'perm' => 'departments',
                'rules' => [
                    'faculty_id' => 'required|uuid|exists:faculties,id',
                    'code' => 'required|string|max:50',
                    'name_ar' => 'required|string|max:150',
                    'name_en' => 'required|string|max:150',
                    'icon_url' => ['nullable', 'string', 'max:'.self::ICON_MAX_CHARS],
                    'is_active' => 'boolean',
                ],
            ],
            'rooms' => [
                'model' => Room::class,
                'perm' => 'buildings',
                'rules' => [
                    'name_ar' => 'required|string|max:190',
                    'name_en' => 'required|string|max:190',
                    'type' => 'required|string|in:class,lab,hall',
                    // Null means the room is shared by the whole institution.
                    'faculty_id' => 'nullable|uuid|exists:faculties,id',
                    'capacity' => 'required|integer|min:1|max:'.self::MAX_ROOM_CAPACITY,
                    'location_ar' => 'nullable|string|max:190',
                    'location_en' => 'nullable|string|max:190',
                    'status' => 'nullable|string|in:'.implode(',', self::STATUSES),
                    'notes_ar' => 'nullable|string',
                    'notes_en' => 'nullable|string',
                    'resource_ids' => 'nullable|array',
                    'resource_ids.*' => 'uuid|exists:resources,id',
                ],
            ],
            'resources' => [
                'model' => Resource::class,
                'perm' => 'resources',
                'rules' => [
                    'name_ar' => 'required|string|max:190',
                    'name_en' => 'required|string|max:190',
                    'type' => 'required|string|max:80',
                    // Null means the equipment belongs to the central store.
                    'faculty_id' => 'nullable|uuid|exists:faculties,id',
                    'quantity' => 'required|integer|min:0|max:'.self::MAX_QUANTITY,
                    'location_ar' => 'nullable|string|max:190',
                    'location_en' => 'nullable|string|max:190',
                    'status' => 'nullable|string|in:'.implode(',', self::STATUSES),
                    'notes_ar' => 'nullable|string',
                    'notes_en' => 'nullable|string',
                    // Which rooms this equipment is installed in, from this side.
                    'room_ids' => 'nullable|array',
                    'room_ids.*' => 'uuid|exists:rooms,id',
                ],
            ],
            'sections' => [
                'model' => CourseSection::class,
                'perm' => 'programs',
                'rules' => [
                    'course_id' => 'required|uuid|exists:courses,id',
                    'section_name' => 'required|string|max:120',
                    'section_type' => 'required|string|in:room,lab',
                    'capacity' => 'required|integer|min:1|max:'.self::MAX_ROOM_CAPACITY,
                ],
            ],
            'schedule-settings' => [
                'model' => ScheduleSetting::class,
                'perm' => 'schedule_settings',
                'rules' => [
                    'day_start' => 'required|date_format:H:i',
                    'day_end' => 'required|date_format:H:i',
                    'step_minutes' => 'sometimes|integer|in:15,30,60',
                    'gap_minutes' => 'required|integer|min:0|max:120',
                    'max_daily_lectures' => 'required|integer|min:1|max:12',
                    'capacity_threshold' => 'required|integer|min:0|max:100',
                ],
            ],
            default => abort(404, 'Unknown resource'),
        };
    }

    /**
     * @param  string|null  $id  the row being updated, which its own code may match
     * @return array<string, mixed>
     */
    private function rulesFor(string $resource, array $meta, ?string $id = null): array
    {
        $rules = $meta['rules'];
        if (in_array($resource, self::UNIQUE_CODE, true) && isset($rules['code'])) {
            $rules['code'] = [...(array) explode('|', $rules['code']), Rule::unique($resource, 'code')->ignore($id)];
        }

        return $rules;
    }

    public function index(Request $request): JsonResponse
    {
        $resource = $this->resourceKey($request);
        $m = $this->meta($resource);

        if ($resource === 'rooms') {
            $rows = $this->scopedToFaculty(Room::query()->with('resources'), $request)
                ->orderBy('created_at')
                ->get()
                ->map(fn (Room $room) => $this->formatRoomResponse($room));

            return response()->json($rows->values()->all());
        }

        if ($resource === 'resources') {
            $rows = $this->scopedToFaculty(Resource::query()->with('rooms'), $request)
                ->orderBy('created_at')
                ->get()
                ->map(fn (Resource $item) => $this->formatResourceResponse($item));

            return response()->json($rows->values()->all());
        }

        if ($resource === 'sections') {
            $sections = CourseSection::query()->with('instructors');

            // Narrowed to one term when asked. The retired coordinator endpoint
            // did this and the admin one ignored it, so a caller passing a term
            // was quietly given every section ever created.
            if ($request->filled('semester_id')) {
                $sections->whereIn(
                    'course_id',
                    CourseOffering::query()
                        ->where('semester_id', $request->string('semester_id'))
                        ->select('course_id')
                );
            }

            return response()->json($sections->orderBy('created_at')->get());
        }

        if ($resource === 'faculties') {
            return response()->json(
                Faculty::query()
                    ->withCount([
                        'departments',
                        'departments as active_departments_count' => fn ($q) => $q->where('is_active', true),
                        'courses',
                        'members',
                    ])
                    ->orderBy('code')
                    ->get()
            );
        }

        if ($resource === 'departments') {
            return response()->json(
                Department::query()
                    ->withCount(['courses', 'users as members_count'])
                    ->orderBy('code')
                    ->get()
            );
        }

        $q = $m['model']::query();

        return response()->json($q->orderBy('created_at')->get());
    }

    /**
     * Narrows a room or equipment list to one college when asked for.
     *
     * What belongs to no college is shared, so it stays in every college's
     * list: a faculty that filtered those away would lose the central lecture
     * halls and the store's spare projectors.
     */
    private function scopedToFaculty(Builder $query, Request $request): Builder
    {
        if (! $request->filled('faculty_id')) {
            return $query;
        }

        $facultyId = $request->string('faculty_id')->toString();
        if ($request->boolean('exclude_shared')) {
            return $query->where('faculty_id', $facultyId);
        }

        return $query->where(
            fn ($inner) => $inner->whereNull('faculty_id')->orWhere('faculty_id', $facultyId)
        );
    }

    public function store(Request $request): JsonResponse
    {
        $resource = $this->resourceKey($request);
        $m = $this->meta($resource);

        $data = $request->validate($this->rulesFor($resource, $m));

        if ($resource === 'rooms') {
            $resourceIds = is_array($data['resource_ids'] ?? null) ? $data['resource_ids'] : [];
            unset($data['resource_ids']);
            $this->assertResourcesHaveSpare($resourceIds, null);
            /** @var Room $row */
            $row = Room::query()->create($data);
            $row->resources()->sync($resourceIds);
            AuditLogger::log(
                $request->user(),
                $resource.'.create',
                $m['model'],
                $row->getKey(),
                array_merge($data, ['resource_ids' => is_array($resourceIds) ? $resourceIds : []]),
                $request,
            );

            return response()->json($this->formatRoomResponse($row->fresh()), 201);
        }

        if ($resource === 'resources') {
            $roomIds = is_array($data['room_ids'] ?? null) ? $data['room_ids'] : [];
            unset($data['room_ids']);
            $this->assertStockCoversRooms((int) ($data['quantity'] ?? 0), $roomIds);
            /** @var resource $row */
            $row = Resource::query()->create($data);
            $row->rooms()->sync($roomIds);
            AuditLogger::log(
                $request->user(),
                $resource.'.create',
                $m['model'],
                $row->getKey(),
                array_merge($data, ['room_ids' => $roomIds]),
                $request,
            );

            return response()->json($this->formatResourceResponse($row->fresh()), 201);
        }

        if ($resource === 'sections') {
            $this->assertSectionNameFree((string) $data['course_id'], (string) $data['section_name'], null);
        }

        $row = $m['model']::query()->create($data);
        AuditLogger::log($request->user(), $resource.'.create', $m['model'], $row->getKey(), $data, $request);

        if ($resource === 'sections') {
            /** @var CourseSection $row */
            return response()->json($row->fresh('instructors'), 201);
        }

        return response()->json($row, 201);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $resource = $this->resourceKey($request);
        $m = $this->meta($resource);

        if ($resource === 'rooms') {
            $row = Room::query()->with('resources')->findOrFail($id);

            return response()->json($this->formatRoomResponse($row));
        }

        if ($resource === 'resources') {
            return response()->json(
                $this->formatResourceResponse(Resource::query()->with('rooms')->findOrFail($id))
            );
        }

        if ($resource === 'sections') {
            return response()->json(CourseSection::query()->with('instructors')->findOrFail($id));
        }

        $row = $m['model']::query()->findOrFail($id);

        return response()->json($row);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $resource = $this->resourceKey($request);
        $m = $this->meta($resource);
        $row = $m['model']::query()->findOrFail($id);

        $rules = [];
        foreach ($this->rulesFor($resource, $m, $id) as $k => $r) {
            $rules[$k] = is_array($r) ? ['sometimes', ...$r] : 'sometimes|'.$r;
        }
        $data = $request->validate($rules);

        if ($resource === 'rooms') {
            /** @var Room $row */
            $auditPayload = $data;
            if ($request->has('resource_ids')) {
                $ids = is_array($data['resource_ids'] ?? null) ? $data['resource_ids'] : [];
                unset($data['resource_ids']);
                $this->assertResourcesHaveSpare($ids, (string) $row->id);
                $row->resources()->sync($ids);
            } else {
                unset($data['resource_ids']);
            }
            if ($data !== []) {
                $row->update($data);
            }
            AuditLogger::log($request->user(), $resource.'.update', $m['model'], $id, $auditPayload, $request);

            return response()->json($this->formatRoomResponse($row->fresh()));
        }

        if ($resource === 'resources') {
            /** @var resource $row */
            $auditPayload = $data;
            $syncing = $request->has('room_ids');
            $roomIds = is_array($data['room_ids'] ?? null) ? $data['room_ids'] : [];
            unset($data['room_ids']);

            // The stock has to cover wherever the equipment is installed, whether
            // the rooms or the quantity is what just changed.
            $quantity = array_key_exists('quantity', $data) ? (int) $data['quantity'] : (int) $row->quantity;
            $this->assertStockCoversRooms(
                $quantity,
                $syncing ? $roomIds : $row->rooms()->pluck('rooms.id')->all(),
            );

            if ($data !== []) {
                $row->update($data);
            }
            if ($syncing) {
                $row->rooms()->sync($roomIds);
            }
            AuditLogger::log($request->user(), $resource.'.update', $m['model'], $id, $auditPayload, $request);

            return response()->json($this->formatResourceResponse($row->fresh()));
        }

        if ($resource === 'sections') {
            /** @var CourseSection $row */
            if (array_key_exists('section_name', $data) || array_key_exists('course_id', $data)) {
                $this->assertSectionNameFree(
                    (string) ($data['course_id'] ?? $row->course_id),
                    (string) ($data['section_name'] ?? $row->section_name),
                    (string) $row->id,
                );
            }

            // Lectures placed in the other kind of room cannot stay; published or
            // marked ones refuse the switch.
            $removed = DB::transaction(function () use ($row, $data) {
                $removed = isset($data['section_type'])
                    ? app(CourseStructureService::class)->retypeSection($row, (string) $data['section_type'])
                    : 0;
                $row->update($data);

                return $removed;
            });
            AuditLogger::log($request->user(), $resource.'.update', $m['model'], $id, $data + ['removed_draft_sessions' => $removed], $request);

            return response()->json($row->fresh('instructors')->toArray() + ['removed_draft_sessions' => $removed]);
        }

        $row->update($data);
        AuditLogger::log($request->user(), $resource.'.update', $m['model'], $id, $data, $request);

        return response()->json($row->fresh());
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $resource = $this->resourceKey($request);
        $m = $this->meta($resource);
        $row = $m['model']::query()->findOrFail($id);

        $blocking = $this->structureDependents($resource, $row);
        if ($blocking !== null) {
            return response()->json($blocking, 422);
        }

        $row->delete();
        AuditLogger::log($request->user(), $resource.'.delete', $m['model'], $id, null, $request);

        return response()->json(['deleted' => true]);
    }

    /**
     * Faculties and departments sit above courses, timetables and people: the
     * database would delete all of it without a word. Anything still inside is
     * counted and the deletion refused, so it has to be moved first.
     *
     * @return array<string, mixed>|null the refusal, or null when it may go
     */
    private function structureDependents(string $resource, $row): ?array
    {
        if ($resource === 'faculties') {
            $counts = [
                'departments_count' => (int) $row->departments()->count(),
                'courses_count' => (int) $row->courses()->count(),
                'members_count' => (int) $row->members()->count(),
            ];
            // Empty departments go with the faculty; courses and people do not.
            if ($counts['courses_count'] === 0 && $counts['members_count'] === 0) {
                return null;
            }

            return ['message' => 'This faculty still holds courses or members.', 'code' => 'has_dependents'] + $counts;
        }

        if ($resource === 'departments') {
            $counts = [
                'courses_count' => (int) $row->courses()->count(),
                'members_count' => (int) $row->users()->count(),
            ];
            if ($counts['courses_count'] === 0 && $counts['members_count'] === 0) {
                return null;
            }

            return ['message' => 'This department still holds courses or members.', 'code' => 'has_dependents'] + $counts;
        }

        if ($resource === 'sections') {
            // Its lectures, and the students' marks on them, would go with it.
            return app(CourseStructureService::class)->sectionDeletionRefusal($row);
        }

        if ($resource === 'rooms') {
            // schedule_sessions.room_id cascades, so deleting a room would take
            // every lecture placed in it out of the timetable without a word.
            $sessions = (int) DB::table('schedule_sessions')->where('room_id', $row->id)->count();
            if ($sessions === 0) {
                return null;
            }

            return [
                'message' => 'This room still holds scheduled sessions.',
                'code' => 'has_dependents',
                'sessions_count' => $sessions,
                'resources_count' => (int) $row->resources()->count(),
            ];
        }

        if ($resource === 'resources') {
            // room_resources cascades: the equipment would vanish from every
            // room it is installed in, with nothing said about it.
            $rooms = (int) $row->rooms()->count();
            if ($rooms === 0) {
                return null;
            }

            return [
                'message' => 'This resource is still installed in rooms.',
                'code' => 'has_dependents',
                'rooms_count' => $rooms,
            ];
        }

        return null;
    }

    /**
     * Section names are unique within a course. A duplicate used to reach the
     * database index and come back as a server error.
     */
    private function assertSectionNameFree(string $courseId, string $name, ?string $ignoreId): void
    {
        $taken = CourseSection::query()
            ->where('course_id', $courseId)
            ->whereRaw('LOWER(section_name) = ?', [mb_strtolower(trim($name))])
            ->when($ignoreId !== null, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages([
                'section_name' => ['Two sections of a course cannot share a name.'],
            ]);
        }
    }

    /**
     * A piece of equipment cannot be installed in more rooms than there are
     * units of it: one projector cannot be in two rooms at once.
     *
     * @param  list<string>  $roomIds
     */
    private function assertStockCoversRooms(int $quantity, array $roomIds): void
    {
        $needed = count(array_unique($roomIds));
        if ($needed <= $quantity) {
            return;
        }

        throw ValidationException::withMessages([
            'room_ids' => ["Only {$quantity} units exist, which cannot cover {$needed} rooms."],
        ]);
    }

    /**
     * The same stock rule, seen from a room: fitting a room with equipment that
     * is already fully deployed elsewhere would put one unit in two places.
     *
     * @param  list<string>  $resourceIds
     */
    private function assertResourcesHaveSpare(array $resourceIds, ?string $roomId): void
    {
        $wanted = array_values(array_unique($resourceIds));
        if ($wanted === []) {
            return;
        }

        $short = [];
        foreach (Resource::query()->whereIn('id', $wanted)->withCount('rooms')->get() as $item) {
            $installed = (int) $item->rooms_count;
            // Already fitted here, so this room is not a new claim on the stock.
            if ($roomId !== null && $item->rooms()->where('rooms.id', $roomId)->exists()) {
                $installed--;
            }
            if ($installed + 1 > (int) $item->quantity) {
                $short[] = $item->name_en ?: $item->name_ar;
            }
        }

        if ($short !== []) {
            throw ValidationException::withMessages([
                'resource_ids' => ['No spare units left of: '.implode(', ', $short).'.'],
            ]);
        }
    }

    /**
     * The timetable grid every room is measured against: how many slots a week
     * holds, so a room's bookings can be read as a share of the week rather
     * than a bare count.
     *
     * The denominator is time, not a count of places. A lecture is as long as
     * its course needs it to be, so "nine of the thirty-five slots" says
     * nothing about how full a room is; what a room can hold is the open part
     * of the teaching day — the window less whatever a break closes — across
     * the days the week actually teaches.
     *
     * @return array{open_minutes_per_week: int, study_days: int}
     */
    private function weekShape(): array
    {
        if ($this->weekShape !== null) {
            return $this->weekShape;
        }

        $settings = ScheduleSetting::query()->with('breakTimes')->orderBy('created_at')->first();

        $days = $settings
            ? (int) DB::table('schedule_setting_study_days')
                ->where('schedule_setting_id', $settings->id)
                ->where('enabled', true)
                ->count()
            : 0;

        return $this->weekShape = [
            'open_minutes_per_week' => $this->openMinutesPerDay($settings) * $days,
            'study_days' => $days,
        ];
    }

    /** Minutes of one day that no break closes. */
    private function openMinutesPerDay(?ScheduleSetting $settings): int
    {
        if (! $settings) {
            return 0;
        }

        $minutes = static function (?string $value): ?int {
            if (! preg_match('/^(\d{1,2}):(\d{2})/', (string) $value, $match)) {
                return null;
            }

            return ((int) $match[1]) * 60 + (int) $match[2];
        };

        $from = $minutes($settings->day_start);
        $to = $minutes($settings->day_end);
        if ($from === null || $to === null || $to <= $from) {
            return 0;
        }

        $breaks = [];
        foreach ($settings->breakTimes as $row) {
            if (! $row->enabled) {
                continue;
            }
            $start = $minutes($row->start_time);
            $end = $minutes($row->end_time);
            // Only the part of a break that falls inside the teaching day
            // closes anything; the rest is already outside it.
            if ($start !== null && $end !== null && $end > $start) {
                $start = max($start, $from);
                $end = min($end, $to);
                if ($end > $start) {
                    $breaks[] = [$start, $end];
                }
            }
        }

        // Two breaks that overlap close one stretch between them, not two, so
        // they are merged before their minutes are taken off the day.
        usort($breaks, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
        $closed = 0;
        $cursor = $from;
        foreach ($breaks as [$start, $end]) {
            $start = max($start, $cursor);
            if ($end > $start) {
                $closed += $end - $start;
                $cursor = $end;
            }
        }

        return max(0, ($to - $from) - $closed);
    }

    /**
     * How much of the week each room already carries, and how many sections it
     * is too small to hold. Both are computed once for the whole list.
     *
     * @return array{booked: array<string, array{sessions: int, minutes: int}>, oversized: int}
     */
    private function roomLoads(): array
    {
        if ($this->roomLoads !== null) {
            return $this->roomLoads;
        }

        $rows = DB::table('schedule_sessions')->get(['room_id', 'start_time', 'end_time']);
        $booked = [];
        foreach ($rows as $row) {
            $key = (string) $row->room_id;
            if ($key === '') {
                continue;
            }
            $start = strtotime('1970-01-01 '.$row->start_time);
            $end = strtotime('1970-01-01 '.$row->end_time);
            $booked[$key] ??= ['sessions' => 0, 'minutes' => 0];
            $booked[$key]['sessions']++;
            $booked[$key]['minutes'] += max(0, (int) (($end - $start) / 60));
        }

        return $this->roomLoads = [
            'booked' => $booked,
            // The largest section decides whether the biggest class fits anywhere.
            'largest_section' => (int) (DB::table('course_sections')->max('capacity') ?? 0),
            'section_sizes' => DB::table('course_sections')->pluck('capacity')->all(),
        ];
    }

    private function formatRoomResponse(Room $room): array
    {
        $room->loadMissing('resources');
        $base = $room->toArray();
        unset($base['resources']);
        $base['resource_ids'] = $room->resources->pluck('id')->values()->all();

        $week = $this->weekShape();
        $loads = $this->roomLoads();
        $booked = $loads['booked'][(string) $room->id] ?? ['sessions' => 0, 'minutes' => 0];
        $capacity = (int) $room->capacity;

        // Sections this room is simply too small to hold, which is the reason a
        // generator would pass it over however free it looks.
        $tooBig = 0;
        foreach ($loads['section_sizes'] as $size) {
            if ((int) $size > $capacity) {
                $tooBig++;
            }
        }

        $base['sessions_count'] = $booked['sessions'];
        $base['booked_minutes'] = $booked['minutes'];
        $base['open_minutes_per_week'] = $week['open_minutes_per_week'];
        $base['study_days'] = $week['study_days'];
        $base['sections_too_large'] = $tooBig;
        $base['sections_total'] = count($loads['section_sizes']);
        $base['largest_section'] = $loads['largest_section'];

        return $base;
    }

    private function formatResourceResponse(Resource $item): array
    {
        $item->loadMissing('rooms');
        $base = $item->toArray();
        unset($base['rooms']);
        // Where this equipment is installed, and how much of it is still free.
        $base['room_ids'] = $item->rooms->pluck('id')->values()->all();
        $base['rooms_count'] = $item->rooms->count();
        $base['spare_quantity'] = max(0, (int) $item->quantity - $item->rooms->count());

        return $base;
    }
}
