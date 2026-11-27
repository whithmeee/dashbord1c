<?php

namespace App\Services\OrderAnalytics;

use App\Exceptions\OneCRejectedException;
use App\Services\OneCClient;
use App\Services\OneCConfiguration;
use App\Services\SalesChanges;
use Carbon\CarbonImmutable;

final class UnfOrderDeductions
{
    private const CARD_PAYMENT = 'Document_ОперацияПоПлатежнымКартам';

    public function __construct(private readonly UnfOrderData $data) {}

    public function expenses(OneCClient $client, array $orders, CarbonImmutable $from, CarbonImmutable $to, string $currency): ?array
    {
        $start = $from->toDateString().'T00:00:00';
        $end = $to->addDay()->toDateString().'T00:00:00';

        return $this->read(
            $client, $orders, $currency, OneCConfiguration::UNF_RECEIPT, 'Расходы',
            'Заказ_Key', 'Всего', 'ВалютаДокумента_Key',
            "ВидОперации eq 'ПоступлениеОтПоставщика' and Date ge datetime'{$start}' and Date lt datetime'{$end}'",
        );
    }

    public function commission(OneCClient $client, array $orders, string $currency): ?array
    {
        return $this->read(
            $client, $orders, $currency, self::CARD_PAYMENT, 'РасшифровкаПлатежа',
            'Заказ', 'СуммаКомиссии', 'ВалютаДенежныхСредств_Key',
        );
    }

    private function read(
        OneCClient $client,
        array $orders,
        string $currency,
        string $entity,
        string $table,
        string $orderField,
        string $amountField,
        string $currencyField,
        string $documentFilter = '',
    ): ?array {
        $reference = $orderField === 'Заказ' ? UnfOrderData::ORDERS : null;
        $posted = UnfOrderData::POSTED.($documentFilter === '' ? '' : " and {$documentFilter}");
        try {
            $rows = $this->data->linked(
                $client, "{$entity}_{$table}", $orderField, $orders, "Ref_Key,LineNumber,{$orderField},{$amountField}",
                order: 'Ref_Key,LineNumber', referenceType: $reference,
            );
            $headers = $this->data->linked($client, $entity, 'Ref_Key', array_column($rows, 'Ref_Key'), "Ref_Key,{$currencyField}", $posted);
        } catch (OneCRejectedException $exception) {
            if (! in_array($exception->getCode(), [400, 404], true)) {
                throw $exception;
            }

            return null;
        }

        $currencies = array_column($headers, $currencyField, 'Ref_Key');
        $totals = [];
        $seen = [];
        foreach ($rows as $row) {
            $key = $row['Ref_Key'];
            $line = $row['LineNumber'];
            if (! array_key_exists($key, $currencies) || isset($seen[$key][$line])) {
                continue;
            }
            $seen[$key][$line] = true;
            $order = $row[$orderField];
            if ($currencies[$key] !== $currency || (array_key_exists($order, $totals) && $totals[$order] === null)) {
                $totals[$order] = null;

                continue;
            }

            $totals[$order] = (string) SalesChanges::amount($totals[$order] ?? 0)->plus(SalesChanges::amount($row[$amountField]));
        }

        return $totals;
    }
}
