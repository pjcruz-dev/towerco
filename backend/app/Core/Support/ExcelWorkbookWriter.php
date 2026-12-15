<?php

declare(strict_types=1);

namespace App\Core\Support;

use ZipArchive;

/**
 * Minimal multi-sheet XLSX writer (Office Open XML) without external dependencies.
 */
final class ExcelWorkbookWriter
{
    /** @var list<array{name: string, rows: list<list<string|int|float|null>>, header_rows: int, header_heights: list<int>}> */
    private array $sheets = [];

    /**
     * @param  list<list<string|int|float|null>>  $rows
     * @param  array{header_rows?: int, header_heights?: list<int>}  $options
     */
    public function addSheet(string $name, array $rows, array $options = []): void
    {
        $heights = [];
        foreach ($options['header_heights'] ?? [] as $height) {
            $heights[] = (int) $height;
        }

        $this->sheets[] = [
            'name' => mb_substr($name, 0, 31),
            'rows' => $rows,
            'header_rows' => max(0, (int) ($options['header_rows'] ?? 0)),
            'header_heights' => $heights,
            'freeze_rows' => max(0, (int) ($options['freeze_rows'] ?? 0)),
            'freeze_cols' => max(0, (int) ($options['freeze_cols'] ?? 0)),
            'autofilter_row' => max(0, (int) ($options['autofilter_row'] ?? 0)),
            'merges' => is_array($options['merges'] ?? null) ? array_values($options['merges']) : [],
        ];
    }

