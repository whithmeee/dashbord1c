<?php

namespace App\Services\Receivables;

use App\Services\OneCClient;
use Carbon\CarbonImmutable;

class ReceivablesAging
{
    public const MONTHS = 12;

    public const MAX_DEBTORS = 300;

    public function __construct(
        private readonly DebtAging $aging,
        private readonly ReceivablesDocuments $documents,
        private readonly UnfDebtEvents $unfEvents,
    ) {}

    /**
     * @param  array<string, array<string, string>>  $schema
     * @return array{as_of: string, complete: bool, positions: list<array<string, mixed>>, buckets: array<string, float>, total: float, debtors: int}
     */
    public function forMonth(OneCClient $client, array $schema, bool $settlements, CarbonImmutable $month, ?int $limit = self::MAX_DEBTORS): array
    {
        $asOf = $month->endOfMonth()->startOfDay()->min(CarbonImmutable::now($month->getTimezone())->startOfDay());
        $from = $month->startOfMonth()->subMonths(self::MONTHS - 1);
        $to = $asOf->addDay();
        $events = $settlements
            ? $this->unfEvents->read($client, $from, $to)
            : $this->documentEvents($client, $schema, $from, $to);
        $result = $this->aging->analyze($events, $asOf);

        return [
            'as_of' => $asOf->format('Y-m-d'),
            'complete' => $settlements,
            'debtors' => count($result['positions']),
            'positions' => array_slice($result['positions'], 0, $limit),
            'buckets' => $result['buckets'],
            'total' => $result['total'],
        ];
    }

    /**
     * @param  array<string, array<string, string>>  $schema
     * @return list<array{key: string, date: string, amount: float}>
     */
    private function documentEvents(OneCClient $client, array $schema, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $charges = $this->documents->read($client, $schema, ReceivablesDocuments::SHIPMENTS, $from, $to, withDate: true);
        $payments = $this->documents->read($client, $schema, ReceivablesDocuments::PAYMENTS, $from, $to, true, true);
        $events = [];

        foreach ([[$charges, 1], [$payments, -1]] as [$rows, $sign]) {
            foreach ($rows as $row) {
                $key = $row['Контрагент_Key'] ?? '';

                if ($key !== '' && $key !== '00000000-0000-0000-0000-000000000000' && isset($row['Date'])) {
                    $events[] = ['key' => $key, 'date' => substr((string) $row['Date'], 0, 10), 'amount' => $sign * abs((float) ($row['СуммаДокумента'] ?? 0))];
                }
            }
        }

        return $events;
    }
}
