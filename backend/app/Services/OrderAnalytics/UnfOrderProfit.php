<?php

namespace App\Services\OrderAnalytics;

use App\Services\SalesChanges;

final class UnfOrderProfit
{
    public static function calculate(
        bool $completed,
        bool $hasInvoice,
        string $orderAmount,
        ?string $receipts,
        ?string $expenses,
        ?string $commission,
    ): array {
        $realized = $completed && $hasInvoice && $receipts !== null && $expenses !== null && $commission !== null;

        return [
            'expected_profit' => ! $completed && ! $hasInvoice ? $orderAmount : null,
            'realized_profit' => $realized
                ? (string) SalesChanges::amount($orderAmount)->minus($receipts)->minus($expenses)->minus($commission)
                : null,
        ];
    }
}
