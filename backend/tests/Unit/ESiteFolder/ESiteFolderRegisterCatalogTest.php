<?php

declare(strict_types=1);

namespace Tests\Unit\ESiteFolder;

use App\Modules\ESiteFolder\Support\ESiteFolderRegisterCatalog;
use PHPUnit\Framework\TestCase;

final class ESiteFolderRegisterCatalogTest extends TestCase
{
    public function test_catalog_matches_the_approved_register(): void
    {
        $items = ESiteFolderRegisterCatalog::items();
        $codes = array_column($items, 'code');

        $this->assertCount(97, $items);
        $this->assertSame(
            ['D01', 'D02', 'D03', 'D04', 'D05', 'D06', 'D07'],
            array_values(array_column(array_filter($items, static fn (array $item): bool => $item['scope'] === 'batch'), 'code')),
        );
        $this->assertCount(8, array_filter($items, static fn (array $item): bool => $item['scope'] === 'event'));
        $this->assertCount(82, array_filter($items, static fn (array $item): bool => $item['scope'] === 'site'));
        $this->assertSame('restricted_recommended', $items[55]['library']);
        $this->assertSame('D56', $items[55]['code']);

        foreach (['R01', 'R02', 'R03', 'R04', 'R05'] as $code) {
            $this->assertNotContains($code, $codes);
        }
    }
}
