<?php

namespace App\Services\OrderAnalytics;

use App\Services\OneCClient;
use App\Services\OneCConfiguration;
use App\Services\SalesChanges;
use Brick\Math\BigDecimal;

final class UnfOrderInvoices
{
    public function __construct(private readonly UnfOrderData $data) {}

    public function sales(OneCClient $client, array $orders, string $currency, ?string $manufacturer): array
    {
        [$headers, $lines] = $this->read($client, $orders, OneCConfiguration::UNF_SALE, 'ПродажаПокупателю', $manufacturer !== null);
        $keys = array_fill_keys($orders, true);

        return [
            $this->allocate($headers, $lines, $keys, $currency, true),
            $manufacturer === null ? null : $this->quantities($client, $headers, $lines, $keys, $currency, $manufacturer),
        ];
    }

    public function supportsSalesLinks(array $schema): bool
    {
        $entity = OneCConfiguration::UNF_SALE;
        $header = $schema[$entity] ?? [];
        $lines = $schema[$entity.'_Запасы'] ?? [];

        return isset($header['Ref_Key'], $header['DeletionMark'], $header['ВидОперации'])
            && ($this->hasOrderReference($header) || isset($lines['ЗаказПокупателя_Key']) || $this->hasOrderReference($lines));
    }

    public function withSalesInvoice(OneCClient $client, array $schema, array $orders): array
    {
        $entity = OneCConfiguration::UNF_SALE;
        $items = $entity.'_Запасы';
        $filter = "DeletionMark eq false and ВидОперации eq 'ПродажаПокупателю'";
        $found = [];
        if ($this->hasOrderReference($schema[$entity])) {
            $headers = $this->data->linked($client, $entity, 'Заказ', $orders, 'Ref_Key,Заказ,Заказ_Type', $filter,
                referenceType: UnfOrderData::ORDERS);
            foreach ($headers as $header) {
                $order = $this->orderReference($header);
                if ($order !== null) {
                    $found[$order] = true;
                }
            }
        }

        $lines = $schema[$items] ?? [];
        $remaining = array_diff($orders, array_keys($found));
        $byKey = isset($lines['ЗаказПокупателя_Key'])
            ? $this->data->linked($client, $items, 'ЗаказПокупателя_Key', $remaining, 'Ref_Key,ЗаказПокупателя_Key', order: 'Ref_Key,LineNumber')
            : [];
        $byReference = $this->hasOrderReference($lines)
            ? $this->data->linked($client, $items, 'Заказ', $remaining, 'Ref_Key,Заказ,Заказ_Type', order: 'Ref_Key,LineNumber', referenceType: UnfOrderData::ORDERS)
            : [];
        $headers = $this->data->linked($client, $entity, 'Ref_Key', [...array_column($byKey, 'Ref_Key'), ...array_column($byReference, 'Ref_Key')], 'Ref_Key', $filter);
        $active = array_fill_keys(array_column($headers, 'Ref_Key'), true);

        foreach ([...$byKey, ...$byReference] as $line) {
            $order = $this->lineOrder($line, null);
            if ($order !== null && isset($active[$line['Ref_Key']])) {
                $found[$order] = true;
            }
        }

        return $found;
    }

    private function hasOrderReference(array $fields): bool
    {
        return isset($fields['Заказ']);
    }

    public function receipts(OneCClient $client, array $orders, string $currency): array
    {
        [$headers, $lines] = $this->read($client, $orders, OneCConfiguration::UNF_RECEIPT, 'ПоступлениеОтПоставщика');

        return $this->allocate($headers, $lines, array_fill_keys($orders, true), $currency, false);
    }

