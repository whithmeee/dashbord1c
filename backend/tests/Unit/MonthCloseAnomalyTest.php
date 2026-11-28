<?php

namespace Tests\Unit;

use App\Services\MonthClose\MonthCloseRules;
use PHPUnit\Framework\TestCase;

class MonthCloseAnomalyTest extends TestCase
{
    private function document(string $key, float $amount, string $counterparty = 'cp'): array
    {
        return ['Ref_Key' => $key, 'Posted' => true, 'Контрагент_Key' => $counterparty, 'СуммаДокумента' => $amount];
    }

    private function usual(): array
    {
        return array_map(fn (int $i): array => $this->document("u{$i}", 1000, "cp{$i}"), range(1, 11));
    }

    private function anomalies(array $rows): array
    {
        $found = array_filter((new MonthCloseRules)->analyze($rows), fn (array $issue): bool => $issue['check'] === 'anomalous_amount');

        return array_column(array_column($found, 'row'), 'Ref_Key');
    }

    public function test_the_message_says_how_many_times_bigger_and_what_is_usual(): void
    {
        $issues = (new MonthCloseRules)->analyze([...$this->usual(), $this->document('big', 79200)]);
        $message = collect($issues)->firstWhere('check', 'anomalous_amount')['message'];

        $this->assertSame('Сумма 79 200,00 примерно в 79 раз больше обычной для этого вида документов (медиана за месяц 1 000,00).', $message);
    }

    public function test_the_same_amount_paid_to_the_same_counterparty_again_is_a_regular_payment(): void
    {
        $rows = [...$this->usual(), $this->document('rent1', 79200, 'landlord'), $this->document('rent2', 79200, 'landlord'), $this->document('once', 158400, 'other')];

        $this->assertSame(['once'], $this->anomalies($rows));
    }

    public function test_the_same_amount_to_different_counterparties_is_still_unusual(): void
    {
        $rows = [...$this->usual(), $this->document('a', 79200, 'one'), $this->document('b', 79200, 'two')];

        $this->assertSame(['a', 'b'], $this->anomalies($rows));
    }
}
