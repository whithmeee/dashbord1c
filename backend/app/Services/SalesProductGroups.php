<?php

namespace App\Services;

use App\Exceptions\OneCRejectedException;
use Illuminate\Support\Facades\Cache;

class SalesProductGroups
{
    private const CATALOG = 'Catalog_Номенклатура';

    private const EMPTY_REF = '00000000-0000-0000-0000-000000000000';

    private const GUID = '/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/iD';

    private const LOOKUP_BATCH = 20;

    private const INDEX_THRESHOLD = 120;

    public function compareTotals(OneCClient $client, array $current, array $previous): array
    {
        $parents = $this->parents($client, array_keys($current + $previous));

        return SalesChanges::rank(
            $this->byGroup($current, $parents),
            $this->byGroup($previous, $parents),
            fn (array $keys): array => $this->labels($client, $keys),
        );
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
        $parents = count($items) > self::INDEX_THRESHOLD ? $this->parentIndex($client) : [];
        $missing = array_keys(array_diff_key(array_fill_keys($items, true), $parents));
        $rows = $this->catalogRows($client, $missing, 'Ref_Key,Parent_Key');

        return $parents + array_column($rows, 'Parent_Key', 'Ref_Key');
    }

    private function parentIndex(OneCClient $client): array
    {
        try {
            return Cache::remember(
                $client->cacheKey('sales-product-parents'),
                (int) config('services.onec.reference_cache_ttl'),
                fn (): array => array_column($client->fetchAll(self::CATALOG, [
                    '$select' => 'Ref_Key,Parent_Key',
                    '$orderby' => 'Ref_Key',
                ]), 'Parent_Key', 'Ref_Key'),
            );
        } catch (OneCRejectedException) {
            return [];
        }
    }

    private function byGroup(array $amounts, array $parents): array
    {
        $zero = SalesChanges::amount(0);
        $grouped = [];
        foreach ($amounts as $key => $amount) {
            $parent = $parents[$key] ?? 'unknown';
            $group = $parent === self::EMPTY_REF || $parent === '' ? 'ungrouped' : $parent;
            $grouped[$group] = ($grouped[$group] ?? $zero)->plus($amount);
        }

        return $grouped;
    }

    private function labels(OneCClient $client, array $keys): array
    {
        return ['ungrouped' => 'Без группы', 'unknown' => 'Группа не определена']
            + array_column($this->catalogRows($client, $keys, 'Ref_Key,Description'), 'Description', 'Ref_Key');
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