    private function read(OneCClient $client, array $orders, string $entity, string $operation, bool $withProducts = false): array
    {
        $items = $entity.'_Запасы';
        $sale = $entity === OneCConfiguration::UNF_SALE;
        $filter = ($sale ? 'DeletionMark eq false' : UnfOrderData::POSTED)." and ВидОперации eq '{$operation}'";
        $select = 'Ref_Key,Заказ,Заказ_Type,ВалютаДокумента_Key,СуммаДокумента,Posted';
        $lineOrder = 'Ref_Key,LineNumber';
        $lineSelect = 'Ref_Key,LineNumber,ЗаказПокупателя_Key,Всего'.($sale ? ',Заказ,Заказ_Type' : '');
        if ($withProducts) {
            $lineSelect .= ',Номенклатура_Key,Количество';
        }

        $matched = $this->data->linked($client, $items, 'ЗаказПокупателя_Key', $orders, 'Ref_Key', order: $lineOrder);
        if ($sale) {
            $matched = array_merge($matched, $this->data->linked($client, $items, 'Заказ', $orders, 'Ref_Key', order: $lineOrder, referenceType: UnfOrderData::ORDERS));
        }
        $headers = $this->data->linked($client, $entity, 'Заказ', $orders, $select, $filter, referenceType: UnfOrderData::ORDERS);
        $direct = array_column($headers, null, 'Ref_Key');
        $other = $this->data->linked($client, $entity, 'Ref_Key', array_diff(array_column($matched, 'Ref_Key'), array_keys($direct)), $select, $filter);
        $headers = $direct + array_column($other, null, 'Ref_Key');
        $lines = $this->data->linked($client, $items, 'Ref_Key', array_keys($headers), $lineSelect, order: $lineOrder);

        return [$headers, $lines];
    }

    public function allocate(array $headers, array $lines, array $orders, string $currency, bool $useDocumentTotal): array
    {
        $byInvoice = [];
        foreach ($lines as $line) {
            $byInvoice[$line['Ref_Key']][$line['LineNumber']] = $line;
        }

        $totals = [];
        foreach ($headers as $key => $header) {
            $assigned = $this->assigned($header, $byInvoice[$key] ?? [], $useDocumentTotal);
            foreach (array_intersect_key($assigned, $orders) as $order => $value) {
                if (! $header['Posted']) {
                    if (! array_key_exists($order, $totals)) {
                        $totals[$order] = '0.00';
                    }

                    continue;
                }
                if ($header['ВалютаДокумента_Key'] !== $currency || (array_key_exists($order, $totals) && $totals[$order] === null)) {
                    $totals[$order] = null;

                    continue;
                }

                $totals[$order] = (string) SalesChanges::amount($totals[$order] ?? 0)->plus($value);
            }
        }

        return $totals;
    }

    private function assigned(array $header, array $lines, bool $useDocumentTotal): array
    {
        $direct = $this->orderReference($header);
        $assigned = [];
        foreach ($lines as $line) {
            $order = $this->lineOrder($line, $direct);
            if ($order !== null) {
                $assigned[$order] = ($assigned[$order] ?? BigDecimal::zero())->plus(SalesChanges::amount($line['Всего']));
            }
        }

        if ($useDocumentTotal && $direct !== null && array_diff(array_keys($assigned), [$direct]) === []) {
            return [$direct => SalesChanges::amount($header['СуммаДокумента'])];
        }

        return $assigned;
    }

    private function quantities(OneCClient $client, array $headers, array $lines, array $orders, string $currency, string $manufacturer): array
    {
        $products = $this->data->linked(
            $client, UnfOrderData::PRODUCTS, 'Ref_Key', array_column($lines, 'Номенклатура_Key'), 'Ref_Key',
            "Производитель_Key eq guid'{$manufacturer}'",
        );
        $matching = array_fill_keys(array_column($products, 'Ref_Key'), true);
        $quantities = [];
        $seen = [];
        foreach ($lines as $line) {
            $key = $line['Ref_Key'];
            $lineNumber = $line['LineNumber'];
            $header = $headers[$key];
            $order = $this->lineOrder($line, $this->orderReference($header));
            if (! $header['Posted'] || $header['ВалютаДокумента_Key'] !== $currency || ! isset($orders[$order], $matching[$line['Номенклатура_Key']]) || isset($seen[$key][$lineNumber])) {
                continue;
            }
            $seen[$key][$lineNumber] = true;
            $quantities[$order] = (string) SalesChanges::amount($quantities[$order] ?? 0)->plus(SalesChanges::amount($line['Количество']));
        }

        return $quantities;
    }

    private function lineOrder(array $line, ?string $direct): ?string
    {
        $key = $line['ЗаказПокупателя_Key'] ?? UnfOrderData::EMPTY_KEY;

        return $key === UnfOrderData::EMPTY_KEY ? ($this->orderReference($line) ?? $direct) : $key;
    }

    private function orderReference(array $row): ?string
    {
        return ($row['Заказ_Type'] ?? null) === 'StandardODATA.'.UnfOrderData::ORDERS ? $row['Заказ'] : null;
    }
}
