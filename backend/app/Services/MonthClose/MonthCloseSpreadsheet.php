<?php

namespace App\Services\MonthClose;

use App\Services\SpreadsheetWriter;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class MonthCloseSpreadsheet extends SpreadsheetWriter
{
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
        $balance = in_array($check, [MonthCloseBalances::ACCOUNTS_CHECK, MonthCloseBalances::STOCK_CHECK], true);
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Замечания');
        $columns = $turnover ? self::TURNOVER_COLUMNS : self::DOCUMENT_COLUMNS;
        if ($balance) {
            $columns[0][0] = 'Объект проверки';
            $columns[3][0] = 'Сальдо';
        }
        $this->header($sheet, $columns);

        foreach (array_values($items) as $index => $item) {
            $turnover ? $this->turnover($sheet, $index + 2, $item) : $this->document($sheet, $index + 2, $item);
        }

        return $this->bytes($spreadsheet);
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
}
