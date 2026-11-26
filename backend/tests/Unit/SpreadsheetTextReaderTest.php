<?php

namespace Tests\Unit;

use App\Exceptions\DocumentException;
use App\Services\Documents\SpreadsheetTextReader;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SpreadsheetTextReaderTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function formats(): array
    {
        return [
            'xls' => ['Xls', 'xls'],
            'xlsx' => ['Xlsx', 'xlsx'],
        ];
    }

    #[DataProvider('formats')]
    public function test_reads_rows_of_every_sheet_with_calculated_formulas(string $writer, string $extension): void
    {
        $workbook = new Spreadsheet;
        $first = $workbook->getActiveSheet();
        $first->setCellValue('A1', 'Счёт на оплату № 15');
        $first->setCellValue('A3', 'Болт М8');
        $first->setCellValue('B3', 2);
        $first->setCellValue('C3', 50);
        $first->setCellValue('D3', '=B3*C3');
        $second = $workbook->createSheet();
        $second->setCellValue('A1', 'Итого к оплате');
        $second->setCellValue('B1', 100);

        $path = $this->save($workbook, $writer, $extension);

        $this->assertSame(
            "Счёт на оплату № 15\nБолт М8 | 2 | 50 | 100\nИтого к оплате | 100",
            (new SpreadsheetTextReader)->read($path),
        );
    }

    public function test_rejects_a_file_that_is_not_a_spreadsheet(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'sheet').'.xlsx';
        file_put_contents($path, 'not a spreadsheet');

        $this->expectException(DocumentException::class);
        $this->expectExceptionMessage('Не удалось открыть таблицу Excel.');

        (new SpreadsheetTextReader)->read($path);
    }

    private function save(Spreadsheet $workbook, string $writer, string $extension): string
    {
        $path = tempnam(sys_get_temp_dir(), 'sheet').'.'.$extension;
        IOFactory::createWriter($workbook, $writer)->save($path);

        return $path;
    }
}
