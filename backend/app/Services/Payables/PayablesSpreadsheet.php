<?php

namespace App\Services\Payables;

use App\Services\SpreadsheetWriter;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

final class PayablesSpreadsheet extends SpreadsheetWriter
{
    private const COLUMNS = [
        'name' => ['Поставщик', 46],
        'debt' => ['Долг по 1С', 18],
        'advance' => ['Выданный аванс', 18],
        'due' => ['К оплате после зачёта', 24],
        'overdue' => ['Просрочено', 18],
        'today' => ['К оплате на дату отчёта', 24],
        'future' => ['Предстоит оплатить', 22],
        'unconfirmed' => ['Без подтверждённого срока', 26],
    ];

    public function render(string $asOf, array $positions, array $summary): string
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Кредиторка');
        $this->header($sheet, array_values(self::COLUMNS));
        $fields = array_keys(self::COLUMNS);
        $rows = [...array_values($positions), ['name' => 'Итого на '.implode('.', array_reverse(explode('-', $asOf)))] + $summary];

        foreach ($rows as $index => $row) {
            foreach ($fields as $offset => $field) {
                $cell = $this->column($offset).($index + 2);
                $field === 'name' ? $this->text($sheet, $cell, $row[$field]) : $this->money($sheet, $cell, $row[$field] / 100);
            }
        }
        $last = $this->column(count($fields) - 1).(count($rows) + 1);
        $sheet->getStyle('A'.(count($rows) + 1).':'.$last)->getFont()->setBold(true);

        return $this->bytes($spreadsheet);
    }
}
