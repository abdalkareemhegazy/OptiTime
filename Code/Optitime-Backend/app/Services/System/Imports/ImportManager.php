<?php

namespace App\Services\System\Imports;

use App\Exceptions\BusinessRuleException;
use App\Models\Import;
use App\Models\StoredFile;
use App\Models\User;
use App\Services\System\FileStorageService;
use App\Support\Spreadsheet\SpreadsheetReader;
use Illuminate\Support\Facades\DB;

/**
 * Runs an import through its steps (plan: `ImportManager`,
 * `StartImportAction`, `CommitImportAction`):
 *
 *  1. analyse  — read the file, find the header row, suggest which column
 *                feeds which field, show the first rows;
 *  2. validate — check every row with the chosen mapping, without writing;
 *  3. commit   — create (or update) a record per valid row.
 *
 * Commit checks every row again, since the data may have changed since
 * validation. In `all_or_nothing` mode one bad row cancels the whole import;
 * in `valid_only` mode (the default) the bad rows are reported and skipped.
 */
final class ImportManager
{
    /** @var array<string, class-string<Importer>> */
    public const IMPORTERS = [
        'students' => StudentImporter::class,
        'instructors' => InstructorImporter::class,
        'users' => UserImporter::class,
        'courses' => CourseImporter::class,
        'rooms' => RoomImporter::class,
    ];

    public const PREVIEW_ROWS = 10;

    public function __construct(private readonly FileStorageService $files) {}

    public static function importer(string $type): Importer
    {
        $class = self::IMPORTERS[$type] ?? throw BusinessRuleException::of('IMP_TYPE_UNKNOWN', 404);

        return app($class);
    }

    /** @return list<string> the import types this account may run */
    public static function typesFor(User $user): array
    {
        return array_values(array_filter(
            array_keys(self::IMPORTERS),
            fn (string $type) => $user->canPermission(self::importer($type)->permission()),
        ));
    }

    /**
     * Reads the file and fills in headers, row count and a suggested mapping.
     *
     * @param  array<string, string>  $labels  field => translated labels, for matching headers
     * @return array{headers: list<string>, preview: list<list<string>>, mapping: array<string, int|null>}
     */
    public function analyse(Import $import, array $labels = []): array
    {
        $rows = $this->rows($import);
        if (count($rows) < 2) {
            throw BusinessRuleException::of('IMP_EMPTY', 422);
        }

        $headers = array_map('strval', $rows[0]);
        $mapping = self::importer($import->type)->suggestMapping($headers, $labels);
        $import->forceFill([
            'headers' => $headers,
            'column_mapping' => $mapping,
            'total_rows' => count($rows) - 1,
            'status' => Import::UPLOADED,
        ])->save();

        return [
            'headers' => $headers,
            'preview' => array_slice($rows, 1, self::PREVIEW_ROWS),
            'mapping' => $mapping,
        ];
    }

    /**
     * Checks every row with the mapping, without writing anything.
     *
     * @param  array<string, int|null>  $mapping  field => column index
     * @param  array<string, mixed>  $options
     */
    public function validate(Import $import, array $mapping, array $options): Import
    {
        $importer = self::importer($import->type);
        $missing = array_values(array_filter($importer->requiredFields(), fn ($f) => ! isset($mapping[$f]) || $mapping[$f] === null));
        if ($missing !== []) {
            throw BusinessRuleException::of('IMP_MAPPING_INCOMPLETE', 422, details: ['fields' => $missing]);
        }

        [$valid, $skipped, $errors, $total] = $this->walk($import, $importer, $mapping, $options, null);

        $import->forceFill([
            'column_mapping' => $mapping,
            'options' => $options,
            'status' => Import::VALIDATED,
            'total_rows' => $total,
            'valid_rows' => $valid,
            'skipped_rows' => $skipped,
            'failed_rows' => $total - $valid - $skipped,
            'errors' => array_slice($errors, 0, Import::MAX_ERRORS),
        ])->save();

        return $import;
    }

