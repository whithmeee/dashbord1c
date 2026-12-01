<?php

namespace App\Services\Receivables;

use App\Exceptions\OneCRejectedException;
use App\Services\OneCClient;
use Carbon\CarbonImmutable;

class UnfCustomerSettlements
{
    private const REGISTER = 'AccumulationRegister_РасчетыСПокупателями';

    private const EMPTY_REF = '00000000-0000-0000-0000-000000000000';

    public function forMonth(OneCClient $client, array $schema, CarbonImmutable $month, ?CarbonImmutable $asOf = null): array
    {
        if (! isset($schema[self::REGISTER])) {
            throw new OneCRejectedException('Для отчёта по дебиторке опубликуйте в УНФ регистр «Расчеты с покупателями».');
        }

        $start = $month->startOfMonth()->format('Y-m-d\TH:i:s');
        $end = ($asOf ?? $month->endOfMonth())->format('Y-m-d\TH:i:s');
        $balanceAt = ($asOf?->addSecond() ?? $month->addMonth()->startOfMonth())->format('Y-m-d\TH:i:s');
        $condition = rawurlencode("'ТипРасчетов eq ''Долг'''");
        $dimensions = rawurlencode("'Организация,Контрагент'");
        $maxPages = (int) config('services.onec.query_max_pages');
        $turnovers = $client->fetchAll(
            self::REGISTER,
            ['$select' => 'Контрагент_Key,СуммаРегReceipt,СуммаРегExpense'],
            $maxPages,
            "/Turnovers(StartPeriod=datetime'{$start}',EndPeriod=datetime'{$end}',Condition={$condition})",
        );
        $balances = $client->fetchAll(
            self::REGISTER,
            ['$select' => 'Организация_Key,Контрагент_Key,СуммаРегBalance'],
            $maxPages,
            "/Balance(Period=datetime'{$balanceAt}',Dimensions={$dimensions},Condition={$condition})",
        );

        return $this->totals($turnovers, $balances);
    }

    private function totals(array $turnovers, array $balances): array
    {
        $increases = $decreases = $closing = $net = [];
        foreach ($turnovers as $row) {
            $key = $this->counterparty($row);
            if ($key === null) {
                continue;
            }

            $increases[$key] = ($increases[$key] ?? 0) + $this->amount($row, 'СуммаРегReceipt');
            $decreases[$key] = ($decreases[$key] ?? 0) + $this->amount($row, 'СуммаРегExpense');
        }
        foreach ($balances as $row) {
            $key = $this->counterparty($row);
            if ($key !== null) {
                $amount = $this->amount($row, 'СуммаРегBalance');
                $closing[$key] = ($closing[$key] ?? 0) + max(0, $amount);
                $net[$key] = ($net[$key] ?? 0) + $amount;
            }
        }

        return [
            'increases' => array_map(fn (int $value): float => $value / 100, $increases),
            'decreases' => array_map(fn (int $value): float => $value / 100, $decreases),
            'balances' => array_map(fn (int $value): float => $value / 100, $closing),
            'net_balances' => array_map(fn (int $value): float => $value / 100, $net),
        ];
    }

    private function counterparty(array $row): ?string
    {
        $key = $row['Контрагент_Key'] ?? null;

        return is_string($key) && $key !== '' && $key !== self::EMPTY_REF ? $key : null;
    }

    private function amount(array $row, string $field): int
    {
        $amount = $row[$field] ?? null;
        if (! is_numeric($amount) || ! is_finite((float) $amount)) {
            throw new OneCRejectedException('УНФ вернула неполные суммы по регистру «Расчеты с покупателями».');
        }

        return (int) round((float) $amount * 100);
    }
}
