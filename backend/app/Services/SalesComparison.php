<?php

namespace App\Services;

use App\Models\Integration;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

class SalesComparison
{
    public function __construct(
        private readonly OneCSalesReader $sales,
        private readonly OneCCatalogNames $names,
        private readonly SalesProductGroups $groups,
    ) {}

    public function report(Integration $integration, CarbonImmutable $from, CarbonImmutable $to, string $currency): array
    {
        $to = $to->min(CarbonImmutable::today());
        if ($from->greaterThan($to)) {
            return ['status' => 'empty_period'];
        }

        $days = (int) $from->diffInDays($to) + 1;
        $previousFrom = $from->subDays($days);
        $previousTo = $from->subDay();
        $client = new OneCClient($integration);
        $current = $this->selected($client, $from, $to, $currency);
        $previous = $this->selected($client, $previousFrom, $previousTo, $currency);
        $currentBuyers = $this->byBuyer($current);
        $previousBuyers = $this->byBuyer($previous);

        return [
            'status' => 'available',
            'current_period' => $this->period($from, $to),
            'previous_period' => $this->period($previousFrom, $previousTo),
            ...SalesChanges::describe($this->total($currentBuyers), $this->total($previousBuyers)),
            'buyers' => SalesChanges::rank($currentBuyers, $previousBuyers, fn (array $keys): array => $this->buyerNames($client, $keys)),
            'product_groups' => $this->groups->compare($client, $current, $previous),
        ];
    }

    private function selected(OneCClient $client, CarbonImmutable $from, CarbonImmutable $to, string $currency): array
    {
        return array_values(array_filter(
            $this->sales->comparisonDocuments($client, $from, $to),
            fn (array $row): bool => ($row['ВалютаДокумента_Key'] ?? null) === $currency,
        ));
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
