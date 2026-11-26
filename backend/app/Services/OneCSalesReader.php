<?php

namespace App\Services;

use App\Exceptions\OneCException;
use App\Exceptions\OneCRejectedException;
use Carbon\CarbonImmutable;

class OneCSalesReader
{
    private const POSTED = 'Posted eq true and DeletionMark eq false';

    private const UNF_SALE = " and ВидОперации eq 'ПродажаПокупателю'";

    private const UNF_ACT = 'Document_АктВыполненныхРабот';

    public function __construct(
        private readonly OneCReportConfiguration $configuration,
        private readonly OneCSchemaIndex $schemaIndex,
    ) {}

    public function latestDate(OneCClient $client): ?CarbonImmutable
    {
        $query = [
            '$select' => 'Date',
            '$orderby' => 'Date desc',
        ];
        $row = $this->configuration->read(
            $client,
            fn (): ?array => $client->fetchOne(OneCConfiguration::ACCOUNTING_SALE, $query + ['$filter' => self::POSTED]),
            fn (): ?array => $this->latestUnf($client, $query),
        );

        return isset($row['Date']) ? CarbonImmutable::parse((string) $row['Date']) : null;
    }

    public function documents(OneCClient $client, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $filter = "Date ge datetime'{$from->startOfDay()->format('Y-m-d\\TH:i:s')}'"
            ." and Date le datetime'{$to->endOfDay()->format('Y-m-d\\TH:i:s')}'"
            .' and '.self::POSTED;
        $query = [
            '$select' => 'Ref_Key,Date,Контрагент_Key,Организация_Key,ВалютаДокумента_Key,СуммаДокумента,Posted,DeletionMark',
        ];
        $rows = $this->configuration->read(
            $client,
            fn (): array => $client->fetchAll(OneCConfiguration::ACCOUNTING_SALE, $query + ['$filter' => $filter]),
            fn (): array => $this->unfDocuments($client, $query, $filter),
        );
        $unique = [];

        foreach ($rows as $row) {
            $key = (string) ($row['Ref_Key'] ?? '');
            if ($key === '') {
                throw new OneCException('1С вернула реализацию без Ref_Key.');
            }
            if (isset($unique[$key])) {
                continue;
            }
            if (($row['Posted'] ?? true) === false || ($row['DeletionMark'] ?? false) === true) {
                continue;
            }
            $unique[$key] = $row;
        }

        return array_values($unique);
    }

    private function latestUnf(OneCClient $client, array $query): ?array
    {
        $latest = null;
        foreach ($this->unfSources($client) as $entity => $operation) {
            $row = $client->fetchOne($entity, $query + ['$filter' => self::POSTED.$operation]);
            if (isset($row['Date']) && ($latest === null || $row['Date'] > $latest['Date'])) {
                $latest = $row;
            }
        }

        return $latest;
    }

    private function unfDocuments(OneCClient $client, array $query, string $filter): array
    {
        $rows = [];
        foreach ($this->unfSources($client) as $entity => $operation) {
            $documents = $client->fetchAll($entity, $query + ['$filter' => $filter.$operation, '$orderby' => 'Ref_Key']);
            array_push($rows, ...$documents);
        }

        return $rows;
    }

    private function unfSources(OneCClient $client): array
    {
        $schema = $this->schemaIndex->load($client);
        $sources = array_intersect_key([
            OneCConfiguration::UNF_SALE => self::UNF_SALE,
            self::UNF_ACT => '',
        ], $schema);
        if ($sources === []) {
            throw new OneCRejectedException('Для отчёта по продажам опубликуйте расходные накладные или акты выполненных работ УНФ.');
        }

        return $sources;
    }

    public function amountMinor(mixed $value): int
    {
        $raw = str_replace(',', '.', trim((string) $value));
        if (! preg_match('/^-?\d+(?:\.\d+)?$/', $raw)) {
            throw new OneCException('1С вернула реализацию с некорректной суммой.');
        }

        $negative = str_starts_with($raw, '-');
        $unsigned = ltrim($raw, '-');
        [$whole, $fraction] = array_pad(explode('.', $unsigned, 2), 2, '');
        $fraction = str_pad($fraction, 2, '0');
        $roundUp = strlen($fraction) > 2 && (int) $fraction[2] >= 5;
        $minor = ((int) $whole * 100) + (int) substr($fraction, 0, 2);
        if ($roundUp) {
            $minor++;
        }

        return $negative ? -$minor : $minor;
    }
}
