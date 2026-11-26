<?php

namespace App\Services\Documents;

use App\Exceptions\DocumentException;
use App\Services\OneCClient;

class UnfCashPayment
{
    private const HEADER = [
        'Date', 'Posted', 'Организация_Key', 'Контрагент_Key', 'Касса_Key', 'ВидОперации',
        'СуммаДокумента', 'ВалютаДенежныхСредств_Key', 'РасшифровкаПлатежа', 'НалогообложениеНДС',
    ];

    private const PAYMENT = ['LineNumber', 'Договор_Key', 'СуммаПлатежа', 'СуммаРасчетов', 'СтавкаНДС_Key', 'СуммаНДС'];

    public function __construct(private readonly UnfDocumentVat $vat) {}

    public function entity(CashOrder $order, array $schema): ?string
    {
        $entity = $order->unfEntity();
        $header = $schema[$entity] ?? [];
        $row = $schema[$entity.'_РасшифровкаПлатежа'] ?? [];

        return isset($schema['Catalog_Кассы'], $schema['Catalog_Валюты'])
            && array_diff([...self::HEADER, $order->partyField()], array_keys($header)) === []
            && array_diff(self::PAYMENT, array_keys($row)) === []
            ? $entity
            : null;
    }

    public function payload(OneCClient $client, CashOrder $order, array $data, array $fields, array $refs): array
    {
        $cash = $data['cash'];
        if ($cash['cash_key'] === null || empty($cash['currency_key']) || empty($refs['contract'])
            || $cash['operation'] !== $order->operation() || empty($cash['operation_available'])) {
            throw new DocumentException('Проверьте кассу, операцию, валюту и договор кассового ордера.');
        }

        $vat = $this->vat->payment($client, $data['total'], $data['vat_total'], $cash['vat_rate']);
        $comment = "Создан ассистентом из файла (№ {$data['number']} от {$data['date']})";
        if ($cash['purpose'] !== '' && $cash['purpose'] !== $cash['base']) {
            $comment .= '. '.$cash['purpose'];
        }

        return array_intersect_key([
            'Date' => $data['date'].'T00:00:00',
            'Posted' => false,
            'Организация_Key' => $refs['buyer'],
            'Контрагент_Key' => $refs['counterparty'],
            'Касса_Key' => $cash['cash_key'],
            'ВалютаДенежныхСредств_Key' => $cash['currency_key'],
            'ВидОперации' => $order->unfOperation(),
            'СуммаДокумента' => $data['total'],
            'Основание' => $cash['base'] !== '' ? $cash['base'] : $cash['purpose'],
            'Приложение' => $cash['application'],
            'Комментарий' => $comment,
            $order->partyField() => $data['counterparty']['name'],
            'НалогообложениеНДС' => $vat['taxation'],
            'РасшифровкаПлатежа' => [[
                'LineNumber' => '1',
                'Договор_Key' => $refs['contract'],
                'СуммаПлатежа' => $data['total'],
                'СуммаРасчетов' => $data['total'],
                'СтавкаНДС_Key' => $vat['row']['key'],
                'СуммаНДС' => $vat['row']['amount'],
            ]],
        ], $fields);
    }
}
