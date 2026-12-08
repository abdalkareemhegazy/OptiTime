<?php

namespace App\Services\System\Imports;

use App\Models\Department;
use App\Models\Faculty;
use App\Models\Import;
use App\Models\Role;
use App\Models\Specialization;
use App\Support\Spreadsheet\XlsxWriter;

/**
 * The spreadsheets the import centre hands out: an empty template per kind
 * (the columns in the reader's language, an example row, an instructions
 * sheet and the codes to use), and the error report of one import.
 */
final class ImportTemplates
{
    /** Field labels in both languages joined by "|", for matching a file's header row. */
    public static function labelIndex(string $type): array
    {
        $fields = array_keys(ImportManager::importer($type)->fields());
        $labels = [];
        foreach ($fields as $field) {
            $labels[$field] = implode('|', array_filter([
                trans('imports.fields.'.$field, [], 'ar'),
                trans('imports.fields.'.$field, [], 'en'),
            ], fn ($l) => $l !== 'imports.fields.'.$field));
        }

        return $labels;
    }

    public static function template(string $type): string
    {
        $importer = ImportManager::importer($type);
        $rtl = app()->getLocale() === 'ar';
        $fields = $importer->fields();

        $headers = array_map(fn ($f) => self::label($f), array_keys($fields));
        $example = array_map(fn ($f) => $f['example'] ?? '', array_values($fields));
        $lists = [];
        foreach (array_values($fields) as $index => $definition) {
            if (! empty($definition['options'])) {
                $lists[$index] = $definition['options'];
            }
        }

        $xlsx = (new XlsxWriter)->sheet(__('imports.types.'.$type), $headers, [$example], $rtl, [], $lists);

        // What each column takes.
        $rows = [];
        foreach ($fields as $key => $definition) {
            $rows[] = [
                self::label($key),
                ($definition['required'] ?? false) ? __('imports.template.required') : __('imports.template.optional'),
                __('imports.hints.'.$key) !== 'imports.hints.'.$key ? __('imports.hints.'.$key) : '',
                isset($definition['options']) ? implode(', ', $definition['options']) : '',
            ];
        }
        $xlsx->sheet(__('imports.template.instructions'), [
            __('imports.template.column'),
            __('imports.template.required_or_optional'),
            __('imports.template.notes'),
            __('imports.template.allowed'),
        ], $rows, $rtl, [0 => 28, 1 => 14, 2 => 70, 3 => 40]);

        // The codes the file may refer to.
        foreach (self::referenceSheets($fields) as $name => [$columns, $data]) {
            $xlsx->sheet($name, $columns, $data, $rtl);
        }

        return $xlsx->toString();
    }

    public static function errorReport(Import $import): string
    {
        $headers = $import->headers ?? [];
        $mapping = $import->column_mapping ?? [];
        $rows = [];
        foreach ($import->errors ?? [] as $error) {
            [$code, $param] = array_pad(explode(':', (string) $error['code'], 2), 2, null);
            $column = (string) ($error['column'] ?? '');
            $fileColumn = $column !== '' && isset($mapping[$column]) && $mapping[$column] !== null
                ? ($headers[$mapping[$column]] ?? '')
                : '';
            $rows[] = [
                (int) $error['row'],
                $column !== '' ? self::label($column) : '',
                $fileColumn,
                __('imports.errors.'.$code, ['value' => $param]),
                (string) ($error['value'] ?? ''),
            ];
        }

        return (new XlsxWriter)->sheet($import->number, [
            __('imports.report.row'),
            __('imports.report.field'),
            __('imports.report.file_column'),
            __('imports.report.problem'),
            __('imports.report.value'),
        ], $rows, app()->getLocale() === 'ar', [0 => 8, 1 => 26, 2 => 26, 3 => 50, 4 => 30])->toString();
    }

    public static function label(string $field): string
    {
        $label = __('imports.fields.'.$field);

        return $label === 'imports.fields.'.$field ? $field : $label;
    }

    /** @return array<string, array{0: list<string>, 1: list<list<string>>}> */
    private static function referenceSheets(array $fields): array
    {
        $ar = app()->getLocale() === 'ar';
        $name = fn ($row) => $ar ? $row->name_ar : ($row->name_en ?: $row->name_ar);
        $sheets = [];
        $columns = [__('imports.template.code'), __('imports.template.name')];

        if (isset($fields['department_code'])) {
            $sheets[__('imports.template.departments')] = [$columns, Department::query()->orderBy('code')->get()->map(fn ($d) => [$d->code, $name($d)])->all()];
        }
        if (isset($fields['faculty_code'])) {
            $sheets[__('imports.template.faculties')] = [$columns, Faculty::query()->orderBy('code')->get()->map(fn ($f) => [$f->code, $name($f)])->all()];
        }
        if (isset($fields['specialization_code'])) {
            $sheets[__('imports.template.specializations')] = [$columns, Specialization::query()->where('is_active', true)->orderBy('code')->get()->map(fn ($s) => [$s->code, $name($s)])->all()];
        }
        if (isset($fields['role_code'])) {
            $sheets[__('imports.template.roles')] = [$columns, Role::query()->where('is_active', true)->whereNotIn('code', UserImporter::EXCLUDED_ROLES)->orderBy('code')->get()->map(fn ($r) => [$r->code, $name($r)])->all()];
        }

        return $sheets;
    }
}
