<?php

namespace App\Services\Receivables;

use App\Exceptions\OneCException;
use App\Models\Integration;
use App\Services\OneCClient;
use App\Services\SettlementTotals;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

final class ReceivablesSettlements
{
    public function __construct(
        private readonly UnfSettlementBalances $unf,
        private readonly AccountingSettlementBalances $accounting,
    ) {}

    public function enrich(Integration $integration, string $month, array $report): array
    {
        if ($report['issues'] === [] && $report['debt']['positions'] === [] && $report['debtors'] === []) {
            return $report;
        }

        $client = new OneCClient($integration);
        $unf = ($report['basis'] ?? null) === 'settlements';
        $monthEnd = CarbonImmutable::createFromFormat('!Y-m', $month)->endOfMonth()->startOfDay();
        $monthDate = ($unf ? $monthEnd : $monthEnd->min(CarbonImmutable::today()))->toDateString();
        $ageDate = $report['aging']['as_of'] ?? $monthDate;
        $monthBalances = $this->onDate($client, $unf, $monthDate);
        $ageBalances = $ageDate === $monthDate ? $monthBalances : $this->onDate($client, $unf, $ageDate);

        foreach ($report['issues'] as &$item) {
            $item['settlement'] = isset($item['buckets'])
                ? $this->forBuyer($item['counterparty_key'], $ageBalances, $ageDate)
                : $this->forBuyer($item['counterparty_key'], $monthBalances, $monthDate);
        }
        foreach ($report['debt']['positions'] as &$position) {
            $position['settlement'] = $this->forBuyer($position['counterparty_key'], $monthBalances, $monthDate);
        }
        foreach ($report['debtors'] as &$debtor) {
            $debtor['settlement'] = $this->forBuyer($debtor['counterparty_key'], $ageBalances, $ageDate);
        }

        return $report;
    }

    private function forBuyer(string $key, ?array $balances, string $date): ?array
    {
        return $balances === null ? null : ($balances[$key] ?? ['debt' => 0, 'advance' => 0, 'due' => 0]) + ['as_of' => $date];
    }

    private function onDate(OneCClient $client, bool $unf, string $date): ?array
    {
        try {
            $asOf = CarbonImmutable::parse($date);
            $rows = ($unf ? $this->unf : $this->accounting)->read($client, $asOf);

            return array_map(fn (array $totals): array => array_map(fn (int $cents): float => $cents / 100, $totals), SettlementTotals::byCounterparty($rows));
        } catch (OneCException $exception) {
            Log::notice('receivables.settlements_unavailable', ['date' => $date, 'status' => $exception->getCode()]);

            return null;
        }
    }
}
