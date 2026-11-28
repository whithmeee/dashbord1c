<?php

namespace App\Services\Documents;

use App\Services\Documents\Kinds\DocumentKinds;
use App\Services\OneCClient;
use App\Services\OneCConfiguration;

class UnfProfile implements ConfigurationProfile
{
    private const TYPES = [
        'invoice' => ['Document_СчетНаОплатуПоставщика', 'Запасы', null],
        'invoice_out' => ['Document_СчетНаОплату', 'Запасы', null],
        'receipt' => [OneCConfiguration::UNF_RECEIPT, 'Запасы', 'ПоступлениеОтПоставщика'],
        'receipt_mixed' => [OneCConfiguration::UNF_RECEIPT, 'Запасы', 'ПоступлениеОтПоставщика'],
        'receipt_services' => [OneCConfiguration::UNF_RECEIPT, 'Расходы', 'ПоступлениеОтПоставщика'],
        'sale' => [OneCConfiguration::UNF_SALE, 'Запасы', 'ПродажаПокупателю'],
        'sale_mixed' => [OneCConfiguration::UNF_SALE, 'Запасы', 'ПродажаПокупателю'],
        'sale_services' => ['Document_АктВыполненныхРабот', 'РаботыИУслуги', null],
        'return_to_supplier' => [OneCConfiguration::UNF_SALE, 'Запасы', 'ВозвратПоставщику'],
        'return_from_customer' => [OneCConfiguration::UNF_RECEIPT, 'Запасы', 'ВозвратОтПокупателя'],
    ];

    public function __construct(
        private readonly UnfDocumentVat $vat,
        private readonly UnfCashPayment $cash,
        private readonly UnfCorrection $correction,
    ) {}

    public function key(): string
    {
        return OneCConfiguration::Unf->value;
    }

    public function label(): string
    {
        return OneCConfiguration::Unf->label();
    }

    public function requiredEntities(): array
    {
        return ['Catalog_Контрагенты', 'Catalog_Организации', 'Catalog_Номенклатура', 'Catalog_СтавкиНДС'];
    }

    public function supports(array $schema): bool
    {
        if (isset($schema['Catalog_Организации'], $schema['Catalog_Контрагенты'], $schema['Catalog_СтавкиНДС'], $schema['Catalog_ДоговорыКонтрагентов'])
            && ($this->cash->entity(CashOrder::Receipt, $schema) !== null || $this->cash->entity(CashOrder::Expense, $schema) !== null)) {
            return true;
        }

        return OneCConfiguration::detect($schema) === OneCConfiguration::Unf
            && array_diff($this->requiredEntities(), array_keys($schema)) === []
            && collect(DocumentKinds::keys())->contains(fn (string $type): bool => $this->entity($type, $schema) !== null);
    }

    public function entity(string $type, array $schema): ?string
    {
        $order = CashOrder::tryFrom($type);
        if ($order !== null) {
            return $this->cash->entity($order, $schema);
        }

        if (UnfTaxInvoice::handles($type)) {
            return UnfTaxInvoice::entity($type, $schema);
        }

        if (UnfCorrection::supports($type)) {
            return UnfCorrection::entity($type, $schema);
        }

        $mapping = self::TYPES[$type] ?? null;
        if ($mapping === null) {
            return null;
        }

        [$entity, $part, $operation] = $mapping;
        $fields = $schema[$entity] ?? [];
        $required = ['Date', 'Posted', 'Организация_Key', 'Контрагент_Key', 'СуммаДокумента', 'СуммаВключаетНДС', 'НалогообложениеНДС', $part];
        if ($operation !== null) {
            $required[] = 'ВидОперации';
        }
        if ($type === 'receipt_mixed' && ($fields['Расходы'] ?? null) !== 'Collection') {
            return null;
        }
        if ($type === 'sale_mixed' && ! isset($schema[$entity.'_Запасы']['ТипНоменклатурыЗапас'])) {
            return null;
        }

        return array_diff($required, array_keys($fields)) === [] ? $entity : null;
    }

    public function payload(OneCClient $client, string $type, array $data, array $fields, array $refs): array
    {
        $order = CashOrder::tryFrom($type);
        if ($order !== null) {
            return $this->cash->payload($client, $order, $data, $fields, $refs);
        }

        if (UnfTaxInvoice::handles($type)) {
            return UnfTaxInvoice::payload($type, $data, $fields, $refs);
        }

        if (UnfCorrection::supports($type)) {
            return $this->correction->payload($client, $type, $data, $fields, $refs);
        }

        [$entity, $part, $operation] = self::TYPES[$type];
        $date = $data['date'].'T00:00:00';
        $incoming = $entity === OneCConfiguration::UNF_RECEIPT || $type === 'invoice';
        $warehouse = $data['warehouse_key'] ?? null;
        $vat = $this->vat->prepare($client, $data);
        $values = [
            'Date' => $date,
            'Posted' => false,
            'Организация_Key' => $refs['buyer'],
            'Контрагент_Key' => $refs['counterparty'],
            'Договор_Key' => $refs['contract'] ?? null,
            'ВалютаДокумента_Key' => $data['contract']['currency_key'] ?? null,
            'СтруктурнаяЕдиница_Key' => $warehouse,
            'ВидОперации' => $operation,
            'НомерВходящегоДокумента' => $incoming ? $data['number'] : null,
            'ДатаВходящегоДокумента' => $incoming ? $date : null,
            'СуммаДокумента' => $data['total'],
            'СуммаВключаетНДС' => false,
            'НалогообложениеНДС' => $vat['taxation'],
            'Комментарий' => "Создан ассистентом из файла (№ {$data['number']} от {$data['date']})",
        ];
        $payload = array_filter(
            $values,
            fn (mixed $value, string $field): bool => $value !== null && isset($fields[$field]),
            ARRAY_FILTER_USE_BOTH,
        );

        return $payload + $this->parts($type, $part, $data['items'], $vat['rows'], $warehouse);
    }

    private function parts(string $type, string $part, array $items, array $vat, ?string $warehouse): array
    {
        $parts = [$part => []];
        foreach ($items as $index => $item) {
            $service = ($item['line_type'] ?? '') === 'services';
            $target = $type === 'receipt_mixed' && $service ? 'Расходы' : $part;
            $parts[$target] ??= [];
            $itemWarehouse = str_ends_with($type, '_mixed') && $service ? null : $warehouse;
            $row = $this->row($item, count($parts[$target]), $vat[$index], $target, $itemWarehouse);
            if ($type === 'sale_mixed') {
                $row['ТипНоменклатурыЗапас'] = ! $service;
            }
            $parts[$target][] = $row;
        }

        return $parts;
    }

    private function row(array $item, int $index, array $vat, string $part, ?string $warehouse): array
    {
        $row = [
            'LineNumber' => (string) ($index + 1),
            'Номенклатура_Key' => $item['ref_key'],
            'Количество' => $item['quantity'],
            'Цена' => $vat['price'],
            'Сумма' => $vat['net'],
            'СтавкаНДС_Key' => $vat['key'],
            'СуммаНДС' => $vat['amount'],
            'Всего' => $item['amount'],
            'Содержание' => $item['name'],
        ];
        if ($part !== 'РаботыИУслуги' && $warehouse !== null) {
            $row['СтруктурнаяЕдиница_Key'] = $warehouse;
        }
        if (isset($item['unit_key'], $item['unit_type'])) {
            $row['ЕдиницаИзмерения'] = $item['unit_key'];
            $row['ЕдиницаИзмерения_Type'] = $item['unit_type'];
        }

        return $row;
    }
}
