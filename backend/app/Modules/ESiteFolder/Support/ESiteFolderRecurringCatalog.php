<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Support;

/**
 * R01–R05 are proposed. They are not register codes and have no upload path.
 */
final class ESiteFolderRecurringCatalog
{
    /**
     * @return list<array{code: string, name: string, library: string, frequency: string, sort_order: int}>
     */
    public static function items(): array
    {
        return [
            ['code' => 'R01', 'name' => 'Real property tax: statement of account, request for payment and official receipt', 'library' => 'restricted', 'frequency' => 'Yearly', 'sort_order' => 1],
            ['code' => 'R02', 'name' => 'Tax declaration (current)', 'library' => 'restricted', 'frequency' => 'When revised', 'sort_order' => 2],
            ['code' => 'R03', 'name' => 'Real property tax clearance', 'library' => 'restricted', 'frequency' => 'Yearly', 'sort_order' => 3],
            ['code' => 'R04', 'name' => 'Business permit (mayor’s permit), statement of account and official receipts', 'library' => 'general', 'frequency' => 'Yearly', 'sort_order' => 4],
            ['code' => 'R05', 'name' => 'Other recurring compliance documents', 'library' => 'general', 'frequency' => 'As needed', 'sort_order' => 5],
        ];
    }
}
