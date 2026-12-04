<?php

namespace App\Services;

use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class ChatSpreadsheet extends SpreadsheetWriter
{
    public function render(array $widget): string
    {
        $columns = array_values(array_filter($widget['columns'], fn (array $column): bool => ! preg_match('/^(?:Ref_Key|Recorder(?:_Key)?|LineNumber|DataVersion|Active|ИндексСтрокиДокумента|ВерсияДанных)$|_Type$/iu', $column['key'])
        ));
        abort_if($columns === [], 404);

        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Отчёт');
        $this->header($sheet, array_map(fn (array $column): array => [$column['label'], 24], $columns));
        $row = 2;
        foreach ($widget['rows'] as $item) {
            $this->record($sheet, $row++, $columns, $item);
        }

        $totals = (array) ($widget['totals'] ?? []);
        if (array_filter(array_intersect_key($totals, array_flip(array_column($columns, 'key'))), fn (mixed $value): bool => $value !== null) !== []) {
            $this->record($sheet, $row++, $columns, $totals);
        }
        $shown = count($widget['rows']);
        $totalRows = $widget['rows_total'] ?? $shown;
        $coverage = $totalRows > $shown ? "В отчёте {$shown} из {$totalRows} строк." : null;
        foreach (array_filter([$widget['title'] ?? null, $coverage, $widget['note'] ?? null]) as $note) {
            $this->text($sheet, 'A'.++$row, $note);
        }

        return $this->bytes($book);
    }

    protected function column(int $index): string
    {
        return Coordinate::stringFromColumnIndex($index + 1);
    }

    private function record(Worksheet $sheet, int $row, array $columns, array $item): void
    {
        foreach ($columns as $index => $column) {
            $value = $item[$column['key']] ?? null;
            $cell = $this->column($index).$row;
            if ($column['type'] === 'link') {
                $url = is_string($value) ? parse_url($value) : false;
                if ($url && isset($url['host']) && in_array($url['scheme'] ?? '', ['https', 'http'], true)
                    && ! isset($url['user']) && ! isset($url['pass'])) {
                    $this->link($sheet, $cell, $value);
                }
            } elseif (in_array($column['type'], ['number', 'integer', 'money', 'percent'], true) && is_numeric($value)) {
                $decimal = (string) $value;
                if (strlen(ltrim(preg_replace('/\D/', '', $decimal), '0')) > 15) {
                    $this->text($sheet, $cell, $decimal);
                } elseif ($column['type'] === 'money') {
                    $this->money($sheet, $cell, $value);
                } else {
                    $sheet->setCellValueExplicit($cell, (float) $value, DataType::TYPE_NUMERIC);
                }
            } else {
                $this->text($sheet, $cell, $this->label($value));
            }
        }
    }

    private function label(mixed $value): string
    {
        if (is_array($value)) {
            return $this->label($value['Description'] ?? $value['Presentation'] ?? $value['name'] ?? $value['label'] ?? 'Подробности в 1С');
        }
        if (is_string($value) && Str::isUuid($value)) {
            return $value === '00000000-0000-0000-0000-000000000000' ? 'Не указан' : 'Название в 1С недоступно';
        }

        return is_bool($value) ? ($value ? 'Да' : 'Нет') : (string) $value;
    }
}
