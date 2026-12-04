<?php

namespace App\Services;

final class SettlementTotals
{
    private const EMPTY_REF = '00000000-0000-0000-0000-000000000000';

    public static function scope(array $row): ?string
    {
        if (in_array($row['organization'], ['', self::EMPTY_REF], true) || in_array($row['contract'], ['', self::EMPTY_REF], true)) {
            return null;
        }

        return implode(':', [$row['organization'], $row['contract'], $row['scope']]);
    }

    public static function byCounterparty(array $rows): array
    {
        $counterparties = [];
        foreach ($rows as $index => $row) {
            $counterparty = $row['counterparty'];
            if (in_array($counterparty, ['', self::EMPTY_REF], true)) {
                continue;
            }

            $key = self::scope($row) ?? $index;
            $counterparties[$counterparty][$key] ??= ['debt' => 0, 'advance' => 0];
            $counterparties[$counterparty][$key]['debt'] += (int) round($row['debt'] * 100);
            $counterparties[$counterparty][$key]['advance'] += (int) round($row['advance'] * 100);
        }

        return array_map(static function (array $contracts): array {
            $total = ['debt' => 0, 'advance' => 0, 'due' => 0];
            foreach ($contracts as $contract) {
                $total['debt'] += $contract['debt'];
                $total['advance'] += $contract['advance'];
                $total['due'] += max(0, $contract['debt'] - $contract['advance']);
            }

            return $total;
        }, $counterparties);
    }
}
