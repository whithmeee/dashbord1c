<?php

namespace Tests\Unit;

use App\Services\MonthClose\MonthCloseSpreadsheet;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PHPUnit\Framework\TestCase;

class MonthCloseSpreadsheetTest extends TestCase
{
    public function test_unpaid_sales_are_exported_with_organization_buyer_currency_and_numeric_amounts(): void
    {
        $sheet = $this->sheet((new MonthCloseSpreadsheet)->render('unpaid_sales', [[
            'check' => 'unpaid_sales',
            'organization' => 'ООО Север',
            'counterparty' => '=SUM(A1)',
            'currency' => 'руб.',
            'shipped' => 1500.5,
            'paid' => 500,
            'difference' => 1000.5,
        ]]));

        $this->assertSame(['Организация', 'Контрагент', 'Валюта', 'Отгружено', 'Оплачено', 'Разница'], $sheet->rangeToArray('A1:F1')[0]);
        $this->assertEquals(['ООО Север', '=SUM(A1)', 'руб.', 1500.5, 500, 1000.5], $sheet->rangeToArray('A2:F2', null, false, false)[0]);
        $this->assertSame('#,##0.00', $sheet->getStyle('D2')->getNumberFormat()->getFormatCode());
    }

    public function test_an_empty_list_still_has_the_header_row(): void
    {
        $sheet = $this->sheet((new MonthCloseSpreadsheet)->render('unposted', []));

        $this->assertSame('Вид документа', $sheet->getCell('A1')->getValue());
        $this->assertNull($sheet->getCell('A2')->getValue());
    }

    private function sheet(string $content): Worksheet
    {
        $path = tempnam(sys_get_temp_dir(), 'sheet').'.xlsx';
        file_put_contents($path, $content);

        try {
            return IOFactory::load($path)->getActiveSheet();
        } finally {
            unlink($path);
        }
    }
}
