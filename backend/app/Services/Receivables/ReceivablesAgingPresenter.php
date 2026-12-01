<?php

namespace App\Services\Receivables;

class ReceivablesAgingPresenter
{
    private const NO_NAME = 'Контрагент без названия';

    /**
     * @param  array<string, mixed>  $aging
     * @return array<string, mixed>
     */
    public function summary(array $aging): array
    {
        $buckets = [];

        foreach (DebtAging::BUCKETS as $key => $label) {
            $buckets[] = ['key' => $key, 'label' => $label, 'amount' => $aging['buckets'][$key]];
        }

        return [
            'as_of' => $aging['as_of'],
            'complete' => $aging['complete'],
            'months' => ReceivablesAging::MONTHS,
            'total' => $aging['total'],
            'debtors' => $aging['debtors'],
            'buckets' => $buckets,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $positions
     * @param  array<string, string>  $names
     * @return list<array<string, mixed>>
     */
    public function issues(array $positions, array $names): array
    {
        $issues = [];

        foreach ($positions as $position) {
            $check = $this->check($position);

            if ($check === null) {
                continue;
            }

            $issues[] = [
                'check' => $check,
                'counterparty_key' => $position['key'],
                'counterparty' => $names[$position['key']] ?? self::NO_NAME,
                'shipped' => 0.0,
                'paid' => 0.0,
                'outstanding' => $position['total'],
                'message' => $this->message($position, $check),
                'buckets' => array_intersect_key($position, DebtAging::BUCKETS),
            ];
        }

        return $issues;
    }

    /**
     * @param  list<array<string, mixed>>  $positions
     * @param  array<string, string>  $names
     * @return list<array<string, mixed>>
     */
    public function debtors(array $positions, array $names): array
    {
        return array_map(fn (array $position): array => [
            'counterparty_key' => $position['key'],
            'counterparty' => $names[$position['key']] ?? self::NO_NAME,
        ] + array_intersect_key($position, DebtAging::BUCKETS + ['total' => 0]), $positions);
    }

    /**
     * @param  array<string, mixed>  $position
     */
    private function check(array $position): ?string
    {
        return match (true) {
            $position['d90_plus'] > 0 => 'long_overdue',
            $position['d31_60'] + $position['d61_90'] > 0 => 'overdue',
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $position
     */
    private function message(array $position, string $check): string
    {
        $overdue = $check === 'long_overdue' ? $position['d90_plus'] : $position['d31_60'] + $position['d61_90'];
        $period = $check === 'long_overdue' ? 'свыше 90 дней' : 'от 31 до 90 дней';

        return 'Долг '.$this->money($position['total']).', из них '.$period.' — '.$this->money($overdue).'.';
    }

    private function money(float $amount): string
    {
        return number_format($amount, 2, ',', ' ');
    }
}
