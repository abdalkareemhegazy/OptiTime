<?php

namespace App\Support\Spreadsheet;

use ZipArchive;

/**
 * Writes a plain .xlsx workbook: text and numbers, a bold frozen header row,
 * column widths, right-to-left sheets and drop-down lists. Enough for import
 * templates, error reports and list exports without a spreadsheet library.
 *
 *   $xlsx = (new XlsxWriter)->sheet('Students', $headers, $rows, rtl: true);
 *   $bytes = $xlsx->toString();
 */
final class XlsxWriter
{
    /** @var list<array{name: string, headers: list<string>, rows: iterable, rtl: bool, widths: array<int,int>, lists: array<int, list<string>>}> */
    private array $sheets = [];

    /**
     * @param  list<string>  $headers
     * @param  iterable<list<mixed>>  $rows
     * @param  array<int, int>  $widths  column index (0-based) => width in characters
     * @param  array<int, list<string>>  $lists  column index => allowed values (a drop-down on rows 2…1000)
     */
    public function sheet(string $name, array $headers, iterable $rows, bool $rtl = false, array $widths = [], array $lists = []): self
    {
        $this->sheets[] = [
            'name' => $this->sheetName($name),
            'headers' => array_values($headers),
            'rows' => $rows,
            'rtl' => $rtl,
            'widths' => $widths,
            'lists' => $lists,
        ];

        return $this;
    }

    public function toString(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        try {
            $this->save($path);

            return (string) file_get_contents($path);
        } finally {
            @unlink($path);
        }
    }

    public function save(string $path): void
    {
        if ($this->sheets === []) {
            $this->sheet('Sheet1', [], []);
        }

        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Cannot write the workbook.');
        }

        $count = count($this->sheets);
        $zip->addFromString('[Content_Types].xml', $this->contentTypes($count));
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/workbook.xml', $this->workbook());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRels($count));
        $zip->addFromString('xl/styles.xml', $this->styles());
        foreach ($this->sheets as $i => $sheet) {
            $zip->addFromString('xl/worksheets/sheet'.($i + 1).'.xml', $this->worksheet($sheet));
        }
        $zip->close();
    }

    private function worksheet(array $sheet): string
    {
        $columns = max(count($sheet['headers']), 1);
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheetViews><sheetView workbookViewId="0"'.($sheet['rtl'] ? ' rightToLeft="1"' : '').'>'
            .($sheet['headers'] !== [] ? '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>' : '')
            .'</sheetView></sheetViews>';

        $xml .= '<cols>';
        for ($c = 0; $c < $columns; $c++) {
            $width = $sheet['widths'][$c] ?? max(12, min(45, mb_strlen((string) ($sheet['headers'][$c] ?? '')) + 6));
            $xml .= '<col min="'.($c + 1).'" max="'.($c + 1).'" width="'.$width.'" customWidth="1"/>';
        }
        $xml .= '</cols><sheetData>';

        $r = 1;
        if ($sheet['headers'] !== []) {
            $xml .= $this->row($r++, $sheet['headers'], 1);
        }
        foreach ($sheet['rows'] as $row) {
            $xml .= $this->row($r++, array_values((array) $row), 0);
        }
        $xml .= '</sheetData>';

        if ($sheet['lists'] !== []) {
            $xml .= '<dataValidations count="'.count($sheet['lists']).'">';
            foreach ($sheet['lists'] as $c => $values) {
                $letter = self::column((int) $c);
                $formula = '"'.str_replace('"', '""', implode(',', $values)).'"';
                $xml .= '<dataValidation type="list" allowBlank="1" showErrorMessage="1" sqref="'.$letter.'2:'.$letter.'1000">'
                    .'<formula1>'.$this->escape($formula).'</formula1></dataValidation>';
            }
            $xml .= '</dataValidations>';
        }

        return $xml.'</worksheet>';
    }

    /** @param  list<mixed>  $values */
    private function row(int $r, array $values, int $style): string
    {
        $xml = '<row r="'.$r.'">';
        foreach ($values as $c => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $ref = self::column($c).$r;
            $s = $style ? ' s="'.$style.'"' : '';
            if (is_bool($value)) {
                $xml .= '<c r="'.$ref.'" t="b"'.$s.'><v>'.($value ? 1 : 0).'</v></c>';
            } elseif ((is_int($value) || is_float($value)) && is_finite((float) $value)) {
                $xml .= '<c r="'.$ref.'"'.$s.'><v>'.$value.'</v></c>';
            } else {
                $xml .= '<c r="'.$ref.'" t="inlineStr"'.$s.'><is><t xml:space="preserve">'.$this->escape((string) $value).'</t></is></c>';
            }
        }

        return $xml.'</row>';
    }

    /** 0 → A, 25 → Z, 26 → AA. */
    public static function column(int $index): string
    {
        $letters = '';
        $index++;
        while ($index > 0) {
            $mod = ($index - 1) % 26;
            $letters = chr(65 + $mod).$letters;
            $index = intdiv($index - $mod - 1, 26);
        }

        return $letters;
    }

    private function workbook(): string
    {
        $sheets = '';
        foreach ($this->sheets as $i => $sheet) {
            $sheets .= '<sheet name="'.$this->escape($sheet['name']).'" sheetId="'.($i + 1).'" r:id="rId'.($i + 1).'"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'.$sheets.'</sheets></workbook>';
    }

    private function workbookRels(int $count): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        for ($i = 1; $i <= $count; $i++) {
            $xml .= '<Relationship Id="rId'.$i.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$i.'.xml"/>';
        }

        return $xml.'<Relationship Id="rId'.($count + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';
    }

    private function contentTypes(int $count): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        for ($i = 1; $i <= $count; $i++) {
            $xml .= '<Override PartName="/xl/worksheets/sheet'.$i.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return $xml.'</Types>';
    }

    /** Style 0 = normal, 1 = bold header on a light fill. */
    private function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFE8EEF9"/><bgColor indexed="64"/></patternFill></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs>'
            .'</styleSheet>';
    }

    private function sheetName(string $name): string
    {
        $name = preg_replace('/[\[\]\*\?\/\\\\:]/u', ' ', $name) ?? 'Sheet';

        return mb_substr(trim($name) !== '' ? trim($name) : 'Sheet', 0, 31);
    }

    private function escape(string $value): string
    {
        // XML 1.0 forbids most control characters, even escaped.
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value) ?? '';

        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
