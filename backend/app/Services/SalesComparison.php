<?php

namespace App\Services;

use App\Models\Integration;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

class SalesComparison
{
    private const CACHE_SECONDS = 180;

    public function __construct(
        private readonly OneCSalesReader $sales,
        private readonly OneCCatalogNames $names,
        private readonly SalesProductGroups $groups,
        private readonly SalesRegisterProducts $register,
    ) {}

    public function report(Integration $integration, CarbonImmutable $from, CarbonImmutable $to, string $currency): array
    {
        $periods = $this->periods($from, $to);
        if ($periods === null) {
            return ['status' => 'empty_period'];
        }

        [[$from, $to], [$previousFrom, $previousTo]] = $periods;
        $client = new OneCClient($integration);
        $currentBuyers = $this->totals($client, $from, $to, $currency, false);
        $previousBuyers = $this->totals($client, $previousFrom, $previousTo, $currency, false);

        return [
            'status' => 'available',
            'current_period' => $this->period($from, $to),
            'previous_period' => $this->period($previousFrom, $previousTo),
            ...SalesChanges::describe($this->total($currentBuyers), $this->total($previousBuyers)),
            'buyers' => SalesChanges::rank($currentBuyers, $previousBuyers, fn (array $keys): array => $this->buyerNames($client, $keys)),
            'product_groups' => null,
        ];
    }

    public function products(Integration $integration, CarbonImmutable $from, CarbonImmutable $to, string $currency, bool $individual = false): array
    {
        $field = $individual ? 'products' : 'product_groups';
        $periods = $this->periods($from, $to);
        if ($periods === null) {
            return [$field => null];
        }

        [[$from, $to], [$previousFrom, $previousTo]] = $periods;
        $client = new OneCClient($integration);
        $current = $this->register->totals($client, $from, $to, $currency);
        $previous = $current === null ? null : $this->register->totals($client, $previousFrom, $previousTo, $currency);

        if ($current === null || $previous === null) {
            $current = $this->totals($client, $from, $to, $currency, true);
            $previous = $this->totals($client, $previousFrom, $previousTo, $currency, true);
        }

        if ($current === null || $previous === null) {
            return [$field => null];
        }

        return [$field => $individual
            ? $this->groups->compareProducts($client, $current, $previous)
            : $this->groups->compareTotals($client, $current, $previous)];
    }

    private function periods(CarbonImmutable $from, CarbonImmutable $to): ?array
    {
        $to = $to->min(CarbonImmutable::today());
        if ($from->greaterThan($to)) {
            return null;
        }

        $days = (int) $from->diffInDays($to) + 1;

        return [[$from, $to], [$from->subDays($days), $from->subDay()]];
    }

    private function totals(OneCClient $client, CarbonImmutable $from, CarbonImmutable $to, string $currency, bool $products): ?array
    {
        $zero = SalesChanges::amount(0);
        $totals = [];
        for ($start = $from; $start->lessThanOrEqualTo($to); $start = $end->addDay()->startOfDay()) {
            $end = $start->endOfMonth()->startOfDay()->min($to);
            $type = $products ? 'products' : 'buyers';
            $key = $client->cacheKey('sales-comparison:v2:'.$type.':'.$start->toDateString().':'.$end->toDateString().':'.hash('sha256', $currency));
            $slice = Cache::remember($key, self::CACHE_SECONDS, function () use ($client, $start, $end, $currency, $products): ?array {
                $documents = $products ? $this->sales->comparisonDocuments($client, $start, $end) : $this->sales->documents($client, $start, $end);
                $selected = array_values(array_filter($documents, fn (array $row): bool => ($row['ВалютаДокумента_Key'] ?? null) === $currency));
                $amounts = $products ? $this->groups->productTotals($selected) : $this->byBuyer($selected);

                return $amounts === null ? null : array_map('strval', $amounts);
            });
            if ($slice === null) {
                return null;
            }
            foreach ($slice as $key => $amount) {
                $totals[$key] = ($totals[$key] ?? $zero)->plus($amount);
            }
        }

        return $totals;
    }

    private function byBuyer(array $documents): array
    {
        $zero = SalesChanges::amount(0);
        $totals = [];
        foreach ($documents as $row) {
            $key = (string) ($row['Контрагент_Key'] ?? '');
            $key = $key === '' || $key === '00000000-0000-0000-0000-000000000000' ? 'unassigned' : $key;
            $totals[$key] = ($totals[$key] ?? $zero)->plus(SalesChanges::amount($row['СуммаДокумента'] ?? null));
        }

        return $totals;
    }

    private function buyerNames(OneCClient $client, array $keys): array
    {
        if ($keys === []) {
            return [];
        }

        $catalog = 'Catalog_Контрагенты';
        $names = $client->catalogNames($catalog) + ['unassigned' => 'Покупатель не указан'];

        return $names + $this->names->complete($client, $catalog, $names, $keys);
    }

    private function total(array $amounts): BigDecimal
    {
        return array_reduce($amounts, fn (BigDecimal $sum, BigDecimal $amount): BigDecimal => $sum->plus($amount), SalesChanges::amount(0));
    }

    private function period(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return ['from' => $from->toDateString(), 'to' => $to->toDateString()];
    }
}
