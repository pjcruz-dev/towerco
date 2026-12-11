<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Support;

/**
 * Unresolved workbook gaps. Stored read-only. Nothing here is a register code.
 */
final class ESiteFolderGapCatalog
{
    /**
     * @return list<array{item: string, proposed_handling: string, folder: string, sort_order: int}>
     */
    public static function items(): array
    {
        return [
            ['item' => 'DOH safety evaluation', 'proposed_handling' => 'Add to register, or file as D53-DOH', 'folder' => '04 Permitting', 'sort_order' => 1],
            ['item' => 'FSEC', 'proposed_handling' => 'File as D52-FSEC / D53-FSEC; add to register', 'folder' => '04 Permitting', 'sort_order' => 2],
            ['item' => 'COC', 'proposed_handling' => 'File as D71-COC; add to register', 'folder' => '05 Construction', 'sort_order' => 3],
            ['item' => 'LIS (lessor information sheet)', 'proposed_handling' => 'D14-LIS (restricted); confirm still needed', 'folder' => '02 SAQ', 'sort_order' => 4],
            ['item' => 'Commencement notice', 'proposed_handling' => 'Confirm what this notice is before coding it', 'folder' => '—', 'sort_order' => 5],
            ['item' => 'Lease approval form', 'proposed_handling' => 'Read as D18; confirm', 'folder' => '02 SAQ', 'sort_order' => 6],
            ['item' => 'PR for SAQ/permitting vendor', 'proposed_handling' => 'Add as procurement record or leave with SCM', 'folder' => '—', 'sort_order' => 7],
            ['item' => 'TSSR justification', 'proposed_handling' => 'Confirm; likely E04', 'folder' => '07 Events', 'sort_order' => 8],
            ['item' => 'Group B: D08–D10, D12, D13, D27, D28, D31, D34, D39, D46, D87, D88, E02–E04', 'proposed_handling' => 'SAQ trackers have no column; record in site tracker v1.0 or add columns', 'folder' => 'various', 'sort_order' => 9],
            ['item' => '22 tracker-only sites', 'proposed_handling' => 'Folders made; confirm and add to PMO master', 'folder' => '—', 'sort_order' => 10],
            ['item' => '192 regulatory-tracker-only sites', 'proposed_handling' => 'No folders made; add active ones to PMO master first', 'folder' => '—', 'sort_order' => 11],
            ['item' => 'File-name key', 'proposed_handling' => 'Workbook uses MNO Anchor Site ID; roadmap draft used TCO ID', 'folder' => '—', 'sort_order' => 12],
        ];
    }
}
