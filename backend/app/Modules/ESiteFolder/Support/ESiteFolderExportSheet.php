<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Support;

use App\Core\Support\ExcelWorkbookWriter;
use App\Modules\ESiteFolder\Services\ESiteFolderSiteService;

/**
 * Puts the site workbook in the agreed order: milestone, count, document names.
 * The count sits above the filter so hiding site rows leaves it in place.
 */
final class ESiteFolderExportSheet
{
    /**
     * @param  array{sites: list<list<mixed>>, files: list<list<mixed>>}  $workbook
     * @return array{sites: list<list<mixed>>, files: list<list<mixed>>, merges: list<string>}
     */
    public static function shape(array $workbook): array
    {
        $rows = $workbook['sites'];
        if (count($rows) < ESiteFolderSiteService::EXPORT_SITE_HEADER_ROWS) {
            $workbook['merges'] = [];

            return $workbook;
        }

        $milestone = self::milestoneRow($rows[0]);
        $documents = $rows[1];
        $counts = self::countRow($rows[2]);
        $sites = array_slice($rows, ESiteFolderSiteService::EXPORT_SITE_HEADER_ROWS);
        $workbook['sites'] = array_merge([$milestone, $counts, $documents], $sites);
        $workbook['merges'] = self::merges($milestone);

        return $workbook;
    }

    /**
     * @param  array{sites: list<list<mixed>>, files: list<list<mixed>>, merges?: list<string>}  $workbook
     */
    public static function xlsx(array $workbook): string
    {
        $writer = new ExcelWorkbookWriter;
        $writer->addSheet('Sites', $workbook['sites'], [
            'header_rows' => ESiteFolderSiteService::EXPORT_SITE_HEADER_ROWS,
            'header_heights' => [36, 22, 72],
            'freeze_rows' => ESiteFolderSiteService::EXPORT_SITE_HEADER_ROWS,
            'freeze_cols' => 1,
            'autofilter_row' => ESiteFolderSiteService::EXPORT_SITE_HEADER_ROWS,
            'merges' => $workbook['merges'] ?? [],
        ]);
        $writer->addSheet('File links', $workbook['files'], [
            'header_rows' => 1,
            'header_heights' => [22],
        ]);

        return $writer->toBinaryString();
    }

    /**
     * @param  list<mixed>  $row
     * @return list<mixed>
     */
    private static function milestoneRow(array $row): array
    {
        $row[0] = [
            'text' => 'Milestone',
            'fill' => 'FFF3F4F6',
            'size' => 9,
            'wrap' => true,
        ];
        foreach ($row as $index => $cell) {
            if ($index === 0 || ! is_array($cell)) {
                continue;
            }
            $text = (string) ($cell['text'] ?? '');
            $break = strpos($text, "\n");
            if ($break !== false) {
                $cell['text'] = substr($text, 0, $break);
            }
            $row[$index] = $cell;
        }

        return $row;
    }

    /**
     * @param  list<mixed>  $row
     * @return list<mixed>
     */
    private static function countRow(array $row): array
    {
        $row[0] = [
            'text' => 'Count',
            'fill' => 'FFF3F4F6',
            'size' => 9,
            'wrap' => true,
        ];
        foreach ($row as $index => $cell) {
            if ($index === 0 || ! is_array($cell)) {
                continue;
            }
            $count = (int) ($cell['text'] ?? 0);
            $cell['text'] = (string) $count;
            $cell['number'] = $count;
            $row[$index] = $cell;
        }

        return $row;
    }

    /**
     * @param  list<mixed>  $milestone
     * @return list<string>
     */
    private static function merges(array $milestone): array
    {
        $merges = [];
        $start = null;
        $label = null;
        $lastColumn = 1;
        foreach ($milestone as $index => $cell) {
            if ($index === 0) {
                continue;
            }
            $text = is_array($cell) ? (string) ($cell['text'] ?? '') : (string) $cell;
            $column = $index + 1;
            if ($label === null) {
                $start = $column;
                $label = $text;
            } elseif ($text !== $label) {
                if ($start !== null && $lastColumn > $start) {
                    $merges[] = self::letter($start).'1:'.self::letter($lastColumn).'1';
                }
                $start = $column;
                $label = $text;
            }
            $lastColumn = $column;
        }
        if ($start !== null && $lastColumn > $start) {
            $merges[] = self::letter($start).'1:'.self::letter($lastColumn).'1';
        }

        return $merges;
    }

    private static function letter(int $column): string
    {
        $letter = '';
        while ($column > 0) {
            $column--;
            $letter = chr(65 + ($column % 26)).$letter;
            $column = intdiv($column, 26);
        }

        return $letter;
    }
}
