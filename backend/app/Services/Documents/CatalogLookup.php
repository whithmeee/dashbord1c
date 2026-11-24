<?php

namespace App\Services\Documents;

use App\Exceptions\OneCRejectedException;
use App\Services\OneCClient;

class CatalogLookup
{
    private const EMPTY_REF = '00000000-0000-0000-0000-000000000000';

    /**
     * @return list<array<string, mixed>>
     */
    public function rows(OneCClient $client, string $entity, string $filter, int $top = 2, string $select = 'Ref_Key,Description'): array
    {
        try {
            $rows = $client->fetchTop($entity, ['$filter' => $filter, '$select' => $select], $top);
        } catch (OneCRejectedException) {
            return [];
        }

        return array_values(array_filter($rows, fn (array $row): bool => ($row['Ref_Key'] ?? self::EMPTY_REF) !== self::EMPTY_REF));
    }

    public function literal(string $value): string
    {
        return "'".str_replace("'", "''", $value)."'";
    }
}
