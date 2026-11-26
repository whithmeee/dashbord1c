<?php

namespace App\Services\MonthClose;

use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Throwable;

class MonthCloseSpreadsheet
{
    public const CONTENT_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    private const DATE_FORMAT = 'DD.MM.YYYY';

    private const MONEY_FORMAT = '#,##0.00';

    private const DOCUMENT_COLUMNS = [
        ['Вид документа', 30],
        ['Номер', 18],
        ['Дата', 14],
        ['Сумма', 18],
        ['Замечание', 62],
        ['Ссылка в 1С', 70],
    ];

    private const TURNOVER_COLUMNS = [
        ['Организация', 32],
        ['Контрагент', 40],
        ['Валюта', 12],
        ['Отгружено', 18],
        ['Оплачено', 18],
        ['Разница', 18],
    ];

    /**
     * @param  list<array<string, mixed>>  $items
     */
    public function render(string $check, array $items): string
    {
        $turnover = $check === MonthCloseTurnover::CHECK;
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Замечания');
        $this->header($sheet, $turnover ? self::TURNOVER_COLUMNS : self::DOCUMENT_COLUMNS);

        foreach (array_values($items) as $index => $item) {
            $turnover ? $this->turnover($sheet, $index + 2, $item) : $this->document($sheet, $index + 2, $item);
        }

        return $this->bytes($spreadsheet);
    }

    /**
     * @param  list<array{0: string, 1: int}>  $columns
     */
    private function header(Worksheet $sheet, array $columns): void
    {
        foreach ($columns as $index => [$title, $width]) {
            $column = $this->column($index);
            $this->text($sheet, $column.'1', $title);
            $sheet->getColumnDimension($column)->setWidth($width);
        }

        $last = $this->column(count($columns) - 1);
        $sheet->getStyle("A1:{$last}1")->getFont()->setBold(true);
        $sheet->freezePane('A2');
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function document(Worksheet $sheet, int $row, array $item): void
    {
        $this->text($sheet, "A{$row}", $item['entity_label'] ?? '');
        $this->text($sheet, "B{$row}", $item['number'] ?? '');
        $this->date($sheet, "C{$row}", $item['date'] ?? null);
        $this->money($sheet, "D{$row}", $item['amount'] ?? null);
        $this->text($sheet, "E{$row}", $item['message'] ?? '');
        $this->link($sheet, "F{$row}", $item['open_url'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function turnover(Worksheet $sheet, int $row, array $item): void
    {
        $this->text($sheet, "A{$row}", $item['organization'] ?? '');
        $this->text($sheet, "B{$row}", $item['counterparty'] ?? '');
        $this->text($sheet, "C{$row}", $item['currency'] ?? '');
        $this->money($sheet, "D{$row}", $item['shipped'] ?? null);
        $this->money($sheet, "E{$row}", $item['paid'] ?? null);
        $this->money($sheet, "F{$row}", $item['difference'] ?? null);
    }

    private function text(Worksheet $sheet, string $cell, mixed $value): void
    {
        $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);
    }

    private function money(Worksheet $sheet, string $cell, mixed $value): void
    {
        if (! is_numeric($value)) {
            return;
        }

        $sheet->setCellValueExplicit($cell, (float) $value, DataType::TYPE_NUMERIC);
        $sheet->getStyle($cell)->getNumberFormat()->setFormatCode(self::MONEY_FORMAT);
    }

    private function date(Worksheet $sheet, string $cell, mixed $value): void
    {
        try {
            $moment = $value === null || $value === '' ? null : CarbonImmutable::parse((string) $value);
        } catch (Throwable) {
            $moment = null;
        }

        if ($moment === null) {
            return;
        }

        $sheet->setCellValueExplicit($cell, Date::PHPToExcel($moment), DataType::TYPE_NUMERIC);
        $sheet->getStyle($cell)->getNumberFormat()->setFormatCode(self::DATE_FORMAT);
        $sheet->getStyle($cell)->getAlignment()->setHorizontal('left');
    }

    private function link(Worksheet $sheet, string $cell, mixed $url): void
    {
        if (! is_string($url) || $url === '') {
            return;
        }

        $this->text($sheet, $cell, $url);
        $sheet->getCell($cell)->getHyperlink()->setUrl($url);
    }

    private function column(int $index): string
    {
        return chr(ord('A') + $index);
    }

    private function bytes(Spreadsheet $spreadsheet): string
    {
        $path = tempnam(sys_get_temp_dir(), 'month-close');

        try {
            (new Xlsx($spreadsheet))->save($path);

            return (string) file_get_contents($path);
        } finally {
            @unlink($path);
            $spreadsheet->disconnectWorksheets();
        }
    }
}
