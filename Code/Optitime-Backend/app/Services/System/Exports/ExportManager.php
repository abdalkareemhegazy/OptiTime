<?php

namespace App\Services\System\Exports;

use App\Exceptions\BusinessRuleException;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Export;
use App\Models\Instructor;
use App\Models\Room;
use App\Models\Student;
use App\Models\User;
use App\Services\System\FileStorageService;
use App\Services\System\NumberSequenceService;
use App\Services\System\SettingsService;
use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * The export centre (plan: `ExportManager`, `CreateExportAction`).
 *
 * Each kind of export names the permission that lets someone see the same
 * list on screen, its columns (translated in the requester's language), and
 * how to read its rows with the filters it accepts. The file is kept for the
 * hours the setting allows, then removed.
 */
final class ExportManager
{
    public const FORMATS = ['xlsx', 'csv'];

    /** @return array<string, array{permission: string, columns: list<string>, filters: list<string>}> */
    public static function definitions(): array
    {
        return [
            'users' => [
                'permission' => 'users.view',
                'columns' => ['full_name', 'name_en', 'email', 'username', 'phone', 'role', 'department', 'status', 'last_login_at', 'created_at'],
                'filters' => ['status', 'role_id', 'department_id'],
            ],
            'students' => [
                'permission' => 'users.view',
                'columns' => ['university_number', 'full_name', 'name_en', 'email', 'phone', 'department', 'year_level', 'completed_hours', 'study_status', 'status'],
                'filters' => ['department_id', 'study_status', 'year_level'],
            ],
            'instructors' => [
                'permission' => 'instructors.view',
                'columns' => ['full_name', 'name_en', 'email', 'phone', 'department', 'specialization', 'min_work_hours_per_week', 'max_work_hours_per_week', 'status'],
                'filters' => ['department_id', 'specialization_id'],
            ],
            'courses' => [
                'permission' => 'courses.view',
                'columns' => ['code', 'name_ar', 'name_en', 'department', 'required_hours', 'room_consumed_hours', 'lab_consumed_hours', 'sections_count'],
                'filters' => ['department_id'],
            ],
            'rooms' => [
                'permission' => 'rooms.view',
                'columns' => ['name_ar', 'name_en', 'faculty', 'type', 'capacity', 'location_ar', 'location_en', 'status'],
                'filters' => ['faculty_id', 'type', 'status'],
            ],
            'audit_logs' => [
                'permission' => 'audit_logs.view',
                'columns' => ['created_at', 'user', 'action', 'description', 'entity', 'entity_id', 'ip'],
                'filters' => ['from', 'to', 'user_id', 'action'],
            ],
        ];
    }

    public function __construct(
        private readonly FileStorageService $files,
        private readonly NumberSequenceService $numbers,
        private readonly SettingsService $settings,
    ) {}

    /** @return list<string> */
    public static function typesFor(User $user): array
    {
        return array_keys(array_filter(self::definitions(), fn (array $d) => $user->canPermission($d['permission'])));
    }

    /**
     * Makes the file now and keeps it for the setting's hours.
     *
     * @param  array<string, mixed>  $params
     */
    public function create(string $type, string $format, array $params, User $user): Export
    {
        $definition = self::definitions()[$type] ?? throw BusinessRuleException::of('EXP_TYPE_UNKNOWN', 404);
        if (! $user->canPermission($definition['permission'])) {
            throw BusinessRuleException::of('GEN_FORBIDDEN', 403, details: ['permission' => $definition['permission']]);
        }

        $params = array_intersect_key($params, array_flip($definition['filters']));
        $export = Export::query()->create([
            'number' => $this->numbers->next('export'),
            'type' => $type,
            'format' => $format,
            'params' => $params,
            'status' => Export::PROCESSING,
            'created_by' => $user->id,
            'started_at' => now(),
        ]);

        try {
            $headers = array_map(fn ($c) => self::columnLabel($type, $c), $definition['columns']);
            $rows = [];
            foreach ($this->rows($type, $params) as $row) {
                $rows[] = array_map(fn ($c) => $row[$c] ?? '', $definition['columns']);
            }

            $bytes = $format === 'csv'
                ? self::csv($headers, $rows)
                : (new XlsxWriter)->sheet(__('exports.types.'.$type), $headers, $rows, app()->getLocale() === 'ar')->toString();
            $name = Str::slug($type, '-').'-'.now()->format('Y-m-d-His').'.'.$format;
            $file = $this->files->storeContents($bytes, $name, $user, 'export', $export);

            $export->forceFill([
                'status' => Export::READY,
                'file_id' => $file->id,
                'rows_count' => count($rows),
                'expires_at' => now()->addHours((int) $this->settings->get('exports.keep_hours')),
                'finished_at' => now(),
            ])->save();
        } catch (\Throwable $e) {
            report($e);
            $export->forceFill([
                'status' => Export::FAILED,
                'error' => Str::limit(class_basename($e), 200),
                'finished_at' => now(),
            ])->save();
        }

        return $export->refresh();
    }

    /** Removes the files of exports past their keeping period. */
    public function expire(): int
    {
        $expired = Export::query()->where('status', Export::READY)->where('expires_at', '<', now())->with('file')->get();
        foreach ($expired as $export) {
            if ($export->file) {
                $this->files->delete($export->file);
            }
            $export->forceFill(['status' => Export::EXPIRED])->save();
        }

        return $expired->count();
    }

    public static function columnLabel(string $type, string $column): string
    {
        foreach (['exports.columns.'.$type.'.'.$column, 'exports.columns.'.$column, 'imports.fields.'.$column] as $key) {
            $label = __($key);
            if ($label !== $key) {
                return $label;
            }
        }

        return $column;
    }

    /** CSV that Excel opens in UTF-8, with formulas neutralised. */
    public static function csv(array $headers, array $rows): string
    {
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        foreach (array_merge([$headers], $rows) as $row) {
            fputcsv($out, array_map(function ($v) {
                $v = (string) ($v ?? '');

                // A cell starting with = + - @ would run as a formula in a spreadsheet.
                return preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v;
            }, $row), ',', '"', '');
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        return $csv;
    }

    /** @return iterable<array<string, mixed>> */
    private function rows(string $type, array $p): iterable
    {
        $ar = app()->getLocale() === 'ar';
        $name = fn ($model) => $model ? ($ar ? ($model->name_ar ?? $model->full_name ?? '') : ($model->name_en ?: ($model->name_ar ?? $model->full_name ?? ''))) : '';
        $date = fn ($value) => $value ? $value->timezone(config('app.timezone'))->format('Y-m-d H:i') : '';
        $status = fn (?string $s) => $s ? self::valueLabel('status', $s) : '';

        switch ($type) {
            case 'users':
                $query = User::query()->with(['role:id,name_ar,name_en', 'department:id,name_ar,name_en'])
                    ->when($p['status'] ?? null, fn (Builder $q, $v) => $q->where('status', $v))
                    ->when($p['role_id'] ?? null, fn (Builder $q, $v) => $q->where('role_id', $v))
                    ->when($p['department_id'] ?? null, fn (Builder $q, $v) => $q->where('department_id', $v))
                    ->orderBy('full_name');
                foreach ($query->cursor() as $u) {
                    yield [
                        'full_name' => $u->full_name, 'name_en' => $u->name_en, 'email' => $u->email, 'username' => $u->username,
                        'phone' => $u->phone, 'role' => $name($u->role), 'department' => $name($u->department),
                        'status' => $status($u->status), 'last_login_at' => $date($u->last_login_at), 'created_at' => $date($u->created_at),
                    ];
                }
                break;

            case 'students':
                $query = Student::query()->with(['user.department:id,name_ar,name_en'])
                    ->when($p['department_id'] ?? null, fn (Builder $q, $v) => $q->whereHas('user', fn ($u) => $u->where('department_id', $v)))
                    ->when($p['study_status'] ?? null, fn (Builder $q, $v) => $q->where('study_status', $v))
                    ->when($p['year_level'] ?? null, fn (Builder $q, $v) => $q->where('year_level', (int) $v))
                    ->orderBy('university_number');
                foreach ($query->cursor() as $s) {
                    yield [
                        'university_number' => $s->university_number, 'full_name' => $s->user?->full_name, 'name_en' => $s->user?->name_en,
                        'email' => $s->user?->email, 'phone' => $s->user?->phone, 'department' => $name($s->user?->department),
                        'year_level' => $s->year_level, 'completed_hours' => $s->completed_hours,
                        'study_status' => self::valueLabel('study_status', (string) $s->study_status), 'status' => $status($s->user?->status),
                    ];
                }
                break;

            case 'instructors':
                $query = Instructor::query()->with(['user.department:id,name_ar,name_en', 'specialization:id,name_ar,name_en'])
                    ->when($p['department_id'] ?? null, fn (Builder $q, $v) => $q->whereHas('user', fn ($u) => $u->where('department_id', $v)))
                    ->when($p['specialization_id'] ?? null, fn (Builder $q, $v) => $q->where('specialization_id', $v));
                foreach ($query->cursor() as $i) {
                    yield [
                        'full_name' => $i->user?->full_name, 'name_en' => $i->user?->name_en, 'email' => $i->user?->email, 'phone' => $i->user?->phone,
                        'department' => $name($i->user?->department), 'specialization' => $name($i->specialization),
                        'min_work_hours_per_week' => $i->min_work_hours_per_week, 'max_work_hours_per_week' => $i->max_work_hours_per_week,
                        'status' => $status($i->user?->status),
                    ];
                }
                break;

            case 'courses':
                $query = Course::query()->with('department:id,name_ar,name_en')->withCount('sections')
                    ->when($p['department_id'] ?? null, fn (Builder $q, $v) => $q->where('department_id', $v))
                    ->orderBy('code');
                foreach ($query->cursor() as $c) {
                    yield [
                        'code' => $c->code, 'name_ar' => $c->name_ar, 'name_en' => $c->name_en, 'department' => $name($c->department),
                        'required_hours' => $c->required_hours, 'room_consumed_hours' => $c->room_consumed_hours,
                        'lab_consumed_hours' => $c->lab_consumed_hours, 'sections_count' => $c->sections_count,
                    ];
                }
                break;

            case 'rooms':
                $query = Room::query()->with('faculty:id,name_ar,name_en')
                    ->when($p['faculty_id'] ?? null, fn (Builder $q, $v) => $q->where('faculty_id', $v))
                    ->when($p['type'] ?? null, fn (Builder $q, $v) => $q->where('type', $v))
                    ->when($p['status'] ?? null, fn (Builder $q, $v) => $q->where('status', $v))
                    ->orderBy('name_ar');
                foreach ($query->cursor() as $r) {
                    yield [
                        'name_ar' => $r->name_ar, 'name_en' => $r->name_en, 'faculty' => $r->faculty ? $name($r->faculty) : __('exports.values.shared'),
                        'type' => self::valueLabel('room_type', (string) $r->type), 'capacity' => $r->capacity,
                        'location_ar' => $r->location_ar, 'location_en' => $r->location_en, 'status' => self::valueLabel('room_status', (string) $r->status),
                    ];
                }
                break;

            case 'audit_logs':
                $query = AuditLog::query()->with('actor:id,full_name,name_en')
                    ->when($p['from'] ?? null, fn (Builder $q, $v) => $q->where('created_at', '>=', $v))
                    ->when($p['to'] ?? null, fn (Builder $q, $v) => $q->where('created_at', '<=', $v))
                    ->when($p['user_id'] ?? null, fn (Builder $q, $v) => $q->where('actor_user_id', $v))
                    ->when($p['action'] ?? null, fn (Builder $q, $v) => $q->where('event_type', $v))
                    ->orderByDesc('created_at')
                    ->limit(50000);
                foreach ($query->cursor() as $a) {
                    yield [
                        'created_at' => $date($a->created_at), 'user' => $a->actor ? $name($a->actor) : '', 'action' => $a->event_type,
                        'entity' => $a->target_table, 'entity_id' => $a->target_id, 'ip' => $a->ip_address,
                        'description' => $a->description,
                    ];
                }
                break;
        }
    }

    private static function valueLabel(string $group, string $value): string
    {
        $key = 'exports.values.'.$group.'.'.$value;
        $label = __($key);

        return $label === $key ? $value : $label;
    }
}
