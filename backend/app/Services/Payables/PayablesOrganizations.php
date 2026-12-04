<?php

namespace App\Services\Payables;

use App\Exceptions\OneCException;
use App\Services\OneCClient;
use Illuminate\Support\Str;

final class PayablesOrganizations
{
    private const CATALOG = 'Catalog_Организации';

    /**
     * @return array<string, string>
     */
    public function load(OneCClient $client, array $schema, array $rows): array
    {
        $keys = array_values(array_unique(array_filter(array_column($rows, 'organization'), fn (mixed $key): bool => is_string($key) && Str::isUuid($key))));
        $organizations = array_fill_keys($keys, '');
        if ($keys === [] || ! isset($schema[self::CATALOG]['Description'])) {
            return $organizations;
        }

        try {
            $filter = implode(' or ', array_map(fn (string $key): string => "Ref_Key eq guid'{$key}'", $keys));
            foreach ($client->fetchTop(self::CATALOG, ['$select' => 'Ref_Key,Description', '$filter' => $filter], count($keys)) as $row) {
                $organizations[$row['Ref_Key']] = trim((string) ($row['Description'] ?? ''));
            }
        } catch (OneCException) {
            return $organizations;
        }

        return $organizations;
    }
}
