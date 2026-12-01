<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

class SalesProductGroups
{
    private const CATALOG = 'Catalog_Номенклатура';

    private const EMPTY_REF = '00000000-0000-0000-0000-000000000000';

    private const GUID = '/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/iD';

    private const LOOKUP_BATCH = 20;

    public function compareTotals(OneCClient $client, array $current, array $previous): array
    {
        $weights = [];
        foreach (array_keys($current + $previous) as $key) {
            $weights[$key] = ($current[$key] ?? SalesChanges::amount(0))->abs()->plus(($previous[$key] ?? SalesChanges::amount(0))->abs())->toFloat();
        }
        arsort($weights);
        $parents = $this->parents($client, array_keys($weights));
        $total = array_sum($weights);
        $known = array_sum(array_intersect_key($weights, $parents));

        return SalesChanges::rank(
            $this->byGroup($current, $parents),
            $this->byGroup($previous, $parents),
            fn (array $keys): array => $this->labels($client, $keys),
        ) + ['coverage_percent' => $total > 0 ? (int) floor($known / $total * 100) : 100];
    }

    public function compareProducts(OneCClient $client, array $current, array $previous): array
    {
        $current = $this->withUnassignedProduct($current);
        $previous = $this->withUnassignedProduct($previous);

        return SalesChanges::rank($current, $previous, fn (array $keys): array => ['unassigned' => 'Номенклатура не указана']
            + array_column($this->catalogRows($client, $keys, 'Ref_Key,Description'), 'Description', 'Ref_Key'));
    }

    private function withUnassignedProduct(array $totals): array
    {
        $unassigned = ($totals[''] ?? SalesChanges::amount(0))->plus($totals[self::EMPTY_REF] ?? SalesChanges::amount(0));
        unset($totals[''], $totals[self::EMPTY_REF]);
        if (! $unassigned->isZero()) {
            $totals['unassigned'] = $unassigned;
        }

        return $totals;
    }

    public function productTotals(array $documents): ?array
    {
        $parts = array_merge(...array_values(OneCSalesReader::ITEM_PARTS));
        $zero = SalesChanges::amount(0);
        $amounts = [];
        foreach ($documents as $document) {
            $tables = array_intersect_key($document, array_flip($parts));
            if ($tables === []) {
                return null;
            }
            foreach ($tables as $lines) {
                if (! is_array($lines)) {
                    return null;
                }
                foreach ($lines as $line) {
                    $key = (string) ($line['Номенклатура_Key'] ?? '');
                    $gross = isset($line['Всего'])
                        ? SalesChanges::amount($line['Всего'])
                        : SalesChanges::amount($line['Сумма'] ?? null);
                    if (! isset($line['Всего']) && ! is_bool($document['СуммаВключаетНДС'] ?? null)) {
                        return null;
                    }
                    if (! isset($line['Всего']) && $document['СуммаВключаетНДС'] === false) {
                        $gross = $gross->plus(SalesChanges::amount($line['СуммаНДС'] ?? 0));
                    }
                    $amounts[$key] = ($amounts[$key] ?? $zero)->plus($gross);
                }
            }
        }

        return $amounts;
    }

    private function parents(OneCClient $client, array $items): array
    {
        $key = $client->cacheKey('sales-product-parents:v2');
        $known = Cache::get($key, []);
        $missing = array_values(array_diff($items, array_keys($known)));

        if ($missing === []) {
            return $known;
        }

        $known += $this->resolveParents($client, $missing);
        Cache::put($key, $known, (int) config('services.onec.reference_cache_ttl'));

        return $known;
    }

    private function resolveParents(OneCClient $client, array $items): array
    {
        $guids = array_values(array_filter($items, fn (string $key): bool => $key !== self::EMPTY_REF && preg_match(self::GUID, $key) === 1));
        $parents = array_fill_keys(array_diff($items, $guids), 'unknown');
        $concurrency = max(1, (int) config('services.onec.query_concurrency'));
        $started = microtime(true);

        foreach (array_chunk(array_chunk($guids, self::LOOKUP_BATCH), $concurrency) as $batch) {
            $queries = array_map(fn (array $chunk): array => [
                '$filter' => implode(' or ', array_map(fn (string $key): string => "Ref_Key eq guid'{$key}'", $chunk)),
                '$select' => 'Ref_Key,Parent_Key',
            ], $batch);
            $parents += array_fill_keys(array_merge(...$batch), 'unknown');

            foreach ($client->fetchWindows(self::CATALOG, $queries, 1, $concurrency) as $rows) {
                foreach ($rows as $row) {
                    $parents[(string) $row['Ref_Key']] = (string) ($row['Parent_Key'] ?? '');
                }
            }

            if (microtime(true) - $started >= (int) config('services.onec.product_groups_budget')) {
                break;
            }
        }

        return $parents;
    }

    private function byGroup(array $amounts, array $parents): array
    {
        $zero = SalesChanges::amount(0);
        $grouped = [];
        foreach ($amounts as $key => $amount) {
            $parent = $parents[$key] ?? 'rest';
            $group = $parent === self::EMPTY_REF || $parent === '' ? 'ungrouped' : $parent;
            $grouped[$group] = ($grouped[$group] ?? $zero)->plus($amount);
        }

        return $grouped;
    }

    private function labels(OneCClient $client, array $keys): array
    {
        return ['ungrouped' => 'Без группы', 'unknown' => 'Группа не определена', 'rest' => 'Остальные товары']
            + $this->folderPaths($client, $keys);
    }

    private function folderPaths(OneCClient $client, array $keys): array
    {
        $folders = [];
        $pending = $keys;
        for ($depth = 0; $depth < 24 && $pending !== []; $depth++) {
            $rows = array_column($this->catalogRows($client, $pending, 'Ref_Key,Description,Parent_Key'), null, 'Ref_Key');
            $rows = array_intersect_key($rows, array_fill_keys($pending, true));
            $folders += $rows;
            $parents = array_values(array_filter(array_column($rows, 'Parent_Key')));
            $pending = array_values(array_diff(array_unique($parents), array_keys($folders)));
        }

        $paths = [];
        foreach ($keys as $key) {
            $segments = [];
            $id = $key;
            while (isset($folders[$id]) && ! isset($segments[$id])) {
                $segments[$id] = trim((string) ($folders[$id]['Description'] ?? ''));
                $id = $folders[$id]['Parent_Key'] ?? '';
            }
            $segments = array_filter(array_reverse($segments), fn (string $segment): bool => $segment !== '');
            if ($segments !== []) {
                $paths[$key] = implode(' → ', $segments);
            }
        }

        return $paths;
    }

    private function catalogRows(OneCClient $client, array $keys, string $select): array
    {
        $guids = array_filter($keys, fn (string $key): bool => $key !== self::EMPTY_REF && preg_match(self::GUID, $key) === 1);
        $rows = [];
        foreach (array_chunk($guids, self::LOOKUP_BATCH) as $chunk) {
            $filter = implode(' or ', array_map(fn (string $key): string => "Ref_Key eq guid'{$key}'", $chunk));
            array_push($rows, ...$client->fetchTop(self::CATALOG, ['$filter' => $filter, '$select' => $select], count($chunk)));
        }

        return $rows;
    }
}
