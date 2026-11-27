<?php

namespace Tests\Unit;

use App\Services\OrderAnalytics\UnfOrderProfit;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class UnfOrderProfitTest extends TestCase
{
    #[DataProvider('orders')]
    public function test_profit_columns_follow_the_order_status_and_sales_invoice(
        bool $completed, bool $hasInvoice, ?string $expenses, ?string $expected, ?string $realized,
    ): void {
        $this->assertSame(
            ['expected_profit' => $expected, 'realized_profit' => $realized],
            UnfOrderProfit::calculate($completed, $hasInvoice, '1000.00', '750.00', $expenses, '10.00'),
        );
    }

    public static function orders(): array
    {
        return [
            'open without invoice' => [false, false, '15.00', '1000.00', null],
            'closed with invoice' => [true, true, '15.00', null, '225.00'],
            'closed without invoice' => [true, false, '15.00', null, null],
            'open with invoice' => [false, true, '15.00', null, null],
            'missing expenses' => [true, true, null, null, null],
        ];
    }
}
