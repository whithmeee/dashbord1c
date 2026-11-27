<?php

namespace App\Services\Receivables;

use App\Services\SpreadsheetWriter;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

class ReceivablesSpreadsheet extends SpreadsheetWriter
{
    private const COLUMNS = [
        ['Покупатель', 46],
        ['До 30 дней', 18],
        ['31–60 дней', 18],
        ['61–90 дней', 18],
        ['Свыше 90 дней', 18],
        ['Всего долг', 18],
    ];

    /**
     * @param  list<array<string, mixed>>  $debtors
     */
    public function render(array $debtors): string
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Возраст долга');
        $this->header($sheet, self::COLUMNS);

        foreach (array_values($debtors) as $index => $debtor) {
            $row = $index + 2;
            $this->text($sheet, "A{$row}", $debtor['counterparty'] ?? '');

            foreach (['d0_30', 'd31_60', 'd61_90', 'd90_plus', 'total'] as $offset => $field) {
                $this->money($sheet, $this->column($offset + 1).$row, $debtor[$field] ?? null);
            }
        }

        return $this->bytes($spreadsheet);
    }
}
