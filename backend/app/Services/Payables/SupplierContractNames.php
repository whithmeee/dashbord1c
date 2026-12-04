<?php

namespace App\Services\Payables;

use App\Exceptions\OneCException;
use App\Services\OneCClient;
use Illuminate\Support\Str;

final class SupplierContractNames
{
    private const CATALOG = 'Catalog_ДоговорыКонтрагентов';

    /**
     * @param  list<string>  $keys
     * @return array<string, string>
     */
    public function load(OneCClient $client, array $schema, array $keys): array
    {
        $keys = array_values(array_unique(array_filter($keys, fn (string $key): bool => Str::isUuid($key))));
        if ($keys === [] || ! isset($schema[self::CATALOG]['Description'])) {
            return [];
        }

        $names = [];
        foreach (array_chunk($keys, 15) as $chunk) {
            try {
                $filter = implode(' or ', array_map(fn (string $key): string => "Ref_Key eq guid'{$key}'", $chunk));
                foreach ($client->fetchTop(self::CATALOG, ['$select' => 'Ref_Key,Description', '$filter' => $filter], count($chunk)) as $row) {
                    $names[$row['Ref_Key']] = trim((string) ($row['Description'] ?? ''));
                }
            } catch (OneCException) {
                continue;
            }
        }

        return $names;
    }
}
