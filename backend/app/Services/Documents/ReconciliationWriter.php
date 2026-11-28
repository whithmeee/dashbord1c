<?php

namespace App\Services\Documents;

use App\Exceptions\DocumentException;
use App\Services\OneCClient;

final class ReconciliationWriter
{
    private const TARGETS = [
        'accounting' => ['Document_АктСверкиВзаиморасчетов', 'ДатаНачала', 'ДатаОкончания', 'ПоДаннымОрганизации', 'ПоДаннымКонтрагента'],
        'unf' => ['Document_СверкаВзаиморасчетов', 'НачалоПериода', 'КонецПериода', 'ДанныеОрганизации', 'ДанныеКонтрагента'],
    ];

    public function entity(string $profile, array $schema): ?string
    {
        [$entity, $start, $end, $own, $other] = self::TARGETS[$profile];
        $header = $schema[$entity] ?? [];
        $fields = ['Date', 'Posted', 'Организация_Key', 'Контрагент_Key', 'ВалютаДокумента_Key', 'ЭтоДокументКонтрагента', 'Комментарий', $start, $end];
        $balances = $profile === 'accounting' ? ['ОстатокНаНачало', 'ОстатокНаНачалоПоДаннымКонтрагента'] : ['СальдоНачалоПериода'];
        if (! isset($schema['Catalog_Валюты']) || array_diff([...$fields, ...$balances], array_keys($header)) !== []) {
            return null;
        }

        return ($header[$own] ?? null) === 'Collection' && ($header[$other] ?? null) === 'Collection' ? $entity : null;
    }

    public function payload(OneCClient $client, string $profile, array $data, array $fields, array $refs): array
    {
        $source = $data['reconciliation'] ?? null;
        if (ReconciliationDraft::issues($source) !== []) {
            throw new DocumentException('Сохраните и проверьте черновик акта сверки перед записью.');
        }

        [, $start, $end, $own, $other] = self::TARGETS[$profile];
        $foreign = $source['side'] === 'recipient';
        $currency = $this->currency($client, $source['currency']);
        $rows = [];
        foreach ($source['rows'] as $index => $row) {
            $rows[] = $profile === 'accounting' ? $this->accountingRow($row, $index) : $this->unfRow($row, $index, $foreign, $currency);
        }

        $values = [
            'Date' => $this->date($data['date']),
            'Posted' => false,
            'Организация_Key' => $refs['buyer'],
            'Контрагент_Key' => $refs['counterparty'],
            'ВалютаДокумента_Key' => $currency,
            'ЭтоДокументКонтрагента' => $foreign,
            'Комментарий' => $this->comment($data, $source),
            $start => $this->date($source['from']),
            $end => $this->date($source['to']),
            $foreign ? $other : $own => $rows,
        ];
        if ($profile === 'accounting') {
            $balance = $foreign ? 'ОстатокНаНачалоПоДаннымКонтрагента' : 'ОстатокНаНачало';
            $values[$balance] = ReconciliationDraft::opening($source);
            if ($foreign) {
                $values['НомерВходящегоДокумента'] = $data['number'];
                $values['ДатаВходящегоДокумента'] = $this->date($data['date']);
            }
        } else {
            $values['Статус'] = 'Создана';
            if (! $foreign) {
                $values['СальдоНачалоПериода'] = ReconciliationDraft::opening($source);
            }
        }

        return array_intersect_key($values, $fields);
    }

    private function currency(OneCClient $client, string $code): string
    {
        $rows = $client->fetchTop('Catalog_Валюты', [
            '$select' => 'Ref_Key',
            '$filter' => "Code eq '{$code}' and DeletionMark eq false",
        ], 2);
        if (count($rows) !== 1 || empty($rows[0]['Ref_Key'])) {
            throw new DocumentException('Не удалось однозначно найти валюту акта сверки в справочнике 1С.');
        }

        return $rows[0]['Ref_Key'];
    }

    private function accountingRow(array $row, int $index): array
    {
        return [
            'LineNumber' => (string) ($index + 1),
            'Дата' => $this->date($row['date']),
            'ДатаДокумента' => $this->date($row['document_date'] ?: $row['date']),
            'НомерДокумента' => $row['document_number'],
            'НаименованиеДокумента' => $row['document_name'],
            'НаименованиеОперации' => $row['description'],
            'Представление' => $this->description($row),
            'Дебет' => $row['debit'],
            'Кредит' => $row['credit'],
        ];
    }

    private function unfRow(array $row, int $index, bool $foreign, string $currency): array
    {
        return [
            'LineNumber' => (string) ($index + 1),
            'ДатаОперации' => $this->date($row['date']),
            'НаименованиеОперации' => $row['description'],
            'ОписаниеДокумента' => $this->description($row),
            'СуммаДолгКонтрагента' => $foreign ? $row['credit'] : $row['debit'],
            'СуммаДолгОрганизации' => $foreign ? $row['debit'] : $row['credit'],
        ] + ($foreign ? [
            'ВалютаДокумента_Key' => $currency,
            'ВхДатаДокумента' => $this->date($row['document_date'] ?: $row['date']),
            'ВхНомерДокумента' => $row['document_number'],
        ] : [
            'ВалютаДоговора_Key' => $currency,
            'ДатаДокумента' => $this->date($row['document_date'] ?: $row['date']),
            'НомерДокумента' => $row['document_number'],
        ]);
    }

    private function description(array $row): string
    {
        return implode(' · ', array_filter([trim($row['document_name'].' '.$row['document_number']), $row['contract']]));
    }

    private function date(string $date): string
    {
        return $date.'T00:00:00';
    }

    private function comment(array $data, array $source): string
    {
        return "Импорт XML акта сверки № {$data['number']} от {$data['date']}. Данные отправителя, валюта {$source['currency']}. "
            ."Начало: Дт {$source['opening_debit']}, Кт {$source['opening_credit']}. "
            ."Обороты: Дт {$source['turnover_debit']}, Кт {$source['turnover_credit']}. "
            ."Конец: Дт {$source['closing_debit']}, Кт {$source['closing_credit']}.";
    }
}
