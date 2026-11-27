<?php

namespace Tests\Unit;

use App\Services\OrderAnalytics\UnfOrderData;
use App\Services\OrderAnalytics\UnfOrderInvoices;
use PHPUnit\Framework\TestCase;

class UnfOrderInvoicesTest extends TestCase
{
    public function test_receipt_stock_is_split_between_orders_and_excludes_services(): void
    {
        $headers = ['receipt' => $this->header('first', '1000.00')];
        $lines = [
            $this->line('receipt', 1, 'first', '300.00'),
            $this->line('receipt', 1, 'first', '300.00'),
            $this->line('receipt', 2, 'second', '500.00'),
        ];

        self::assertSame(
            ['first' => '300.00', 'second' => '500.00'],
            (new UnfOrderInvoices(new UnfOrderData))->allocate($headers, $lines, ['first' => true, 'second' => true], 'rub', false),
        );
    }

    public function test_draft_invoice_is_linked_without_increasing_sales(): void
    {
        $headers = [
            'draft' => $this->header('first', '150.00', false),
            'posted' => $this->header('second', '250.00'),
        ];

        self::assertSame(
            ['first' => '0.00', 'second' => '250.00'],
            (new UnfOrderInvoices(new UnfOrderData))->allocate($headers, [], ['first' => true, 'second' => true], 'rub', true),
        );
    }

    private function header(string $order, string $total, bool $posted = true): array
    {
        return [
            'Заказ' => $order,
            'Заказ_Type' => 'StandardODATA.'.UnfOrderData::ORDERS,
            'СуммаДокумента' => $total,
            'ВалютаДокумента_Key' => 'rub',
            'Posted' => $posted,
        ];
    }

    private function line(string $ref, int $number, string $order, string $total): array
    {
        return ['Ref_Key' => $ref, 'LineNumber' => $number, 'ЗаказПокупателя_Key' => $order, 'Всего' => $total];
    }
}
