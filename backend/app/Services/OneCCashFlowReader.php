<?php

namespace App\Services;

use App\Exceptions\OneCException;
use Carbon\CarbonImmutable;

class OneCCashFlowReader
{
    public function __construct(private readonly OneCReportConfiguration $configuration) {}

    public function documents(OneCClient $client, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return $this->configuration->read(
            $client,
            fn (): array => [
                'receipts' => $this->read($client, 'Document_ПоступлениеНаРасчетныйСчет', $from, $to, 'ВалютаДокумента_Key'),
                'payments' => $this->read($client, 'Document_СписаниеСРасчетногоСчета', $from, $to, 'ВалютаДокумента_Key'),
            ],
            fn (): array => [
                'receipts' => $this->read($client, 'Document_ПоступлениеНаСчет', $from, $to, 'ВалютаДенежныхСредств_Key'),
                'payments' => $this->read($client, 'Document_РасходСоСчета', $from, $to, 'ВалютаДенежныхСредств_Key'),
            ],
        );
    }

    public function receipts(OneCClient $client, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return $this->configuration->read(
            $client,
            fn (): array => $this->read($client, 'Document_ПоступлениеНаРасчетныйСчет', $from, $to, 'ВалютаДокумента_Key'),
            fn (): array => $this->read($client, 'Document_ПоступлениеНаСчет', $from, $to, 'ВалютаДенежныхСредств_Key'),
        );
    }

    public function payments(OneCClient $client, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return $this->configuration->read(
            $client,
            fn (): array => $this->read($client, 'Document_СписаниеСРасчетногоСчета', $from, $to, 'ВалютаДокумента_Key'),
            fn (): array => $this->read($client, 'Document_РасходСоСчета', $from, $to, 'ВалютаДенежныхСредств_Key'),
        );
    }

    private function read(OneCClient $client, string $entity, CarbonImmutable $from, CarbonImmutable $to, string $currency): array
    {
        $rows = $client->fetchAll($entity, [
            '$select' => "Ref_Key,Date,Организация_Key,{$currency},СуммаДокумента,Posted,DeletionMark",
            '$filter' => "Date ge datetime'{$from->startOfDay()->format('Y-m-d\\TH:i:s')}'"
                ." and Date le datetime'{$to->endOfDay()->format('Y-m-d\\TH:i:s')}'"
                .' and Posted eq true and DeletionMark eq false',
        ]);
        $unique = [];

        foreach ($rows as $row) {
            $key = (string) ($row['Ref_Key'] ?? '');
            if ($key === '') {
                throw new OneCException('1С вернула денежный документ без Ref_Key.');
            }
            if (($row['Posted'] ?? true) === false || ($row['DeletionMark'] ?? false) === true) {
                continue;
            }
            $unique[$key] = $row + ['ВалютаДокумента_Key' => $row[$currency] ?? null];
        }

        return array_values($unique);
    }
}
