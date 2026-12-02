<?php

namespace Tests\Feature;

use App\Exceptions\DocumentException;
use App\Services\Documents\BankStatementFile;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BankExchangeFile;
use Tests\TestCase;

class BankStatementFileFormatsTest extends TestCase
{
    #[DataProvider('encodings')]
    public function test_bank_exchange_uses_booking_dates_balances_and_skips_unexecuted_payments(string $encoding): void
    {
        $statement = app(BankStatementFile::class)->parse(BankExchangeFile::upload($encoding), []);

        self::assertSame(BankExchangeFile::ACCOUNT, $statement['account']);
        self::assertTrue($statement['balanced']);
        self::assertCount(2, $statement['rows']);
        self::assertSame(['incoming', 'outgoing'], array_column($statement['rows'], 'direction'));
        self::assertSame('2026-11-30', $statement['rows'][0]['date']);
        self::assertSame('Контрагент', $statement['rows'][0]['counterparty']);
        self::assertSame('Оплата по договору За услуги', $statement['rows'][0]['purpose']);
        self::assertFalse($statement['rows'][0]['blocked']);
    }

    public static function encodings(): array
    {
        return [['UTF-8'], ['Windows-1251'], ['CP866']];
    }

    #[DataProvider('tableFormats')]
    public function test_table_mapping_decodes_supported_file_and_uses_same_fingerprint(string $format): void
    {
        $file = $this->table($format);
        $service = app(BankStatementFile::class);
        $layout = $service->parse($file, []);
        self::assertSame('mapping', $layout['kind']);
        self::assertSame(2, $layout['header']);
        self::assertSame(0, $layout['suggestions']['date']);
        self::assertSame(3, $layout['suggestions']['party_account']);

        $statement = $service->parse($file, [
            'header' => 2,
            'mode' => 'signed',
            'mapping' => $layout['suggestions'],
            'opening' => '1000',
            'closing' => '1750,25',
        ]);
        $exchange = $service->parse(BankExchangeFile::upload(), []);
        self::assertTrue($statement['balanced']);
        self::assertCount(2, $statement['rows']);
        self::assertSame(array_column($exchange['rows'], 'fingerprint'), array_column($statement['rows'], 'fingerprint'));
    }

    public static function tableFormats(): array
    {
        return [['csv'], ['xls'], ['xlsx']];
    }

    public function test_mapping_can_use_own_account_and_separate_debit_credit_and_reject_reused_columns(): void
    {
        $file = UploadedFile::fake()->createWithContent('report.csv', <<<'CSV'
Дата;Счёт организации;Дебет;Кредит
30.11.2026;40702810000000000001;0;1250,25
30.11.2026;40702810000000000001;500;0
Итого;;500;1250,25
CSV);
        $service = app(BankStatementFile::class);
        $layout = $service->parse($file, []);
        $input = ['mode' => 'split', 'opening' => '1000', 'closing' => '1750,25'];
        $statement = $service->parse($file, $input + ['mapping' => $layout['suggestions']]);
        self::assertTrue($statement['balanced']);
        self::assertSame(BankExchangeFile::ACCOUNT, $statement['account']);
        self::assertTrue($statement['rows'][0]['blocked']);

        $this->expectException(DocumentException::class);
        $service->parse($file, $input + ['mapping' => ['outgoing' => 3] + $layout['suggestions']]);
    }

    public function test_exchange_refuses_truncated_file(): void
    {
        $file = UploadedFile::fake()->createWithContent('truncated.txt', str_replace('КонецФайла', '', BankExchangeFile::upload('UTF-8')->get()));

        $this->expectException(DocumentException::class);
        app(BankStatementFile::class)->parse($file, []);
    }

    private function table(string $format): UploadedFile
    {
        $filename = 'statement_'.BankExchangeFile::ACCOUNT.'.'.$format;
        if ($format === 'csv') {
            return UploadedFile::fake()->createWithContent($filename, <<<'CSV'
Банковская выписка
Дата операции;Номер;ИНН;Счёт контрагента;Сумма;Контрагент;Назначение платежа
30.11.2026 10:30;001;7700000002;40702810000000000002;1250,25;Контрагент;Оплата
30.11.2026;002;7700000002;40702810000000000002;-500;Контрагент;Оплата
CSV);
        }

        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->fromArray([['Банковская выписка'], ['Дата операции', 'Номер', 'ИНН', 'Счёт контрагента', 'Сумма', 'Контрагент', 'Назначение платежа']]);
        $sheet->fromArray([[46356, '001', '7700000002', null, 1250.25, 'Контрагент', 'Оплата'],
            [46356, '002', '7700000002', null, -500, 'Контрагент', 'Оплата']], startCell: 'A3');
        $sheet->getStyle('A3:A4')->getNumberFormat()->setFormatCode('dd.mm.yyyy');
        $sheet->setCellValueExplicit('D3', BankExchangeFile::PARTY, DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('D4', BankExchangeFile::PARTY, DataType::TYPE_STRING);
        $writer = $format === 'xls' ? new Xls($book) : new Xlsx($book);
        ob_start();
        try {
            $writer->save('php://output');
            $bytes = ob_get_contents();
        } finally {
            ob_end_clean();
            $book->disconnectWorksheets();
        }

        return UploadedFile::fake()->createWithContent($filename, $bytes);
    }
}
