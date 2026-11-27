<?php

namespace App\Services\Receivables;

use App\Services\OneCClient;
use Carbon\CarbonImmutable;

class UnfDebtEvents
{
    private const RECORDS = 'AccumulationRegister_РасчетыСПокупателями_RecordType';

    private const REGISTER = 'AccumulationRegister_РасчетыСПокупателями';

    private const EMPTY_REF = '00000000-0000-0000-0000-000000000000';

    /**
     * @return list<array{key: string, date: string, amount: float}>
     */
    public function read(OneCClient $client, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return [...$this->opening($client, $from), ...$this->movements($client, $from, $to)];
    }

    /**
     * @return list<array{key: string, date: string, amount: float}>
     */
    private function opening(OneCClient $client, CarbonImmutable $from): array
    {
        $condition = rawurlencode("'ТипРасчетов eq ''Долг'''");
        $dimensions = rawurlencode("'Организация,Контрагент'");
        $balances = $client->fetchAll(
            self::REGISTER,
            ['$select' => 'Контрагент_Key,СуммаРегBalance'],
            (int) config('services.onec.query_max_pages'),
            "/Balance(Period=datetime'{$from->format('Y-m-d\T00:00:00')}',Dimensions={$dimensions},Condition={$condition})",
        );
        $debts = [];

        foreach ($balances as $row) {
            $key = $this->counterparty($row);
            $amount = (float) ($row['СуммаРегBalance'] ?? 0);

            if ($key !== null && $amount > 0) {
                $debts[$key] = ($debts[$key] ?? 0.0) + $amount;
            }
        }

        $date = $from->subDay()->format('Y-m-d');

        return array_map(fn (string $key): array => ['key' => $key, 'date' => $date, 'amount' => $debts[$key]], array_keys($debts));
    }

    /**
     * @return list<array{key: string, date: string, amount: float}>
     */
    private function movements(OneCClient $client, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $queries = [];

        for ($start = $from; $start < $to; $start = $start->addMonth()) {
            $end = $start->addMonth()->min($to);
            $queries[] = [
                '$filter' => "Period ge datetime'{$start->format('Y-m-d\T00:00:00')}' and Period lt datetime'{$end->format('Y-m-d\T00:00:00')}'"
                    ." and ТипРасчетов eq 'Долг'",
                '$select' => 'Period,RecordType,Контрагент_Key,СуммаРег',
            ];
        }

        $events = [];

        foreach ($client->fetchWindows(
            self::RECORDS,
            $queries,
            (int) config('services.onec.query_aggregate_max_pages'),
            (int) config('services.onec.query_concurrency'),
        ) as $rows) {
            foreach ($rows as $row) {
                $key = $this->counterparty($row);

                if ($key !== null && isset($row['Period'])) {
                    $amount = abs((float) ($row['СуммаРег'] ?? 0));
                    $events[] = ['key' => $key, 'date' => substr((string) $row['Period'], 0, 10), 'amount' => ($row['RecordType'] ?? '') === 'Receipt' ? $amount : -$amount];
                }
            }
        }

        return $events;
    }

    private function counterparty(array $row): ?string
    {
        $key = $row['Контрагент_Key'] ?? null;

        return is_string($key) && $key !== '' && $key !== self::EMPTY_REF ? $key : null;
    }
}