    public function commit(Import $import, User $actor): Import
    {
        if ($import->status !== Import::VALIDATED) {
            throw BusinessRuleException::of('IMP_NOT_VALIDATED', 409);
        }
        $importer = self::importer($import->type);
        $options = $import->options ?? [];
        $allOrNothing = ($options['mode'] ?? 'valid_only') === 'all_or_nothing';

        $import->forceFill(['status' => Import::IMPORTING, 'started_at' => now()])->save();

        $outcome = ['created' => 0, 'updated' => 0];
        try {
            $run = function () use ($import, $importer, $options, $actor, &$outcome, $allOrNothing) {
                $result = $this->walk($import, $importer, $import->column_mapping ?? [], $options, function (array $data, ?\Illuminate\Database\Eloquent\Model $existing, ImportContext $context) use ($importer, $actor, &$outcome) {
                    if ($existing) {
                        $importer->update($existing, $data, $context, $actor);
                        $outcome['updated']++;
                    } else {
                        $importer->create($data, $context, $actor);
                        $outcome['created']++;
                    }
                });
                [, , $errors] = $result;
                if ($allOrNothing && $errors !== []) {
                    throw new ImportRejected($result);
                }

                return $result;
            };

            [$valid, $skipped, $errors, $total] = $allOrNothing ? DB::transaction($run) : $run();

            $import->forceFill([
                'status' => Import::COMPLETED,
                'total_rows' => $total,
                'valid_rows' => $valid,
                'imported_rows' => $outcome['created'],
                'updated_rows' => $outcome['updated'],
                'skipped_rows' => $skipped,
                'failed_rows' => $total - $valid - $skipped,
                'errors' => array_slice($errors, 0, Import::MAX_ERRORS),
                'finished_at' => now(),
            ])->save();
        } catch (ImportRejected $rejected) {
            [$valid, $skipped, $errors, $total] = $rejected->result;
            $import->forceFill([
                'status' => Import::FAILED,
                'total_rows' => $total,
                'valid_rows' => $valid,
                'imported_rows' => 0,
                'updated_rows' => 0,
                'skipped_rows' => $skipped,
                'failed_rows' => $total - $valid - $skipped,
                'errors' => array_slice($errors, 0, Import::MAX_ERRORS),
                'finished_at' => now(),
            ])->save();
        } catch (\Throwable $e) {
            report($e);
            $import->forceFill([
                'status' => Import::FAILED,
                'imported_rows' => $allOrNothing ? 0 : $outcome['created'],
                'updated_rows' => $allOrNothing ? 0 : $outcome['updated'],
                'finished_at' => now(),
            ])->save();
        }

        return $import->refresh();
    }

    /**
     * Goes through the rows: checks each, and hands the good ones to $write.
     *
     * @return array{0: int, 1: int, 2: list<array{row: int, column: string, code: string}>, 3: int} valid, skipped, errors, total
     */
    private function walk(Import $import, Importer $importer, array $mapping, array $options, ?callable $write): array
    {
        $rows = $this->rows($import);
        array_shift($rows);

        $context = new ImportContext($options);
        $importer->prepare($context);
        $update = $context->updatesExisting() && $importer->supportsUpdate();

        $valid = 0;
        $skipped = 0;
        $errors = [];
        foreach ($rows as $i => $cells) {
            $rowNumber = $i + 2; // the header is row 1
            $values = [];
            foreach ($importer->fields() as $field => $definition) {
                $index = $mapping[$field] ?? null;
                $values[$field] = $index === null ? '' : trim((string) ($cells[(int) $index] ?? ''));
            }

            [$data, $rowErrors] = $importer->check($values, $context);

            // The same key twice in one file: the later row is the problem.
            foreach ($this->keysOf($importer, $data) as $name => $key) {
                $earlier = $context->seen($name, (string) $key, $rowNumber);
                if ($earlier !== null && ! isset($rowErrors[$name])) {
                    $rowErrors[$name] = 'duplicate_in_file:'.$earlier;
                }
            }

            $existing = $rowErrors === [] ? $importer->existing($data, $context) : null;
            if ($rowErrors === [] && $existing && ! $update) {
                $skipped++;

                continue;
            }

            if ($rowErrors !== []) {
                foreach ($rowErrors as $column => $code) {
                    $errors[] = ['row' => $rowNumber, 'column' => $column, 'code' => $code, 'value' => mb_substr($values[$column] ?? '', 0, 120)];
                }

                continue;
            }

            if ($write !== null) {
                try {
                    DB::transaction(fn () => $write($data, $existing, $context));
                } catch (ImportRejected $e) {
                    throw $e;
                } catch (\Throwable $e) {
                    report($e);
                    $errors[] = ['row' => $rowNumber, 'column' => '', 'code' => 'write_failed', 'value' => ''];

                    continue;
                }
            }
            $valid++;
        }

        return [$valid, $skipped, $errors, count($rows)];
    }

    /** The values that must not repeat within one file. @return array<string, string> column => value */
    private function keysOf(Importer $importer, array $data): array
    {
        // Data key => the column a repeat is reported on.
        $columns = ['email' => 'email', 'university_number' => 'university_number', 'username' => 'username', 'code_key' => 'code', 'room_key' => 'name_ar'];
        $keys = [];
        foreach ($columns as $name => $column) {
            if (! empty($data[$name])) {
                $keys[$column] = (string) $data[$name];
            }
        }

        return $keys;
    }

    /** @return list<list<string>> */
    private function rows(Import $import): array
    {
        // The full row: a caller may have loaded the relation with a few columns only.
        $file = $import->file_id ? StoredFile::query()->find($import->file_id) : null;
        if ($file === null) {
            throw BusinessRuleException::of('IMP_UNREADABLE', 422);
        }
        try {
            return SpreadsheetReader::read($this->files->absolutePath($file), (string) $file->extension);
        } catch (\RuntimeException $e) {
            throw BusinessRuleException::of(
                $e->getMessage() === 'too_many_rows' ? 'IMP_TOO_MANY_ROWS' : 'IMP_UNREADABLE',
                422,
                ['max_rows' => SpreadsheetReader::MAX_ROWS],
                ['max_rows' => SpreadsheetReader::MAX_ROWS],
            );
        }
    }
}
