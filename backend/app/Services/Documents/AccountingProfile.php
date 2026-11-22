<?php

namespace App\Services\Documents;

use Carbon\CarbonImmutable;

class AccountingProfile implements ConfigurationProfile
{
    private const ENTITIES = [
        'receipt' => 'Document_ПоступлениеТоваровУслуг',
        'invoice' => 'Document_СчетНаОплатуПоставщика',
    ];

    public function key(): string
    {
        return 'accounting';
    }

    public function label(): string
    {
        return 'Бухгалтерия предприятия';
    }

    public function supports(array $schema): bool
    {
        return isset($schema[self::ENTITIES['receipt']], $schema['Catalog_Контрагенты'], $schema['Catalog_Организации']);
    }

    public function entity(string $type, array $schema): ?string
    {
        $entity = self::ENTITIES[$type] ?? null;

        return $entity !== null && isset($schema[$entity]) ? $entity : null;
    }

    public function payload(string $type, array $data, array $fields, array $refs): array
    {
        $date = CarbonImmutable::parse($data['date'])->format('Y-m-d\T00:00:00');
        $values = [
            'Date' => $date,
            'Posted' => false,
            'Организация_Key' => $refs['buyer'],
            'Контрагент_Key' => $refs['counterparty'],
            'ДоговорКонтрагента_Key' => $refs['contract'] ?? null,
            'Склад_Key' => ($data['warehouse_mode'] ?? 'none') === 'header' ? ($data['warehouse_key'] ?? null) : null,
            'НомерВходящегоДокумента' => $data['number'],
            'ДатаВходящегоДокумента' => $date,
            'СуммаДокумента' => $data['total'],
            'Комментарий' => 'Создан ассистентом из файла',
        ];

        $payload = array_filter(
            $values,
            fn (mixed $value, string $field): bool => isset($fields[$field]) && $value !== null,
            ARRAY_FILTER_USE_BOTH,
        );

        return $type === 'receipt'
            ? $payload + ['Товары' => $this->items($data['items'], ($data['warehouse_mode'] ?? 'none') === 'items')]
            : $payload;
    }

    private function items(array $items, bool $includeWarehouse): array
    {
        return array_map(fn (array $item, int $index): array => array_filter([
            'LineNumber' => (string) ($index + 1),
            'Номенклатура_Key' => $item['ref_key'],
            'ЕдиницаИзмерения_Key' => $this->changedUnit($item),
            'Склад_Key' => $includeWarehouse ? ($item['warehouse_key'] ?? null) : null,
            'Количество' => $item['quantity'],
            'Цена' => $item['price'],
            'Сумма' => $item['amount'],
        ], fn (mixed $value): bool => $value !== null), $items, array_keys($items));
    }

    private function changedUnit(array $item): ?string
    {
        $chosen = $item['unit_key'] ?? null;
        $card = $item['catalog_unit_key'] ?? null;

        return $chosen !== null && $card !== null && $chosen !== $card ? $chosen : null;
    }
}
