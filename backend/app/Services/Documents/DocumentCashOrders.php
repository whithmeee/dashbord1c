<?php

namespace App\Services\Documents;

use App\Services\OneCClient;
use App\Services\OneCSchemaIndex;

class DocumentCashOrders
{
    private const EMPTY_REF = '00000000-0000-0000-0000-000000000000';

    public function __construct(private readonly OneCSchemaIndex $schemaIndex) {}

    public function apply(OneCClient $client, array $data, ?string $entity): array
    {
        $order = CashOrder::tryFrom($data['type']);
        if ($order === null || $entity !== $order->unfEntity()) {
            return $data;
        }

        $schema = $this->schemaIndex->load($client);
        $cash = $data['cash'];
        $rubles = $client->fetchTop('Catalog_Валюты', [
            '$select' => 'Ref_Key',
            '$filter' => "Code eq '643' and DeletionMark eq false",
        ], 2);
        $currency = count($rubles) === 1 ? $rubles[0]['Ref_Key'] ?? null : null;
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

        $selected = $cash['cash_key'] === null
            ? (count($options) === 1 ? reset($options) : null)
            : ($options[$cash['cash_key']] ?? null);
        $members = $this->schemaIndex->enumMembers($client, $order->unfEnum()) ?? [];

        $data['cash'] = [
            ...$cash,
            'available' => true,
            'options' => array_values($options),
            'cash_key' => $selected['key'] ?? null,
            'cash_name' => $selected['name'] ?? null,
            'currency_key' => $currency,
            'operation_available' => in_array($order->unfOperation(), $members, true),
        ];

        return $data;
    }
}
