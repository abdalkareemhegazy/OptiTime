<?php

namespace App\Support\Spreadsheet;

use Illuminate\Support\Carbon;
use XMLReader;
use ZipArchive;

/**
 * Reads the first sheet of an .xlsx workbook, or a .csv file, into rows of
 * strings. Dates come back as `YYYY-MM-DD`, whole numbers without a decimal
 * part (a university number typed into Excel is not `2.0231234E7`), and
 * CSV files saved by Arabic Excel (Windows-1256) are converted to UTF-8.
 *
 * Every row has as many cells as the widest row; blank rows are dropped.
 */
final class SpreadsheetReader
{
    /** Built-in Excel number formats that are dates. */
    private const DATE_FORMATS = [14, 15, 16, 17, 18, 19, 20, 21, 22, 45, 46, 47];

    /** A sheet larger than this is refused rather than read into memory. */
    public const MAX_ROWS = 20000;

    /**
     * @return list<list<string>>
     *
     * @throws \RuntimeException when the file cannot be read ('unreadable') or is too large ('too_many_rows')
     */
    public static function read(string $path, string $extension): array
    {
        $rows = strtolower($extension) === 'csv' ? self::readCsv($path) : self::readXlsx($path);

        $rows = array_values(array_filter($rows, fn (array $row) => implode('', array_map('trim', $row)) !== ''));
        if (count($rows) > self::MAX_ROWS + 1) {
            throw new \RuntimeException('too_many_rows');
        }
        $width = $rows === [] ? 0 : max(array_map('count', $rows));

        return array_map(fn (array $row) => array_pad(array_map(fn ($v) => trim((string) $v), $row), $width, ''), $rows);
    }

    /** @return list<list<string>> */
    private static function readCsv(string $path): array
    {
        $raw = (string) file_get_contents($path);
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        } elseif (! mb_check_encoding($raw, 'UTF-8')) {
            $converted = @iconv('CP1256', 'UTF-8//IGNORE', $raw);
            $raw = $converted !== false ? $converted : mb_convert_encoding($raw, 'UTF-8', 'ISO-8859-1');
        }

