<?php

namespace App\Services\Documents;

use App\Services\Documents\Kinds\DocumentKind;
use App\Services\Documents\Kinds\DocumentKinds;
use App\Services\OneCClient;
use Carbon\CarbonImmutable;

class AccountingProfile implements ConfigurationProfile
{
    private const ENTITIES = [
        'receipt' => 'Document_ПоступлениеТоваровУслуг',
        'receipt_services' => 'Document_ПоступлениеТоваровУслуг',
        'invoice' => 'Document_СчетНаОплатуПоставщика',
        'sale' => 'Document_РеализацияТоваровУслуг',
        'sale_services' => 'Document_РеализацияТоваровУслуг',
        'invoice_out' => 'Document_СчетНаОплатуПокупателю',
        'return_to_supplier' => 'Document_ВозвратТоваровПоставщику',
        'return_from_customer' => 'Document_ВозвратТоваровОтПокупателя',
        'factura_in' => 'Document_СчетФактураПолученный',
        'factura_out' => 'Document_СчетФактураВыданный',
        'correction_receipt' => 'Document_КорректировкаПоступления',
        'correction_receipt_services' => 'Document_КорректировкаПоступления',
        'correction_sale' => 'Document_КорректировкаРеализации',
        'correction_sale_services' => 'Document_КорректировкаРеализации',
    ];

    private const NOMENCLATURE_TYPE = 'StandardODATA.Catalog_Номенклатура';

    public function __construct(private readonly AccountingCashPayment $cash) {}

    public function key(): string
    {
        return 'accounting';
    }

    public function label(): string
    {
        return 'Бухгалтерия предприятия';
    }

    public function requiredEntities(): array
    {
        return [self::ENTITIES['receipt'], 'Catalog_Контрагенты', 'Catalog_Организации'];
    }

    public function supports(array $schema): bool
    {
        return array_diff($this->requiredEntities(), array_keys($schema)) === [];
    }

    public function entity(string $type, array $schema): ?string
    {
        $order = CashOrder::tryFrom($type);
        if ($order !== null) {
            return $this->cash->entity($order, $schema);
        }

        $kind = DocumentKinds::find($type);
        $entity = self::ENTITIES[$kind->isMixed() ? substr($type, 0, -6) : $type] ?? null;
        if ($kind->isMixed() && (($schema[$entity]['Товары'] ?? null) !== 'Collection' || ($schema[$entity]['Услуги'] ?? null) !== 'Collection')) {
            return null;
        }

        return $entity !== null && isset($schema[$entity]) ? $entity : null;
    }

    public function payload(OneCClient $client, string $type, array $data, array $fields, array $refs): array
    {
        $order = CashOrder::tryFrom($type);
        if ($order !== null) {
            return $this->cash->payload($client, $order, $data, $fields, $refs);
        }

        $kind = DocumentKinds::find($type);
        $date = CarbonImmutable::parse($data['date'])->format('Y-m-d\T00:00:00');
        $values = [
            'Date' => $date,
            'Posted' => false,
            'Организация_Key' => $refs['buyer'],
            'Контрагент_Key' => $refs['counterparty'],
            'ДоговорКонтрагента_Key' => $refs['contract'] ?? null,
            'Склад_Key' => ($data['warehouse_mode'] ?? 'none') === 'header' ? ($data['warehouse_key'] ?? null) : null,
            'СкладВСписке' => ($data['warehouse_mode'] ?? 'none') === 'items' ? true : null,
            'НомерВходящегоДокумента' => $kind->incomingNumber ? $data['number'] : null,
            'ДатаВходящегоДокумента' => $kind->incomingNumber ? $date : null,
            'СуммаДокумента' => $data['total'],
            'СуммаНДСДокумента' => $kind->vatTotal ? ($data['vat_total'] ?? null) : null,
            'Комментарий' => $this->comment($kind, $data),
        ] + $this->basis($kind, $refs['basis'] ?? null);

        $payload = array_filter(
            $values,
            fn (mixed $value, string $field): bool => isset($fields[preg_replace('/_Type$/', '', $field)]) && $value !== null,
            ARRAY_FILTER_USE_BOTH,
        );

        if ($kind->isMixed()) {
            $base = substr($type, 0, -6);
            [$goods, $services] = MixedDocumentLines::split($data['items']);

            return $payload + [
                'Товары' => $this->rows(DocumentKinds::find($base), ['items' => $goods] + $data),
                'Услуги' => $this->rows(DocumentKinds::find($base.'_services'), ['items' => $services] + $data),
            ];
        }

        return $kind->hasItems() ? $payload + [$kind->itemsPart => $this->rows($kind, $data)] : $payload;
    }

    private function basis(DocumentKind $kind, ?string $ref): array
    {
        if (! $kind->isCorrection() || $ref === null) {
            return [];
        }

        $field = $kind->isSale() ? 'ДокументРеализации' : 'ДокументПоступления';

        return [$field => $ref, "{$field}_Type" => 'StandardODATA.'.self::ENTITIES[$kind->basisKind]];
    }

    private function comment(DocumentKind $kind, array $data): string
    {
        if ($kind->incomingNumber) {
            return 'Создан ассистентом из файла';
        }

        $date = CarbonImmutable::parse($data['date'])->format('d.m.Y');

        return "Создан ассистентом из файла (№ {$data['number']} от {$date})";
    }

    private function rows(DocumentKind $kind, array $data): array
    {
        if ($kind->isCorrection()) {
            return $this->corrections($kind, $data['items']);
        }

        return $kind->itemsPart === 'Услуги'
            ? $this->services($data['items'])
            : $this->items($data['items'], ($data['warehouse_mode'] ?? 'none') === 'items');
    }

    private function corrections(DocumentKind $kind, array $items): array
    {
        $services = $kind->itemsPart === 'Услуги';

        return array_map(fn (array $item, int $index): array => array_filter([
            'LineNumber' => (string) ($index + 1),
            'Номенклатура_Key' => $services ? $item['ref_key'] : null,
            'Номенклатура' => $services ? null : $item['ref_key'],
            'Номенклатура_Type' => $services ? null : self::NOMENCLATURE_TYPE,
            'Содержание' => $services ? $item['name'] : null,
            'КоличествоДоКорректировки' => $item['before_quantity'] ?? null,
            'ЦенаДоКорректировки' => $item['before_price'] ?? null,
            'СуммаДоКорректировки' => $item['before_amount'] ?? null,
            'Количество' => $item['quantity'],
            'Цена' => $item['price'],
            'Сумма' => $item['amount'],
        ], fn (mixed $value): bool => $value !== null), $items, array_keys($items));
    }

    private function services(array $items): array
    {
        return array_map(fn (array $item, int $index): array => array_filter([
            'LineNumber' => (string) ($index + 1),
            'Номенклатура_Key' => $item['ref_key'],
            'Содержание' => $item['name'],
            'Количество' => $item['quantity'],
            'Цена' => $item['price'],
            'Сумма' => $item['amount'],
        ], fn (mixed $value): bool => $value !== null), $items, array_keys($items));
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
