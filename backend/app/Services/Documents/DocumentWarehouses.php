<?php

namespace App\Services\Documents;

use App\Services\Documents\Kinds\DocumentKinds;
use App\Services\OneCClient;
use App\Services\OneCSchemaIndex;
use Illuminate\Support\Facades\Cache;

class DocumentWarehouses
{
    public function __construct(private readonly OneCSchemaIndex $schemaIndex) {}

    public function apply(OneCClient $client, array $data, ?string $documentEntity): array
    {
        if (! DocumentKinds::find($data['type'])->usesWarehouse || $documentEntity === null) {
            return $this->withoutWarehouses($data);
        }

        $schema = $this->schemaIndex->load($client);
        $structuralUnits = 'Catalog_СтруктурныеЕдиницы';
        if (isset($schema[$documentEntity]['СтруктурнаяЕдиница_Key']) && $this->catalog($structuralUnits, $schema) !== null) {
            return $this->applyToHeader($client, $data, $structuralUnits, $schema[$structuralUnits]);
        }

        $references = $this->schemaIndex->warehouseCatalogs($client);
        $itemCatalog = $this->catalog($references["{$documentEntity}_Товары"] ?? $references["{$documentEntity}_Товары_RowType"] ?? null, $schema);
        $headerCatalog = isset($schema[$documentEntity]['Склад_Key'])
            ? $this->catalog($references[$documentEntity] ?? null, $schema)
            : null;

        if ($itemCatalog !== null) {
            return $this->applyToItems($client, $data, $itemCatalog, $schema[$itemCatalog]);
        }

        if ($headerCatalog !== null) {
            return $this->applyToHeader($client, $data, $headerCatalog, $schema[$headerCatalog]);
        }

        return $this->withoutWarehouses($data);
    }

    private function catalog(?string $catalog, array $schema): ?string
    {
        return $catalog !== null
            && isset($schema[$catalog]['Ref_Key'], $schema[$catalog]['Description'])
            ? $catalog
            : null;
    }

    private function applyToItems(OneCClient $client, array $data, string $catalog, array $fields): array
    {
        $warehouses = $this->options($client, $catalog, $fields);
        $names = array_column($warehouses, 'name', 'key');
        $mixed = DocumentKinds::find($data['type'])->isMixed();

        foreach ($data['items'] as $index => $item) {
            if ($mixed && ($item['line_type'] ?? null) !== 'goods') {
                unset($data['items'][$index]['warehouse_key'], $data['items'][$index]['warehouse_name'], $data['items'][$index]['warehouse_invalid']);

                continue;
            }
            $requested = $item['warehouse_key'] ?? null;
            $invalid = $requested !== null && ! isset($names[$requested]);
            $key = $invalid ? null : $requested;
            $data['items'][$index] = [
                ...$item,
                'warehouse_key' => $key,
                'warehouse_name' => $key === null ? null : $names[$key],
                'warehouse_invalid' => $invalid,
            ];
        }

        unset($data['warehouse_key'], $data['warehouse_name'], $data['warehouse_invalid']);

        return [...$data, 'warehouse_mode' => 'items', 'warehouses' => $warehouses];
    }

    private function applyToHeader(OneCClient $client, array $data, string $catalog, array $fields): array
    {
        $warehouses = $this->options($client, $catalog, $fields);
        $names = array_column($warehouses, 'name', 'key');
        $requested = $data['warehouse_key'] ?? null;
        $invalid = $requested !== null && ! isset($names[$requested]);
        $key = $invalid ? null : $requested;

        foreach ($data['items'] as $index => $item) {
            unset($data['items'][$index]['warehouse_key'], $data['items'][$index]['warehouse_name'], $data['items'][$index]['warehouse_invalid']);
        }

        return [
            ...$data,
            'warehouse_mode' => 'header',
            'warehouses' => $warehouses,
            'warehouse_key' => $key,
            'warehouse_name' => $key === null ? null : $names[$key],
            'warehouse_invalid' => $invalid,
        ];
    }

    private function options(OneCClient $client, string $catalog, array $fields): array
    {
        return Cache::remember(
            $client->cacheKey("document-warehouses:{$catalog}"),
            (int) config('services.onec.reference_cache_ttl'),
            function () use ($client, $catalog, $fields): array {
                $query = ['$select' => 'Ref_Key,Description'];
                if (isset($fields['DeletionMark'])) {
                    $query['$filter'] = 'DeletionMark eq false';
                }

                $rows = $client->fetchAll($catalog, $query);

                return array_values(array_map(
                    fn (array $row): array => ['key' => (string) $row['Ref_Key'], 'name' => (string) $row['Description']],
                    array_filter($rows, fn (array $row): bool => isset($row['Ref_Key'], $row['Description'])),
                ));
            },
        );
    }

    private function withoutWarehouses(array $data): array
    {
        unset($data['warehouse_key'], $data['warehouse_name'], $data['warehouse_invalid']);

        foreach ($data['items'] as $index => $item) {
            unset($data['items'][$index]['warehouse_key'], $data['items'][$index]['warehouse_name'], $data['items'][$index]['warehouse_invalid']);
        }

        return [...$data, 'warehouse_mode' => 'none', 'warehouses' => []];
    }
}
