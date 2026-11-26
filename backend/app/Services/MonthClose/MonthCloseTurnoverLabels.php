<?php

namespace App\Services\MonthClose;

use App\Exceptions\OneCException;
use App\Services\OneCClient;
use App\Services\OneCSchemaIndex;
use Illuminate\Support\Facades\Cache;

class MonthCloseTurnoverLabels
{
    private const CATALOGS = [
        'organization' => 'Catalog_Организации',
        'counterparty' => 'Catalog_Контрагенты',
        'currency' => 'Catalog_Валюты',
    ];

    public function __construct(private readonly OneCSchemaIndex $schemaIndex) {}

    public function describe(OneCClient $client, array $items): array
    {
        if ($items === []) {
            return [];
        }

        $schema = $this->schemaIndex->load($client);
        foreach (self::CATALOGS as $label => $catalog) {
            $key = $label.'_key';
            $names = isset($schema[$catalog]['Ref_Key'], $schema[$catalog]['Description'])
                ? $this->names($client, $catalog, array_column($items, $key))
                : [];
            foreach ($items as &$item) {
                $item[$label] = $names[$item[$key]] ?? $item[$key];
            }
            unset($item);
        }

        return $items;
    }

    private function names(OneCClient $client, string $catalog, array $keys): array
    {
        $keys = array_filter(array_unique($keys), fn (string $key): bool => preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/iD', $key) === 1);
        sort($keys);
        $names = [];
        foreach (array_chunk($keys, 20) as $chunk) {
            $cacheKey = $client->cacheKey('month-close-labels:'.$catalog.':'.hash('sha256', implode(',', $chunk)));
            $filter = implode(' or ', array_map(fn (string $key): string => "Ref_Key eq guid'{$key}'", $chunk));
            try {
                $rows = Cache::remember($cacheKey, (int) config('services.onec.reference_cache_ttl'), fn (): array => $client->fetchTop(
                    $catalog, ['$filter' => $filter, '$select' => 'Ref_Key,Description'], count($chunk),
                ));
            } catch (OneCException) {
                break;
            }
            $names += array_column($rows, 'Description', 'Ref_Key');
        }

        return $names;
    }
}
