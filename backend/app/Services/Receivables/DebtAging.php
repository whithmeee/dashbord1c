<?php

namespace App\Services\Receivables;

use Carbon\CarbonImmutable;

class DebtAging
{
    public const BUCKETS = [
        'd0_30' => 'До 30 дней',
        'd31_60' => '31–60 дней',
        'd61_90' => '61–90 дней',
        'd90_plus' => 'Свыше 90 дней',
    ];

    private const CENT = 0.005;

    /**
     * @param  list<array{key: string, date: string, amount: float}>  $events  charges are positive, payments negative
     * @return array{positions: list<array<string, mixed>>, buckets: array<string, float>, total: float}
     */
    public function analyze(array $events, CarbonImmutable $asOf): array
    {
        $positions = [];
        $buckets = array_fill_keys(array_keys(self::BUCKETS), 0.0);

        foreach ($this->byCounterparty($events) as $key => $counterpartyEvents) {
            $position = $this->position($key, $this->openCharges($counterpartyEvents), $asOf);

            if ($position['total'] <= self::CENT) {
                continue;
            }

            foreach (array_keys(self::BUCKETS) as $bucket) {
                $buckets[$bucket] += $position[$bucket];
            }

            $positions[] = $position;
        }

        usort($positions, fn (array $left, array $right): int => $right['total'] <=> $left['total']);

        return [
            'positions' => $positions,
            'buckets' => array_map(fn (float $amount): float => round($amount, 2), $buckets),
            'total' => round(array_sum($buckets), 2),
        ];
    }

    /**
     * @param  list<array{key: string, date: string, amount: float}>  $events
     * @return array<string, list<array{date: string, amount: float}>>
     */
    private function byCounterparty(array $events): array
    {
        $grouped = [];

        foreach ($events as $event) {
            $grouped[$event['key']][] = ['date' => $event['date'], 'amount' => $event['amount']];
        }

        return $grouped;
    }

    /**
     * @param  list<array{date: string, amount: float}>  $events
     * @return list<array{date: string, amount: float}>
     */
    private function openCharges(array $events): array
    {
        usort($events, fn (array $left, array $right): int => [$left['date'], -$left['amount']] <=> [$right['date'], -$right['amount']]);
        $open = [];

        foreach ($events as $event) {
            if ($event['amount'] > 0) {
                $open[] = $event;

                continue;
            }

            $left = -$event['amount'];

            while ($left > self::CENT && $open !== []) {
                $paid = min($left, $open[0]['amount']);
                $open[0]['amount'] -= $paid;
                $left -= $paid;

                if ($open[0]['amount'] <= self::CENT) {
                    array_shift($open);
                }
            }
        }

        return $open;
    }

    /**
     * @param  list<array{date: string, amount: float}>  $open
     * @return array<string, mixed>
     */
    private function position(string $key, array $open, CarbonImmutable $asOf): array
    {
        $amounts = array_fill_keys(array_keys(self::BUCKETS), 0.0);

        foreach ($open as $charge) {
            $amounts[$this->bucket($charge['date'], $asOf)] += $charge['amount'];
        }

        $amounts = array_map(fn (float $amount): float => round($amount, 2), $amounts);

        return ['key' => $key] + $amounts + ['total' => round(array_sum($amounts), 2)];
    }

    private function bucket(string $date, CarbonImmutable $asOf): string
    {
        $days = intdiv($asOf->startOfDay()->getTimestamp() - CarbonImmutable::parse($date)->startOfDay()->getTimestamp(), 86400);

        return match (true) {
            $days <= 30 => 'd0_30',
            $days <= 60 => 'd31_60',
            $days <= 90 => 'd61_90',
            default => 'd90_plus',
        };
    }
}
