<?php

namespace App\Services;

use App\Exceptions\OneCException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

class CounterpartyActivity
{
    public const MONTHS = 12;

    private const TRADE_DOCUMENTS = [
        'Document_РеализацияТоваровУслуг',
        'Document_ПоступлениеТоваровУслуг',
        'Document_РасходнаяНакладная',
        'Document_ПриходнаяНакладная',
        'Document_АктВыполненныхРабот',
        'Document_ЗаказПокупателя',
        'Document_ЗаказПоставщику',
        'Document_ВозвратТоваровПоставщику',
        'Document_ВозвратТоваровОтПокупателя',
        'Document_СчетНаОплатуПоставщика',
        'Document_СчетНаОплатуПокупателю',
        'Document_СчетНаОплату',
    ];

    private const PAYMENT_DOCUMENTS = [
        'Document_ПоступлениеНаРасчетныйСчет',
        'Document_СписаниеСРасчетногоСчета',
        'Document_ПоступлениеНаСчет',
        'Document_РасходСоСчета',
        'Document_ПоступлениеБезналичныхДенежныхСредств',
        'Document_СписаниеБезналичныхДенежныхСредств',
        'Document_ПриходныйКассовыйОрдер',
        'Document_РасходныйКассовыйОрдер',
        'Document_ПоступлениеВКассу',
        'Document_РасходИзКассы',
    ];

    public function tradeByCounterparty(OneCClient $client, array $schema): ?array
    {
        $since = CarbonImmutable::now()->subMonths(self::MONTHS)->startOfMonth()->format('Y-m-d\T00:00:00');
        $tradeByCounterparty = [];
        $read = 0;

        foreach ([...self::TRADE_DOCUMENTS, ...self::PAYMENT_DOCUMENTS] as $entity) {
            $fields = $schema[$entity] ?? [];
            $reference = OneCCounterpartyReference::fields($fields);

            if ($reference === [] || ! isset($fields['Date'])) {
                continue;
            }

            $hasTradeDocument = in_array($entity, self::TRADE_DOCUMENTS, true);
            try {
                foreach ($this->documents($client, $entity, $fields, $reference, $since) as $document) {
                    $key = OneCCounterpartyReference::key($document);

                    if ($key !== '') {
                        $tradeByCounterparty[$key] = $hasTradeDocument || ($tradeByCounterparty[$key] ?? false);
                    }
                }
                $read++;
            } catch (OneCException $exception) {
                Log::warning('data_quality.activity_skipped', ['entity' => $entity, 'message' => $exception->getMessage()]);
            }
        }

        return $read === 0 ? null : $tradeByCounterparty;
    }

    private function documents(OneCClient $client, string $entity, array $fields, array $reference, string $since): array
    {
        $filter = "Date ge datetime'{$since}'".(isset($fields['DeletionMark']) ? ' and DeletionMark eq false' : '');

        return $client->fetchAll(
            $entity,
            ['$filter' => $filter, '$select' => implode(',', $reference)],
            (int) config('services.onec.query_aggregate_max_pages'),
        );
    }
}