    public function toBinaryString(): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'toweros-xlsx-');
        if ($tmp === false) {
            throw new \RuntimeException('Unable to create temporary XLSX file.');
        }

        $path = $tmp.'.xlsx';
        @unlink($tmp);

        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Unable to open XLSX archive.');
        }

        $sheetCount = count($this->sheets);
        $styles = $this->styleTable();
        $contentTypes = ['<?xml version="1.0" encoding="UTF-8" standalone="yes"?>',
            '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">',
            '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>',
            '<Default Extension="xml" ContentType="application/xml"/>',
            '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>',
            '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>',
        ];

        for ($i = 1; $i <= $sheetCount; $i++) {
            $contentTypes[] = sprintf(
                '<Override PartName="/xl/worksheets/sheet%d.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>',
                $i,
            );
        }

        $contentTypes[] = '</Types>';
        $zip->addFromString('[Content_Types].xml', implode('', $contentTypes));

        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');

        $workbookRels = ['<?xml version="1.0" encoding="UTF-8" standalone="yes"?>',
            '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">',
        ];
        $workbookSheets = ['<?xml version="1.0" encoding="UTF-8" standalone="yes"?>',
            '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">',
            '<sheets>',
        ];

        foreach ($this->sheets as $index => $sheet) {
            $sheetNumber = $index + 1;
            $rid = 'rId'.$sheetNumber;
            $workbookRels[] = sprintf(
                '<Relationship Id="%s" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet%d.xml"/>',
                $rid,
                $sheetNumber,
            );
            $escapedName = htmlspecialchars($sheet['name'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $workbookSheets[] = sprintf('<sheet name="%s" sheetId="%d" r:id="%s"/>', $escapedName, $sheetNumber, $rid);
            $built = $this->buildWorksheetXml($sheet, $styles);
            $zip->addFromString('xl/worksheets/sheet'.$sheetNumber.'.xml', $built['xml']);
            if ($built['rels'] !== '') {
                $zip->addFromString('xl/worksheets/_rels/sheet'.$sheetNumber.'.xml.rels', $built['rels']);
            }
        }

        $workbookRels[] = sprintf(
            '<Relationship Id="rId%d" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>',
            $sheetCount + 1,
        );
        $workbookRels[] = '</Relationships>';
        $workbookSheets[] = '</sheets></workbook>';

        $zip->addFromString('xl/_rels/workbook.xml.rels', implode('', $workbookRels));
        $zip->addFromString('xl/workbook.xml', implode('', $workbookSheets));
        $zip->addFromString('xl/styles.xml', $styles['xml']);

        $zip->close();

        $binary = (string) file_get_contents($path);
        @unlink($path);

        return $binary;
    }

    /**
     * @return array{xml: string, index: array<string, int>}
     */
    private function styleTable(): array
    {
        $fills = [];
        $fillIds = [];
        $index = [];
        $xfs = [];

        foreach ($this->sheets as $sheet) {
            foreach ($sheet['rows'] as $row) {
                foreach ($row as $value) {
                    if (! is_array($value)) {
                        continue;
                    }
                    $signature = $this->styleSignature($value);
                    if (isset($index[$signature])) {
                        continue;
                    }
                    $fill = strtoupper((string) ($value['fill'] ?? ''));
                    $fillId = 0;
                    if ($fill !== '' && preg_match('/^[0-9A-F]{8}$/', $fill) === 1) {
                        if (! isset($fillIds[$fill])) {
                            $fillIds[$fill] = count($fills) + 2;
                            $fills[] = $fill;
                        }
                        $fillId = $fillIds[$fill];
                    }
                    $fontId = $this->fontId($value);
                    $wrap = (bool) ($value['wrap'] ?? false);
                    $alignment = $wrap ? '<alignment vertical="top" wrapText="1"/>' : '';
                    $xfs[] = '<xf numFmtId="0" fontId="'.$fontId.'" fillId="'.$fillId.'" borderId="0" xfId="0" applyFont="1" applyFill="1"'
                        .($wrap ? ' applyAlignment="1"' : '').'>'.$alignment.'</xf>';
                    $index[$signature] = count($xfs);
                }
            }
        }

        $fillXml = '<fills count="'.(count($fills) + 2).'">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>';
        foreach ($fills as $rgb) {
            $fillXml .= '<fill><patternFill patternType="solid"><fgColor rgb="'.$rgb.'"/></patternFill></fill>';
        }
        $fillXml .= '</fills>';

        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="4">'
            .'<font><sz val="11"/><name val="Calibri"/></font>'
            .'<font><sz val="9"/><name val="Arial"/></font>'
            .'<font><sz val="9"/><color rgb="FFFFFFFF"/><name val="Arial"/></font>'
            .'<font><sz val="11"/><color rgb="FF0563C1"/><name val="Calibri"/><u/></font>'
            .'</fonts>'
            .$fillXml
            .'<borders count="1"><border/></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="'.(count($xfs) + 1).'">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .implode('', $xfs)
            .'</cellXfs></styleSheet>';

        return ['xml' => $xml, 'index' => $index];
    }

    /**
     * @param  array<string, mixed>  $cell
     */
    private function styleSignature(array $cell): string
    {
        return implode('|', [
            strtoupper((string) ($cell['fill'] ?? '')),
            strtoupper((string) ($cell['color'] ?? '')),
            ! empty($cell['wrap']) ? '1' : '0',
            (string) ($cell['size'] ?? ''),
            ! empty($cell['underline']) ? '1' : '0',
        ]);
    }

    /**
     * @param  array<string, mixed>  $cell
     */
    private function fontId(array $cell): int
    {
        if (! empty($cell['underline'])) {
            return 3;
        }
        if ((int) ($cell['size'] ?? 0) === 9 && strtoupper((string) ($cell['color'] ?? '')) === 'FFFFFFFF') {
            return 2;
        }
        if ((int) ($cell['size'] ?? 0) === 9) {
            return 1;
        }

        return 0;
    }

    /**
     * @param  array{name: string, rows: list<list<mixed>>, header_rows: int, header_heights: list<int>}  $sheet
     * @param  array{xml: string, index: array<string, int>}  $styles
     * @return array{xml: string, rels: string}
     */
    private function buildWorksheetXml(array $sheet, array $styles): array
    {
        $rows = $sheet['rows'];
        $headerRows = $sheet['header_rows'];
        $width = 0;
        foreach ($rows as $row) {
            $width = max($width, count($row));
        }

        $links = [];
        $parts = ['<?xml version="1.0" encoding="UTF-8" standalone="yes"?>',
            '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">',
        ];
        $freezeRows = (int) ($sheet['freeze_rows'] ?? 0);
        $freezeCols = (int) ($sheet['freeze_cols'] ?? 0);
        if ($freezeRows > 0 || $freezeCols > 0) {
            $top = self::columnLetter($freezeCols + 1).($freezeRows + 1);
            $split = ($freezeCols > 0 ? ' xSplit="'.$freezeCols.'"' : '').($freezeRows > 0 ? ' ySplit="'.$freezeRows.'"' : '');
            $parts[] = '<sheetViews><sheetView workbookViewId="0"><pane'.$split.' topLeftCell="'.$top.'" activePane="bottomRight" state="frozen"/></sheetView></sheetViews>';
        }
        if ($headerRows > 0 && $width > 1) {
            $parts[] = '<cols><col min="1" max="1" width="18" customWidth="1"/>'
                .'<col min="2" max="'.$width.'" width="22" customWidth="1"/></cols>';
        }
        $parts[] = '<sheetData>';

        foreach ($rows as $rowIndex => $row) {
            $rowNumber = $rowIndex + 1;
            $height = $rowIndex < $headerRows ? ($sheet['header_heights'][$rowIndex] ?? null) : null;
            $lineCount = 1;
            $cells = [];
            foreach ($row as $colIndex => $value) {
                $cellRef = self::columnLetter($colIndex + 1).$rowNumber;
                $style = null;
                $text = $value;
                if (is_array($value) && isset($value['number']) && is_int($value['number'])) {
                    $signature = $this->styleSignature($value);
                    $style = $styles['index'][$signature] ?? null;
                    $cells[] = $this->buildCellXml($cellRef, $value['number'], $style);

                    continue;
                }
                if (is_array($value)) {
                    $text = $value['text'] ?? '';
                    $signature = $this->styleSignature($value);
                    $style = $styles['index'][$signature] ?? null;
                    $link = (string) ($value['link'] ?? '');
                    if ($link !== '') {
                        $links[] = [
                            'ref' => $cellRef,
                            'url' => $link,
                            'tip' => (string) ($value['tip'] ?? 'Open'),
                        ];
                    }
                }
                $plain = is_array($text) ? '' : (string) $text;
                $lineCount = max($lineCount, substr_count($plain, "\n") + 1);
                $cells[] = $this->buildCellXml($cellRef, is_array($text) ? '' : $text, $style);
            }
            if ($height === null && $lineCount > 1) {
                $height = min(16 * $lineCount, 96);
            }
            $parts[] = $height !== null
                ? '<row r="'.$rowNumber.'" ht="'.$height.'" customHeight="1">'
                : '<row r="'.$rowNumber.'">';
            array_push($parts, ...$cells);
            $parts[] = '</row>';
        }

        $parts[] = '</sheetData>';
        $autofilterRow = (int) ($sheet['autofilter_row'] ?? 0);
        if ($autofilterRow > 0 && $width > 0 && count($rows) >= $autofilterRow) {
            $parts[] = '<autoFilter ref="A'.$autofilterRow.':'.self::columnLetter($width).count($rows).'"/>';
        }
        $merges = is_array($sheet['merges'] ?? null) ? $sheet['merges'] : [];
        if ($merges !== []) {
            $parts[] = '<mergeCells count="'.count($merges).'">';
            foreach ($merges as $ref) {
                $parts[] = '<mergeCell ref="'.htmlspecialchars((string) $ref, ENT_XML1 | ENT_QUOTES, 'UTF-8').'"/>';
            }
            $parts[] = '</mergeCells>';
        }
        if ($links !== []) {
            $parts[] = '<hyperlinks>';
            foreach ($links as $offset => $link) {
                $tip = htmlspecialchars($link['tip'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $parts[] = '<hyperlink ref="'.$link['ref'].'" r:id="rId'.($offset + 1).'" tooltip="'.$tip.'"/>';
            }
            $parts[] = '</hyperlinks>';
        }
        $parts[] = '</worksheet>';

        $rels = '';
        if ($links !== []) {
            $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
            foreach ($links as $offset => $link) {
                $target = htmlspecialchars($link['url'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $rels .= '<Relationship Id="rId'.($offset + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/hyperlink" Target="'.$target.'" TargetMode="External"/>';
            }
            $rels .= '</Relationships>';
        }

        return ['xml' => implode('', $parts), 'rels' => $rels];
    }

    private function buildCellXml(string $cellRef, string|int|float|null $value, ?int $style = null): string
    {
        $styleAttr = $style === null ? '' : ' s="'.$style.'"';
        if ($value === null || $value === '') {
            return '<c r="'.$cellRef.'"'.$styleAttr.'/>';
        }

        if (is_int($value) || is_float($value)) {
            return '<c r="'.$cellRef.'"'.$styleAttr.'><v>'.htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</v></c>';
        }

        $text = htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $preserve = str_contains((string) $value, "\n") ? ' xml:space="preserve"' : '';

        return '<c r="'.$cellRef.'"'.$styleAttr.' t="inlineStr"><is><t'.$preserve.'>'.$text.'</t></is></c>';
    }

    public static function columnLetter(int $columnNumber): string
    {
        $letters = '';
        while ($columnNumber > 0) {
            $mod = ($columnNumber - 1) % 26;
            $letters = chr(65 + $mod).$letters;
            $columnNumber = intdiv($columnNumber - 1, 26);
        }

        return $letters;
    }
}