        $firstLine = strtok($raw, "\n") ?: '';
        $delimiter = collect([',', ';', "\t"])->sortByDesc(fn ($d) => substr_count($firstLine, $d))->first();

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $raw);
        rewind($handle);
        $rows = [];
        while (($row = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            if ($row === [null]) {
                continue;
            }
            $rows[] = array_map(fn ($v) => (string) $v, $row);
            if (count($rows) > self::MAX_ROWS + 1) {
                break;
            }
        }
        fclose($handle);

        return $rows;
    }

    /** @return list<list<string>> */
    private static function readXlsx(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new \RuntimeException('unreadable');
        }

        try {
            $sheetPath = self::firstSheetPath($zip);
            $strings = self::sharedStrings($zip);
            $dateStyles = self::dateStyles($zip);
            $sheetXml = $zip->getFromName($sheetPath);
            if ($sheetXml === false) {
                throw new \RuntimeException('unreadable');
            }
        } finally {
            $zip->close();
        }

        $reader = new XMLReader;
        if (! $reader->XML($sheetXml, 'UTF-8', LIBXML_NONET | LIBXML_COMPACT)) {
            throw new \RuntimeException('unreadable');
        }

        $rows = [];
        $row = null;
        $cell = null;
        $rowNumber = 0;
        while (@$reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT) {
                switch ($reader->localName) {
                    case 'row':
                        $rowNumber = (int) ($reader->getAttribute('r') ?: $rowNumber + 1);
                        $row = [];
                        if ($reader->isEmptyElement) {
                            $rows[$rowNumber] = [];
                            $row = null;
                        }
                        break;
                    case 'c':
                        $ref = (string) $reader->getAttribute('r');
                        $cell = [
                            'col' => $ref !== '' ? self::columnIndex($ref) : count($row ?? []),
                            'type' => (string) $reader->getAttribute('t'),
                            'style' => (int) $reader->getAttribute('s'),
                            'value' => '',
                        ];
                        if ($reader->isEmptyElement) {
                            $row[$cell['col']] = '';
                            $cell = null;
                        }
                        break;
                    case 'v':
                        if ($cell !== null) {
                            $cell['value'] = $reader->readString();
                        }
                        break;
                    case 't':
                        if ($cell !== null && $cell['type'] === 'inlineStr') {
                            $cell['value'] .= $reader->readString();
                        }
                        break;
                }
            } elseif ($reader->nodeType === XMLReader::END_ELEMENT) {
                if ($reader->localName === 'c' && $cell !== null && $row !== null) {
                    $row[$cell['col']] = self::cellValue($cell, $strings, $dateStyles);
                    $cell = null;
                } elseif ($reader->localName === 'row' && $row !== null) {
                    $rows[$rowNumber] = $row;
                    $row = null;
                    if (count($rows) > self::MAX_ROWS + 1) {
                        throw new \RuntimeException('too_many_rows');
                    }
                }
            }
        }
        $reader->close();

        // Fill gaps: cells and rows Excel left out because they were empty.
        $out = [];
        foreach ($rows as $cells) {
            if ($cells === []) {
                $out[] = [];

                continue;
            }
            $line = array_fill(0, max(array_keys($cells)) + 1, '');
            foreach ($cells as $col => $value) {
                $line[$col] = $value;
            }
            $out[] = $line;
        }

        return $out;
    }

    private static function cellValue(array $cell, array $strings, array $dateStyles): string
    {
        $value = $cell['value'];

        return match ($cell['type']) {
            's' => $strings[(int) $value] ?? '',
            'b' => $value === '1' ? '1' : '0',
            'inlineStr', 'str', 'e' => $value,
            default => self::number($value, in_array($cell['style'], $dateStyles, true)),
        };
    }

    private static function number(string $value, bool $isDate): string
    {
        if ($value === '' || ! is_numeric($value)) {
            return $value;
        }
        if ($isDate) {
            // Excel counts days from 1899-12-30.
            return Carbon::create(1899, 12, 30)->addDays((int) floor((float) $value))->format('Y-m-d');
        }
        $float = (float) $value;
        if (floor($float) === $float && abs($float) < 1e15) {
            return number_format($float, 0, '.', '');
        }

        return rtrim(rtrim(sprintf('%.10F', $float), '0'), '.');
    }

    private static function firstSheetPath(ZipArchive $zip): string
    {
        $workbook = (string) $zip->getFromName('xl/workbook.xml');
        $rels = (string) $zip->getFromName('xl/_rels/workbook.xml.rels');

        // The relationship id of the first sheet, then the file it points to
        // (attributes may come in any order).
        if (preg_match('/<sheet\b[^>]*\br:id="([^"]+)"/', $workbook, $sheet)
            && preg_match_all('/<Relationship\b([^>]*)\/?>/', $rels, $relations)) {
            foreach ($relations[1] as $attributes) {
                if (preg_match('/\bId="'.preg_quote($sheet[1], '/').'"/', $attributes)
                    && preg_match('/\bTarget="([^"]+)"/', $attributes, $target)) {
                    $path = ltrim($target[1], '/');

                    return str_starts_with($path, 'xl/') ? $path : 'xl/'.$path;
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    /** @return list<string> */
    private static function sharedStrings(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if ($xml === false) {
            return [];
        }
        $reader = new XMLReader;
        $reader->XML($xml, 'UTF-8', LIBXML_NONET | LIBXML_COMPACT);
        $strings = [];
        $current = null;
        $inPhonetic = false;
        while (@$reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT) {
                if ($reader->localName === 'si') {
                    $current = '';
                } elseif ($reader->localName === 'rPh') {
                    $inPhonetic = true;
                } elseif ($reader->localName === 't' && $current !== null && ! $inPhonetic) {
                    $current .= $reader->readString();
                }
            } elseif ($reader->nodeType === XMLReader::END_ELEMENT) {
                if ($reader->localName === 'si') {
                    $strings[] = (string) $current;
                    $current = null;
                } elseif ($reader->localName === 'rPh') {
                    $inPhonetic = false;
                }
            }
        }
        $reader->close();

        return $strings;
    }

    /** @return list<int> the cell style indexes that show a date */
    private static function dateStyles(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/styles.xml');
        if ($xml === false) {
            return [];
        }

        $customDates = [];
        if (preg_match_all('/<numFmt\b[^>]*numFmtId="(\d+)"[^>]*formatCode="([^"]*)"/', $xml, $m, PREG_SET_ORDER)) {
            foreach ($m as $fmt) {
                $code = preg_replace('/"[^"]*"|\[[^\]]*\]/', '', html_entity_decode($fmt[2]));
                if (preg_match('/[dy]|m{3,}/i', (string) $code)) {
                    $customDates[] = (int) $fmt[1];
                }
            }
        }

        $styles = [];
        if (preg_match('/<cellXfs\b[^>]*>(.*?)<\/cellXfs>/s', $xml, $xfs)
            && preg_match_all('/<xf\b([^>]*)\/?>/', $xfs[1], $items)) {
            foreach ($items[1] as $index => $attributes) {
                $id = preg_match('/numFmtId="(\d+)"/', $attributes, $n) ? (int) $n[1] : 0;
                if (in_array($id, self::DATE_FORMATS, true) || in_array($id, $customDates, true)) {
                    $styles[] = $index;
                }
            }
        }

        return $styles;
    }

    /** "B12" → 1 */
    private static function columnIndex(string $ref): int
    {
        $letters = preg_replace('/\d+/', '', strtoupper($ref)) ?? 'A';
        $index = 0;
        foreach (str_split($letters) as $char) {
            $index = $index * 26 + (ord($char) - 64);
        }

        return $index - 1;
    }
}
