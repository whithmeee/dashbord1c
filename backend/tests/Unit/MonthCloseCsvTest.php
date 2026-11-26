<?php

namespace Tests\Unit;

use App\Services\MonthClose\MonthCloseCsv;
use PHPUnit\Framework\TestCase;

class MonthCloseCsvTest extends TestCase
{
    public function test_unpaid_sales_are_exported_with_organization_buyer_currency_and_amounts(): void
    {
        $csv = (new MonthCloseCsv)->render('unpaid_sales', [[
            'check' => 'unpaid_sales',
            'organization' => 'ООО Север',
            'counterparty' => '=SUM(A1)',
            'currency' => 'руб.',
            'shipped' => 1500.5,
            'paid' => 500,
            'difference' => 1000.5,
        ]]);

        $rows = array_map(
            fn (string $line): array => str_getcsv($line, ';', '"', ''),
            explode("\n", rtrim(substr($csv, 3))),
        );

        $this->assertSame(['Организация', 'Контрагент', 'Валюта', 'Отгружено', 'Оплачено', 'Разница'], $rows[0]);
        $this->assertSame(['ООО Север', "'=SUM(A1)", 'руб.', '1500,5', '500', '1000,5'], $rows[1]);
    }

    public function test_an_empty_list_still_has_the_header_and_the_utf8_mark(): void
    {
        $csv = (new MonthCloseCsv)->render('unposted', []);

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertCount(1, explode("\n", rtrim($csv)));
    }
}
