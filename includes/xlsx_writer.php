<?php
declare(strict_types=1);

/**
 * Pure-PHP multi-sheet XLSX (Office Open XML) generator using ZipArchive.
 * Zero external libraries required — works offline on XAMPP PHP 8+.
 */
class SimpleXlsxWriter
{
    /** @var array<int, array{name:string, rows:array<int, array<int, mixed>>, colWidths:array<int, float>}> */
    private array $sheets = [];

    public function addSheet(string $name, array $rows, array $colWidths = []): void
    {
        $clean = preg_replace('/[\\\\\\/\\?\\*\\[\\]:]/', ' ', trim($name)) ?: 'Sheet';
        $clean = mb_substr($clean, 0, 31, 'UTF-8');
        $this->sheets[] = [
            'name' => $clean,
            'rows' => $rows,
            'colWidths' => $colWidths,
        ];
    }

    public function output(string $filename): void
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('Ekstensi PHP ZipArchive tidak aktif.');
        }

        $tmpFile = tempnam(sys_get_temp_dir(), 'xlsx_');
        if ($tmpFile === false) {
            throw new RuntimeException('Tidak dapat membuat file sementara XLSX.');
        }

        $zip = new ZipArchive();
        if ($zip->open($tmpFile, ZipArchive::OVERWRITE) !== true) {
            @unlink($tmpFile);
            throw new RuntimeException('Gagal menginisialisasi arsip XLSX.');
        }

        $zip->addFromString('[Content_Types].xml', $this->buildContentTypes());
        $zip->addFromString('_rels/.rels', $this->buildRootRels());
        $zip->addFromString('xl/workbook.xml', $this->buildWorkbook());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->buildWorkbookRels());
        $zip->addFromString('xl/styles.xml', $this->buildStyles());

        foreach ($this->sheets as $i => $sheet) {
            $zip->addFromString('xl/worksheets/sheet' . ($i + 1) . '.xml', $this->buildWorksheet($sheet));
        }

        $zip->close();

        $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename) ?: 'export.xlsx';
        if (!str_ends_with(strtolower($safeName), '.xlsx')) {
            $safeName .= '.xlsx';
        }

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $safeName . '"');
        header('Content-Length: ' . filesize($tmpFile));
        header('Cache-Control: max-age=0');
        readfile($tmpFile);
        @unlink($tmpFile);
        exit;
    }

    private function xmlEsc(string $text): string
    {
        return htmlspecialchars(
            preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text) ?? '',
            ENT_XML1 | ENT_COMPAT,
            'UTF-8'
        );
    }

    private function colLetter(int $index): string
    {
        $letter = '';
        $n = $index + 1;
        while ($n > 0) {
            $rem = ($n - 1) % 26;
            $letter = chr(65 + $rem) . $letter;
            $n = intdiv($n - 1, 26);
        }
        return $letter;
    }

    private function buildContentTypes(): string
    {
        $overrides = '';
        foreach ($this->sheets as $i => $_) {
            $overrides .= '<Override PartName="/xl/worksheets/sheet' . ($i + 1) . '.xml" '
                . 'ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . $overrides
            . '</Types>';
    }

    private function buildRootRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private function buildWorkbook(): string
    {
        $sheetsXml = '';
        foreach ($this->sheets as $i => $sheet) {
            $id = $i + 1;
            $sheetsXml .= '<sheet name="' . $this->xmlEsc($sheet['name']) . '" sheetId="' . $id . '" r:id="rId' . $id . '"/>';
        }
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>' . $sheetsXml . '</sheets>'
            . '</workbook>';
    }

    private function buildWorkbookRels(): string
    {
        $rels = '';
        foreach ($this->sheets as $i => $_) {
            $id = $i + 1;
            $rels .= '<Relationship Id="rId' . $id . '" '
                . 'Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" '
                . 'Target="worksheets/sheet' . $id . '.xml"/>';
        }
        $styleId = count($this->sheets) + 1;
        $rels .= '<Relationship Id="rId' . $styleId . '" '
            . 'Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" '
            . 'Target="styles.xml"/>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . $rels
            . '</Relationships>';
    }

    private function buildStyles(): string
    {
        // style 0: default, style 1: header (bold white on teal), style 2: title (bold 14pt),
        // style 3: bordered text, style 4: bordered number, style 5: bold total row
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="4">'
            . '<font><sz val="10"/><name val="Calibri"/><color rgb="FF0F172A"/></font>'
            . '<font><b/><sz val="10"/><name val="Calibri"/><color rgb="FFFFFFFF"/></font>'
            . '<font><b/><sz val="14"/><name val="Calibri"/><color rgb="FF0F766E"/></font>'
            . '<font><b/><sz val="10"/><name val="Calibri"/><color rgb="FF0F172A"/></font>'
            . '</fonts>'
            . '<fills count="4">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF0F766E"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFF0FDFA"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="2">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border>'
            . '<left style="thin"><color rgb="FFCBD5E1"/></left>'
            . '<right style="thin"><color rgb="FFCBD5E1"/></right>'
            . '<top style="thin"><color rgb="FFCBD5E1"/></top>'
            . '<bottom style="thin"><color rgb="FFCBD5E1"/></bottom>'
            . '<diagonal/></border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="6">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="49" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            . '<xf numFmtId="3" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="3" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            . '</cellXfs>'
            . '</styleSheet>';
    }

    private function buildWorksheet(array $sheet): string
    {
        $colsXml = '';
        if (!empty($sheet['colWidths'])) {
            $colsXml = '<cols>';
            foreach ($sheet['colWidths'] as $i => $w) {
                $colNum = $i + 1;
                $colsXml .= '<col min="' . $colNum . '" max="' . $colNum . '" width="' . number_format((float)$w, 2, '.', '') . '" customWidth="1"/>';
            }
            $colsXml .= '</cols>';
        }

        $rowsXml = '';
        foreach ($sheet['rows'] as $rIdx => $rowSpec) {
            $rowNum = $rIdx + 1;
            $rowStyle = null;
            $cells = $rowSpec;
            if (is_array($rowSpec) && array_key_exists('_style', $rowSpec) && array_key_exists('_cells', $rowSpec)) {
                $rowStyle = (int)$rowSpec['_style'];
                $cells = $rowSpec['_cells'];
            }
            $heightAttr = ($rowStyle === 1) ? ' ht="22" customHeight="1"' : '';
            $rowsXml .= '<row r="' . $rowNum . '"' . $heightAttr . '>';
            foreach ($cells as $cIdx => $cell) {
                $ref = $this->colLetter($cIdx) . $rowNum;
                $s = $rowStyle;
                $val = $cell;
                $isNumber = false;
                if (is_array($cell) && array_key_exists('v', $cell)) {
                    $val = $cell['v'];
                    $s = $cell['s'] ?? $rowStyle;
                    $isNumber = !empty($cell['n']);
                } elseif (is_int($cell) || is_float($cell)) {
                    $isNumber = true;
                }

                $styleAttr = ($s !== null) ? ' s="' . (int)$s . '"' : '';
                if ($val === null || $val === '') {
                    if ($styleAttr !== '') {
                        $rowsXml .= '<c r="' . $ref . '"' . $styleAttr . '/>';
                    }
                    continue;
                }

                if ($isNumber && is_numeric($val)) {
                    $rowsXml .= '<c r="' . $ref . '"' . $styleAttr . '><v>' . $val . '</v></c>';
                } else {
                    $rowsXml .= '<c r="' . $ref . '"' . $styleAttr . ' t="inlineStr"><is><t xml:space="preserve">'
                        . $this->xmlEsc((string)$val) . '</t></is></c>';
                }
            }
            $rowsXml .= '</row>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . $colsXml
            . '<sheetData>' . $rowsXml . '</sheetData>'
            . '</worksheet>';
    }
}
