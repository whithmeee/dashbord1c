<?php

namespace App\Services;

use App\Exceptions\OneCException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

class CounterpartyActivity
{
    public const MONTHS = 12;

    private const ENTITIES = [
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

    /**
     * @param  array<string, array<string, string>>  $schema
     * @return array<string, true>|null counterparties that had documents lately; null when no document kind could be read
     */
    public function keys(OneCClient $client, array $schema): ?array
    {
        $since = CarbonImmutable::now()->subMonths(self::MONTHS)->startOfMonth()->format('Y-m-d\T00:00:00');
        $keys = [];
        $read = 0;

        foreach (self::ENTITIES as $entity) {
            $fields = $schema[$entity] ?? [];
            $reference = OneCCounterpartyReference::fields($fields);

            if ($reference === [] || ! isset($fields['Date'])) {
                continue;
            }

            try {
                foreach ($this->documents($client, $entity, $fields, $reference, $since) as $document) {
                    $key = OneCCounterpartyReference::key($document);

                    if ($key !== '') {
                        $keys[$key] = true;
                    }
                }
                $read++;
            } catch (OneCException $exception) {
                Log::warning('data_quality.activity_skipped', ['entity' => $entity, 'message' => $exception->getMessage()]);
            }
        }

        return $read === 0 ? null : $keys;
    }

    /**
     * @param  array<string, string>  $fields
     * @param  list<string>  $reference
     * @return list<array<string, mixed>>
     */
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
