<?php

namespace App\Services\Documents;

use App\Exceptions\DocumentException;
use App\Services\OneCClient;
use App\Services\OneCSchemaIndex;

class DocumentCashOrders
{
    private const EMPTY_REF = '00000000-0000-0000-0000-000000000000';

    public function __construct(
        private readonly OneCSchemaIndex $schemaIndex,
        private readonly AccountingCashPayment $accounting,
    ) {}

    public function assertCurrentConnection(OneCClient $client, array $data): void
    {
        if ($this->needsRecheck($client, $data)) {
            throw new DocumentException('Подключение к 1С изменилось. Сохраните и проверьте черновик заново.');
        }
    }

    public function clearStaleSelections(OneCClient $client, array $saved, array $data): array
    {
        if (isset($data['cash']) && $this->needsRecheck($client, $saved)) {
            unset($data['cash']['cash_key'], $data['buyer']['chosen_key'], $data['counterparty']['chosen_key'], $data['contract']['chosen_key']);
        }

        return $data;
    }

    private function needsRecheck(OneCClient $client, array $data): bool
    {
        return CashOrder::tryFrom($data['type'] ?? '') !== null
            && ($data['cash_connection'] ?? null) !== $client->cacheKey('cash-draft');
    }

    public function apply(OneCClient $client, array $data, ?string $entity): array
    {
        $order = CashOrder::tryFrom($data['type']);
        if ($order === null || $entity === null) {
            return $data;
        }

        $accounting = $entity === $order->accountingEntity();
        $cash = $data['cash'];
        $rubles = $client->fetchTop('Catalog_Валюты', [
            '$select' => 'Ref_Key',
            '$filter' => "Code eq '643' and DeletionMark eq false",
        ], 2);
        $currency = count($rubles) === 1 ? $rubles[0]['Ref_Key'] ?? null : null;
        $rows = $accounting ? $this->accounting->options($client) : $this->unfOptions($client, $currency);
        $options = array_column($rows, null, 'key');
        $selected = ($cash['cash_key'] ?? null) === null
            ? (count($options) === 1 ? reset($options) : null)
            : ($options[$cash['cash_key']] ?? null);
        $enum = $accounting ? $order->accountingEnum() : $order->unfEnum();
        $operation = $accounting ? $order->accountingOperation() : $order->unfOperation();
        $members = $this->schemaIndex->enumMembers($client, $enum) ?? [];

        $data['cash_connection'] = $client->cacheKey('cash-draft');
        $data['cash'] = [
            ...$cash,
            'available' => true,
            'options' => array_values($options),
            'cash_key' => $selected['key'] ?? null,
            'cash_name' => $selected['name'] ?? null,
            'currency_key' => $currency,
            'operation_available' => in_array($operation, $members, true),
        ];

        return $data;
    }

    private function unfOptions(OneCClient $client, ?string $currency): array
    {
        $schema = $this->schemaIndex->load($client);
        $fields = $schema['Catalog_Кассы'];
        $filter = 'DeletionMark eq false';
        if (isset($fields['Недействителен'])) {
            $filter .= ' and Недействителен eq false';
        }

        $select = isset($fields['ВалютаПоУмолчанию_Key'])
            ? 'Ref_Key,Description,ВалютаПоУмолчанию_Key'
            : 'Ref_Key,Description';
        $rows = $client->fetchAll('Catalog_Кассы', ['$select' => $select, '$filter' => $filter]);
        $options = [];
        foreach ($rows as $row) {
            $default = $row['ВалютаПоУмолчанию_Key'] ?? self::EMPTY_REF;
            if (isset($row['Ref_Key'], $row['Description']) && $row['Ref_Key'] !== self::EMPTY_REF
                && ($default === self::EMPTY_REF || $default === $currency)) {
                $options[$row['Ref_Key']] = ['key' => $row['Ref_Key'], 'name' => $row['Description']];
            }
        }

        return $options;
    }
}
