<?php

namespace App\Services\Receivables;

use App\Services\SpreadsheetWriter;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

class ReceivablesSpreadsheet extends SpreadsheetWriter
{
    private const COLUMNS = [
        'counterparty' => ['Покупатель', 46],
        'd0_30' => ['До 30 дней', 18],
        'd31_60' => ['31–60 дней', 18],
        'd61_90' => ['61–90 дней', 18],
        'd90_plus' => ['Свыше 90 дней', 18],
        'total' => ['Всего долг', 18],
    ];

    public function render(array $debtors): string
    {
        return $this->renderRows('Возраст долга', self::COLUMNS, $debtors);
    }

    public function renderCheck(string $check, array $issues, bool $settlements): string
    {
        $message = ['message' => ['Описание', 65]];
        if (in_array($check, ['overdue', 'long_overdue'], true)) {
            $rows = array_map(fn (array $issue): array => $issue + ['total' => $issue['outstanding']] + ($issue['buckets'] ?? []), $issues);

            return $this->renderRows('Проверка дебиторки', self::COLUMNS + $message, $rows);
        }

        return $this->renderRows('Проверка дебиторки', [
            'counterparty' => self::COLUMNS['counterparty'],
            'shipped' => [$settlements ? 'Начислено' : 'Отгружено', 18],
            'paid' => [$settlements ? 'Погашено' : 'Оплачено', 18],
            'outstanding' => self::COLUMNS['total'],
        ] + $message, $issues);
    }

    private function renderRows(string $title, array $columns, array $items): string
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle($title);
        $this->header($sheet, array_values($columns));
        $fields = array_keys($columns);

        foreach (array_values($items) as $index => $item) {
            foreach ($fields as $offset => $field) {
                $cell = $this->column($offset).($index + 2);
                if (in_array($field, ['counterparty', 'message'], true)) {
                    $this->text($sheet, $cell, $item[$field] ?? '');
                } else {
                    $this->money($sheet, $cell, $item[$field] ?? null);
                }
            }
        }

        return $this->bytes($spreadsheet);
    }
}
