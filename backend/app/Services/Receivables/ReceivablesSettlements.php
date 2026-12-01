<?php

namespace App\Services\Receivables;

use App\Exceptions\OneCException;
use App\Models\Integration;
use App\Services\OneCClient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

final class ReceivablesSettlements
{
    private const EMPTY_REF = '00000000-0000-0000-0000-000000000000';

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

            return $this->totals($rows);
        } catch (OneCException $exception) {
            Log::notice('receivables.settlements_unavailable', ['date' => $date, 'status' => $exception->getCode()]);

            return null;
        }
    }

    private function totals(array $rows): array
    {
        $buyers = [];
        foreach ($rows as $index => $row) {
            if ($row['buyer'] === '' || $row['buyer'] === self::EMPTY_REF) {
                continue;
            }

            $matched = ! in_array($row['organization'], ['', self::EMPTY_REF], true)
                && ! in_array($row['contract'], ['', self::EMPTY_REF], true);
            $key = $matched ? implode(':', [$row['organization'], $row['contract'], $row['scope']]) : $index;
            $buyers[$row['buyer']][$key] ??= ['debt' => 0, 'advance' => 0];
            $buyers[$row['buyer']][$key]['debt'] += (int) round($row['debt'] * 100);
            $buyers[$row['buyer']][$key]['advance'] += (int) round($row['advance'] * 100);
        }

        return array_map(static function (array $contracts): array {
            $total = ['debt' => 0, 'advance' => 0, 'due' => 0];
            foreach ($contracts as $contract) {
                $total['debt'] += $contract['debt'];
                $total['advance'] += $contract['advance'];
                $total['due'] += max(0, $contract['debt'] - $contract['advance']);
            }

            return array_map(fn (int $cents): float => $cents / 100, $total);
        }, $buyers);
    }
}
