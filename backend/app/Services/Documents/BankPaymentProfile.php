<?php

namespace App\Services\Documents;

final class BankPaymentProfile
{
    private const MAP = [
        'accounting' => [
            'incoming' => ['Document_ПоступлениеНаРасчетныйСчет', 'ОплатаПокупателя'],
            'outgoing' => ['Document_СписаниеСРасчетногоСчета', 'ОплатаПоставщику'],
            'account' => 'СчетОрганизации_Key',
            'party' => 'Контрагент',
            'currency' => 'ВалютаДокумента_Key',
            'contract' => 'ДоговорКонтрагента_Key',
            'settlement' => 'СуммаВзаиморасчетов',
        ],
        'unf' => [
            'incoming' => ['Document_ПоступлениеНаСчет', 'ОтПокупателя'],
            'outgoing' => ['Document_РасходСоСчета', 'Поставщику'],
            'account' => 'БанковскийСчет_Key',
            'party' => 'Контрагент_Key',
            'currency' => 'ВалютаДенежныхСредств_Key',
            'contract' => 'Договор_Key',
            'settlement' => 'СуммаРасчетов',
        ],
    ];

    public static function settings(string $profile, string $direction, array $schema): ?array
    {
        $map = self::MAP[$profile];
        [$entity, $operation] = $map[$direction];
        $header = $schema[$entity] ?? [];
        $detail = $schema[$entity.'_РасшифровкаПлатежа'] ?? [];

        if (! isset($header['Date'], $header['Posted'], $header['DeletionMark'], $header['Организация_Key'],
            $header['ВидОперации'], $header['СуммаДокумента'], $header[$map['account']], $header[$map['party']],
            $header[$map['currency']], $header['НазначениеПлатежа'], $header['НомерВходящегоДокумента'],
            $header['ДатаВходящегоДокумента'], $detail['LineNumber'], $detail[$map['contract']],
            $detail['СуммаПлатежа'], $detail[$map['settlement']]) || ($header['РасшифровкаПлатежа'] ?? '') !== 'Collection') {
            return null;
        }

        return $map + ['entity' => $entity, 'operation' => $operation, 'header' => $header, 'detail' => $detail];
    }

    public static function payload(array $settings, array $account, array $row, string $party, string $contract): array
    {
        $amount = $row['amount_minor'] / 100;
        $date = $row['date'].'T00:00:00';
        $line = array_intersect_key([
            'LineNumber' => '1',
            $settings['contract'] => $contract,
            'СуммаПлатежа' => $amount,
            $settings['settlement'] => $amount,
            'Курс' => 1,
            'Кратность' => 1,
            'КурсВзаиморасчетов' => 1,
            'КратностьВзаиморасчетов' => 1,
        ], $settings['detail']);

        $header = array_intersect_key(array_filter([
            'Date' => $date,
            'Posted' => false,
            'Организация_Key' => $account['organization'],
            $settings['account'] => $account['key'],
            $settings['party'] => $party,
            $settings['currency'] => $account['currency'],
            $settings['contract'] => $contract,
            'ВидОперации' => $settings['operation'],
            'НомерВходящегоДокумента' => $row['number'],
            'ДатаВходящегоДокумента' => $date,
            'НазначениеПлатежа' => $row['purpose'],
            'СуммаДокумента' => $amount,
            'СчетБанк_Key' => $account['accounting_account'] ?? null,
            'Комментарий' => 'Создан ассистентом из банковской выписки',
            'РасшифровкаПлатежа' => [$line],
        ], fn (mixed $value): bool => $value !== null), $settings['header']);

        return $settings['party'] === 'Контрагент'
            ? $header + ['Контрагент_Type' => 'StandardODATA.Catalog_Контрагенты']
            : $header;
    }
}
