<?php

namespace App\Services\Documents;

use App\Exceptions\DocumentException;
use App\Services\OneCClient;

final class UnfCorrectionRows
{
    public function __construct(private readonly UnfDocumentVat $vat) {}

    public function build(OneCClient $client, string $type, string $part, array $original, string $source, array $data, bool $sale): array
    {
        $lines = $original[$source] ?? [];
        if (! str_ends_with($type, '_mixed')) {
            return [$part => $this->rows($client, $data, $lines, $sale, ! str_ends_with($type, '_services'))];
        }

        [$goods, $services] = MixedDocumentLines::split($data['items']);
        $originalGoods = $sale ? array_filter($lines, fn (array $row): bool => ($row['ТипНоменклатурыЗапас'] ?? null) === true) : $lines;
        $originalServices = $sale
            ? array_filter($lines, fn (array $row): bool => ($row['ТипНоменклатурыЗапас'] ?? null) === false)
            : ($original['Расходы'] ?? []);
        $goodsRows = $this->rows($client, ['items' => $goods] + $data, $originalGoods, $sale, true);
        $servicesRows = $this->rows($client, ['items' => $services] + $data, $originalServices, $sale, false);
        if (! $sale) {
            return ['Запасы' => $goodsRows, 'Расходы' => $servicesRows];
        }

        $combined = [...$goodsRows, ...$servicesRows];

        return ['Запасы' => array_map(
            fn (array $row, int $index): array => ['LineNumber' => (string) ($index + 1)] + $row,
            $combined,
            array_keys($combined),
        )];
    }

    private function rows(OneCClient $client, array $data, array $originals, bool $sale, bool $goods): array
    {
        $rows = [];
        foreach ($data['items'] as $index => $item) {
            $original = $this->takeOriginal($item, $originals);
            $vat = $this->vat->correctionLine($client, $item, $original, (float) $data['vat_total']);
            $before = [
                'Количество' => $item['before_quantity'],
                'Цена' => $item['before_price'],
                'Сумма' => $item['before_amount'],
                'СуммаНДС' => $original['СуммаНДС'] ?? 0,
                'Всего' => $item['before_amount'],
            ];
            $row = [
                'LineNumber' => (string) ($index + 1),
                'Номенклатура_Key' => $item['ref_key'],
                'Количество' => $item['quantity'],
                'Цена' => $item['price'],
                'Сумма' => $item['amount'],
                'Всего' => $item['amount'],
                'СтавкаНДС_Key' => $vat['key'],
                'СуммаНДС' => $vat['amount'],
                'СтавкаНДСДоИзменения_Key' => $original['СтавкаНДС_Key'] ?? null,
                'Содержание' => $item['name'],
                'СодержаниеДоИзменения' => $original['Содержание'] ?? $item['name'],
                'СтруктурнаяЕдиница_Key' => $original['СтруктурнаяЕдиница_Key'] ?? null,
            ];
            foreach ($before as $field => $value) {
                $row[$field.'ДоИзменения'] = $value;
                $row[$field.'ДоКорректировки'] = $value;
            }
            if ($sale) {
                $row['ТипНоменклатурыЗапас'] = $goods;
                $row['НомерСтрокиДокументаОснования'] = $original['LineNumber'] ?? null;
            }
            $rows[] = array_filter($row, fn (mixed $value): bool => $value !== null);
        }

        return $rows;
    }

    private function takeOriginal(array $item, array &$originals): array
    {
        $matches = array_filter($originals, fn (array $row): bool => ($row['Номенклатура_Key'] ?? null) === $item['ref_key']
            && abs((float) ($row['Количество'] ?? 0) - $item['before_quantity']) < 0.00001
            && abs((float) ($row['Всего'] ?? $row['Сумма'] ?? 0) - $item['before_amount']) < 0.011);
        if (count($matches) !== 1) {
            throw new DocumentException("Позиция «{$item['name']}» не совпадает однозначно со строкой документа-основания. Проверьте номенклатуру, количество и сумму до изменения.");
        }

        $index = array_key_first($matches);
        unset($originals[$index]);

        return $matches[$index];
    }
}
