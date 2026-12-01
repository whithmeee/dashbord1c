<?php

namespace App\Services\Receivables;

final class ReceivablesBreakdown
{
    public function snapshot(array $positions, array $names, ?array $netBalances, array $documents): array
    {
        $items = [];
        foreach ($positions as $position) {
            if ($position['outstanding'] <= 0) {
                continue;
            }

            $key = $position['key'];
            $net = $netBalances === null ? null : ($netBalances[$key] ?? 0);
            $opening = $net === null ? null : round($net - $position['shipped'] + $position['paid'], 2);
            $excluded = $net === null ? 0.0 : round($position['outstanding'] - $net, 2);
            $items[$key] = [
                'counterparty_key' => $key,
                'counterparty' => $names[$key] ?? 'Контрагент без названия',
                'opening' => $opening,
                'shipped' => $position['shipped'],
                'paid' => $position['paid'],
                'excluded_negative' => $excluded,
                'outstanding' => $position['outstanding'],
                'reason' => $this->reason($position, $opening, $excluded),
            ];
        }
        uasort($items, fn (array $a, array $b): int => ($b['outstanding'] <=> $a['outstanding']) ?: strcmp($a['counterparty_key'], $b['counterparty_key']));

        $byCounterparty = [];
        foreach ($documents as $direction => $rows) {
            foreach ($rows as $row) {
                $key = $row['Контрагент_Key'];
                if (isset($items[$key])) {
                    $byCounterparty[$key][] = [
                        'direction' => $direction,
                        'date' => substr((string) ($row['Date'] ?? ''), 0, 10),
                        'number' => (string) ($row['Number'] ?? ''),
                        'entity' => $row['entity'],
                        'ref' => (string) ($row['Ref_Key'] ?? ''),
                        'amount' => abs((float) ($row['СуммаДокумента'] ?? 0)),
                    ];
                }
            }
        }

        return ['positions' => $items, 'documents' => $byCounterparty];
    }

    private function reason(array $position, ?float $opening, float $excluded): string
    {
        $movement = match (true) {
            $position['shipped'] > 0 && $position['paid'] == 0 => $opening === null ? 'Отгрузки месяца остались без оплаты.' : 'За месяц есть начисления, погашений нет.',
            $position['shipped'] > $position['paid'] => $opening === null ? 'За месяц отгружено больше, чем оплачено.' : 'За месяц начислено больше, чем погашено.',
            $position['paid'] > 0 => 'Погашения за месяц не закрыли весь долг.',
            default => '',
        };
        $prior = $opening > 0 ? 'Положительное сальдо было на начало месяца.' : '';
        $adjustment = $excluded > 0 ? 'Отрицательные остатки по организациям исключены из суммы долга.' : '';

        return trim(implode(' ', array_filter([$prior, $movement, $adjustment])));
    }
}
