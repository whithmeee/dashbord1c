<?php

namespace Tests\Unit;

use App\Services\Receivables\DebtAging;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class DebtAgingTest extends TestCase
{
    private function analyze(array $events): array
    {
        return (new DebtAging)->analyze($events, CarbonImmutable::parse('2026-03-31'));
    }

    public function test_a_payment_closes_the_oldest_charge_first(): void
    {
        $result = $this->analyze([
            ['key' => 'buyer', 'date' => '2026-01-01', 'amount' => 100.0],
            ['key' => 'buyer', 'date' => '2026-02-01', 'amount' => 100.0],
            ['key' => 'buyer', 'date' => '2026-02-10', 'amount' => -100.0],
        ]);

        $this->assertSame(100.0, $result['total']);
        $this->assertSame(['d0_30' => 0.0, 'd31_60' => 100.0, 'd61_90' => 0.0, 'd90_plus' => 0.0], $result['buckets']);
    }

    public function test_charges_are_split_by_age_on_the_given_day(): void
    {
        $result = $this->analyze([
            ['key' => 'buyer', 'date' => '2026-03-15', 'amount' => 10.0],
            ['key' => 'buyer', 'date' => '2026-02-15', 'amount' => 20.0],
            ['key' => 'buyer', 'date' => '2026-01-15', 'amount' => 30.0],
            ['key' => 'buyer', 'date' => '2025-12-01', 'amount' => 40.0],
        ]);

        $this->assertSame(['d0_30' => 10.0, 'd31_60' => 20.0, 'd61_90' => 30.0, 'd90_plus' => 40.0], $result['buckets']);
        $this->assertSame(['key' => 'buyer', 'd0_30' => 10.0, 'd31_60' => 20.0, 'd61_90' => 30.0, 'd90_plus' => 40.0, 'total' => 100.0], $result['positions'][0]);
    }

    public function test_a_payment_without_debt_is_an_advance_and_a_paid_buyer_is_left_out(): void
    {
        $result = $this->analyze([
            ['key' => 'advance', 'date' => '2026-03-01', 'amount' => -500.0],
            ['key' => 'paid', 'date' => '2026-03-01', 'amount' => 70.0],
            ['key' => 'paid', 'date' => '2026-03-02', 'amount' => -70.0],
        ]);

        $this->assertSame([], $result['positions']);
        $this->assertSame(0.0, $result['total']);
    }

    public function test_a_charge_and_a_payment_on_the_same_day_cancel_out(): void
    {
        $result = $this->analyze([
            ['key' => 'buyer', 'date' => '2026-03-10', 'amount' => -40.0],
            ['key' => 'buyer', 'date' => '2026-03-10', 'amount' => 40.0],
        ]);

        $this->assertSame([], $result['positions']);
    }

    public function test_the_biggest_debtor_comes_first(): void
    {
        $result = $this->analyze([
            ['key' => 'small', 'date' => '2026-03-10', 'amount' => 10.0],
            ['key' => 'big', 'date' => '2026-03-10', 'amount' => 900.0],
        ]);

        $this->assertSame(['big', 'small'], array_column($result['positions'], 'key'));
    }
}
