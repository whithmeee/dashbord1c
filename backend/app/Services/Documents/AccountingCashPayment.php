<?php

namespace App\Services\Documents;

use App\Exceptions\DocumentException;
use App\Exceptions\OneCRejectedException;
use App\Services\OneCClient;
use App\Services\OneCSchemaIndex;

final class AccountingCashPayment
{
    private const HEADER = ['Date', 'Posted', 'Организация_Key', 'Контрагент', 'СчетКасса_Key', 'ВидОперации',
        'СуммаДокумента', 'ВалютаДокумента_Key', 'РасшифровкаПлатежа'];

    private const PAYMENT = ['LineNumber', 'ДоговорКонтрагента_Key', 'СуммаПлатежа', 'СуммаВзаиморасчетов',
        'СпособПогашенияЗадолженности', 'КурсВзаиморасчетов', 'КратностьВзаиморасчетов', 'СтавкаНДС', 'СуммаНДС'];

    public function __construct(private readonly OneCSchemaIndex $schemaIndex) {}

    public function entity(CashOrder $order, array $schema): ?string
    {
        $entity = $order->accountingEntity();
        $header = $schema[$entity] ?? [];
        $row = $schema[$entity.'_РасшифровкаПлатежа'] ?? [];

        return isset($schema['Catalog_Валюты'], $schema['Catalog_ДоговорыКонтрагентов'])
            && ($header['Контрагент'] ?? '') === 'String'
            && ($header['РасшифровкаПлатежа'] ?? '') === 'Collection'
            && array_diff([...self::HEADER, $order->partyField()], array_keys($header)) === []
            && array_diff(self::PAYMENT, array_keys($row)) === []
            ? $entity
            : null;
    }

    public function options(OneCClient $client): array
    {
        try {
            $accounts = $client->fetchTop('ChartOfAccounts_Хозрасчетный', [
                '$select' => 'Ref_Key,Description',
                '$filter' => "Code eq '50.01' and DeletionMark eq false",
            ], 2);
        } catch (OneCRejectedException) {
            return [];
        }

        return array_map(fn (array $account): array => [
            'key' => $account['Ref_Key'],
            'name' => '50.01 · '.$account['Description'],
        ], array_filter($accounts, fn (array $account): bool => isset($account['Ref_Key'], $account['Description'])));
    }

    public function payload(OneCClient $client, CashOrder $order, array $data, array $fields, array $refs): array
    {
        $cash = $data['cash'];
        if (empty($cash['cash_key']) || empty($cash['currency_key']) || empty($refs['contract'])
            || $cash['operation'] !== $order->operation() || empty($cash['operation_available'])) {
            throw new DocumentException('Проверьте счёт кассы, операцию, валюту и договор кассового ордера.');
        }

        if (($data['contract']['currency_key'] ?? $cash['currency_key']) !== $cash['currency_key']) {
            throw new DocumentException('Для рублёвого кассового ордера выберите договор с расчётами в рублях.');
        }

        $vat = $this->vatRate($client, (float) $data['total'], (float) $data['vat_total'], $cash['vat_rate']);
        $comment = "Создан ассистентом из файла (№ {$data['number']} от {$data['date']})";
        if ($cash['purpose'] !== '' && $cash['purpose'] !== $cash['base']) {
            $comment .= '. '.$cash['purpose'];
        }

        return array_intersect_key([
            'Date' => $data['date'].'T00:00:00',
            'Posted' => false,
            'ВидОперации' => $order->accountingOperation(),
            'Организация_Key' => $refs['buyer'],
            'ДоговорКонтрагента_Key' => $refs['contract'],
            'СчетКасса_Key' => $cash['cash_key'],
            'ВалютаДокумента_Key' => $cash['currency_key'],
            'СуммаДокумента' => $data['total'],
            'СтавкаНДС' => $vat,
            'Основание' => $cash['base'] ?: $cash['purpose'],
            'Приложение' => $cash['application'],
            'Комментарий' => $comment,
            $order->partyField() => $data['counterparty']['name'],
        ], $fields) + [
            'Контрагент' => $refs['counterparty'],
            'Контрагент_Type' => 'StandardODATA.Catalog_Контрагенты',
            'РасшифровкаПлатежа' => [[
                'LineNumber' => '1',
                'ДоговорКонтрагента_Key' => $refs['contract'],
                'СпособПогашенияЗадолженности' => 'Автоматически',
                'СуммаПлатежа' => $data['total'],
                'СуммаВзаиморасчетов' => $data['total'],
                'КурсВзаиморасчетов' => 1,
                'КратностьВзаиморасчетов' => '1',
                'СтавкаНДС' => $vat,
                'СуммаНДС' => $data['vat_total'],
            ]],
        ];
    }

    private function vatRate(OneCClient $client, float $total, float $amount, string $text): string
    {
        $rates = $this->schemaIndex->enumMembers($client, 'СтавкиНДС') ?? [];
        $text = preg_replace('/[\s%]+/u', '', mb_strtolower(trim($text))) ?? '';
        if (in_array($text, ['безндс', 'необлагается'], true) || ($text === '' && $amount === 0.0)) {
            $matches = $amount === 0.0 && in_array('БезНДС', $rates, true) ? ['БезНДС'] : [];
        } else {
            $matches = array_values(array_filter($rates, function (string $rate) use ($text, $total, $amount): bool {
                if (preg_match('/^НДС(\d+)$/u', $rate, $parts) !== 1) {
                    return false;
                }
                $percent = (int) $parts[1];

                return ($text === '' || in_array($text, [$parts[1], mb_strtolower($rate)], true))
                    && abs(round($total * $percent / (100 + $percent), 2) - $amount) < 0.011;
            }));
        }

        if (count($matches) !== 1) {
            throw new DocumentException('Проверьте ставку и сумму НДС кассового ордера по справочнику 1С.');
        }

        return $matches[0];
    }
}
