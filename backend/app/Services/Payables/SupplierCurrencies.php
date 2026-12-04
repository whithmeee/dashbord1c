<?php

namespace App\Services\Payables;

use App\Exceptions\OneCException;
use App\Services\OneCClient;
use Illuminate\Support\Str;

final class SupplierCurrencies
{
    private const CATALOG = 'Catalog_Валюты';

    public const ACCOUNTING_CODE = '643';

    /**
     * @param  list<string>  $keys
     * @return list<string>
     */
    public function accountingKeys(OneCClient $client, array $schema, array $keys): array
    {
        $keys = array_values(array_unique(array_filter($keys, fn (string $key): bool => Str::isUuid($key))));
        if ($keys === [] || ! isset($schema[self::CATALOG]['Code'])) {
            return [];
        }

        try {
            $filter = implode(' or ', array_map(fn (string $key): string => "Ref_Key eq guid'{$key}'", $keys));
            $rows = $client->fetchTop(self::CATALOG, ['$select' => 'Ref_Key,Code', '$filter' => $filter], count($keys));
        } catch (OneCException) {
            return [];
        }

        return array_values(array_map(
            fn (array $row): string => $row['Ref_Key'],
            array_filter($rows, fn (array $row): bool => trim((string) ($row['Code'] ?? '')) === self::ACCOUNTING_CODE),
        ));
    }
}
