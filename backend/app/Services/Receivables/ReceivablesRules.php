<?php

namespace App\Services\Receivables;

class ReceivablesRules
{
    public const CHECKS = [
        'unpaid' => ['label' => 'Нет оплаты за месяц', 'severity' => 'critical'],
        'partial' => ['label' => 'Оплачено частично', 'severity' => 'warning'],
        'overpaid' => ['label' => 'Оплат больше отгрузки', 'severity' => 'warning'],
        'overdue' => ['label' => 'Долг 31–90 дней', 'severity' => 'warning'],
        'long_overdue' => ['label' => 'Долг свыше 90 дней', 'severity' => 'critical'],
    ];

    private const EMPTY_REF = '00000000-0000-0000-0000-000000000000';

    public function checks(bool $settlements): array
    {
        return $settlements ? [
            'unpaid' => ['label' => 'Нет погашения за месяц', 'severity' => 'critical'],
            'partial' => ['label' => 'Погашено меньше начисленного', 'severity' => 'warning'],
            'overpaid' => ['label' => 'Погашено больше начисленного', 'severity' => 'warning'],
            'overdue' => self::CHECKS['overdue'],
            'long_overdue' => self::CHECKS['long_overdue'],
        ] : self::CHECKS;
    }

    public function sumByCounterparty(array $rows): array
    {
        $sums = [];

        foreach ($rows as $row) {
            $key = $row['Контрагент_Key'] ?? null;

            if (! is_string($key) || $key === '' || $key === self::EMPTY_REF) {
                continue;
            }

            $sums[$key] = ($sums[$key] ?? 0.0) + abs((float) ($row['СуммаДокумента'] ?? 0));
        }

        return $sums;
    }

    public function analyze(array $shipped, array $paid, ?array $balances = null): array
    {
        $positions = [];

        foreach (array_unique([...array_keys($shipped), ...array_keys($paid), ...array_keys($balances ?? [])]) as $key) {
            $sold = round($shipped[$key] ?? 0.0, 2);
            $received = round($paid[$key] ?? 0.0, 2);

            $positions[] = [
                'key' => $key,
                'shipped' => $sold,
                'paid' => $received,
                'outstanding' => round($balances === null ? max(0.0, $sold - $received) : ($balances[$key] ?? 0), 2),
                ...$this->verdict($sold, $received, $balances !== null),
            ];
        }

        return $positions;
    }

    private function verdict(float $shipped, float $paid, bool $settlements): array
    {
        return match (true) {
            $shipped > 0 && $paid == 0.0 => [
                'check' => 'unpaid',
                'message' => ($settlements ? 'Начислено на ' : 'Отгружено на ').$this->money($shipped)
                    .($settlements ? ', погашений за месяц нет.' : ', оплат за месяц нет.'),
            ],
            $shipped > $paid => [
                'check' => 'partial',
                'message' => ($settlements ? 'Погашено ' : 'Оплачено ').$this->money($paid).' из '.$this->money($shipped).'.',
            ],
            $paid > $shipped => [
                'check' => 'overpaid',
                'message' => $settlements
                    ? 'Погашено больше начисленного на '.$this->money($paid - $shipped).'.'
                    : 'Оплат больше отгрузки на '.$this->money($paid - $shipped).': возможен аванс или оплата прошлых периодов.',
            ],
            default => ['check' => null, 'message' => ''],
        };
    }

    private function money(float $amount): string
    {
        return number_format($amount, 2, ',', ' ');
    }
}
