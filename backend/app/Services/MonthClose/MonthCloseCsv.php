<?php

namespace App\Services\MonthClose;

class MonthCloseCsv
{
    private const BOM = "\xEF\xBB\xBF";

    private const DOCUMENT_HEADER = ['Вид документа', 'Номер', 'Дата', 'Сумма', 'Замечание', 'Ссылка в 1С'];

    private const TURNOVER_HEADER = ['Организация', 'Контрагент', 'Валюта', 'Отгружено', 'Оплачено', 'Разница'];

    /**
     * @param  list<array<string, mixed>>  $items
     */
    public function render(string $check, array $items): string
    {
        $turnover = $check === MonthCloseTurnover::CHECK;
        $rows = [$turnover ? self::TURNOVER_HEADER : self::DOCUMENT_HEADER];

        foreach ($items as $item) {
            $rows[] = $turnover ? $this->turnover($item) : $this->document($item);
        }

        $stream = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            fputcsv($stream, $row, ';', '"', '');
        }
        rewind($stream);

        return self::BOM.stream_get_contents($stream);
    }

    /**
     * @param  array<string, mixed>  $item
     * @return list<string>
     */
    private function document(array $item): array
    {
        return [
            $this->text($item['entity_label'] ?? ''),
            $this->text($item['number'] ?? ''),
            (string) ($item['date'] ?? ''),
            $this->number($item['amount'] ?? null),
            $this->text($item['message'] ?? ''),
            (string) ($item['open_url'] ?? ''),
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return list<string>
     */
    private function turnover(array $item): array
    {
        return [
            $this->text($item['organization'] ?? ''),
            $this->text($item['counterparty'] ?? ''),
            $this->text($item['currency'] ?? ''),
            $this->number($item['shipped'] ?? null),
            $this->number($item['paid'] ?? null),
            $this->number($item['difference'] ?? null),
        ];
    }

    private function text(mixed $value): string
    {
        $text = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $text) === 1 ? "'".$text : $text;
    }

    private function number(mixed $value): string
    {
        return is_numeric($value) ? str_replace('.', ',', (string) $value) : '';
    }
}
