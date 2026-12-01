<?php

namespace App\Services\Receivables;

use App\Services\OneCClient;
use App\Services\OneCCounterpartyReference;
use Carbon\CarbonImmutable;

class ReceivablesDocuments
{
    public const SHIPMENTS = ['Document_РеализацияТоваровУслуг'];

    public const PAYMENTS = [
        'Document_ПоступлениеНаРасчетныйСчет',
        'Document_ПоступлениеБезналичныхДенежныхСредств',
        'Document_ПриходныйКассовыйОрдер',
    ];

    private const CUSTOMER_PAYMENT = 'ОплатаПокупателя';

    /**
     * @param  array<string, array<string, string>>  $schema
     * @param  list<string>  $entities
     * @return list<array<string, mixed>>
     */
    public function read(
        OneCClient $client,
        array $schema,
        array $entities,
        CarbonImmutable $from,
        CarbonImmutable $to,
        bool $customerPaymentsOnly = false,
        bool $withDate = false,
        bool $withDetails = false,
    ): array {
        $rows = [];

        foreach ($entities as $entity) {
            $fields = $schema[$entity] ?? [];
            $counterparty = OneCCounterpartyReference::fields($fields);

            if ($counterparty === [] || ! isset($fields['Date'], $fields['СуммаДокумента'])) {
                continue;
            }

            foreach ($client->fetchAll($entity, [
                '$filter' => $this->filter($fields, $from, $to, $customerPaymentsOnly),
                '$select' => implode(',', ['Ref_Key', ...$counterparty, 'СуммаДокумента', ...($withDate || $withDetails ? ['Date'] : []), ...($withDetails && isset($fields['Number']) ? ['Number'] : [])]),
            ], (int) config('services.onec.query_max_pages')) as $document) {
                $document['Контрагент_Key'] = OneCCounterpartyReference::key($document);
                $rows[] = $withDetails ? $document + ['entity' => $entity] : $document;
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, string>  $fields
     */
    private function filter(array $fields, CarbonImmutable $from, CarbonImmutable $to, bool $customerPaymentsOnly): string
    {
        $filter = "Date ge datetime'{$from->format('Y-m-d\T00:00:00')}' and Date lt datetime'{$to->format('Y-m-d\T00:00:00')}'"
            .' and DeletionMark eq false and Posted eq true';

        return $customerPaymentsOnly && isset($fields['ВидОперации'])
            ? $filter." and ВидОперации eq '".self::CUSTOMER_PAYMENT."'"
            : $filter;
    }
}
