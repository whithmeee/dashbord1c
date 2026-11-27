<?php

namespace App\Services\Receivables;

use App\Services\OneCClient;

class ReceivablesCounterpartyNames
{
    private const CHUNK = 25;

    /**
     * @param  array<string, array<string, string>>  $schema
     * @param  list<string>  $keys
     * @return array<string, string>
     */
    public function load(OneCClient $client, array $schema, array $keys): array
    {
        if (! isset($schema['Catalog_Контрагенты']['Description'])) {
            return [];
        }

        $names = [];

        foreach (array_chunk(array_values(array_unique($keys)), self::CHUNK) as $chunk) {
            $filter = implode(' or ', array_map(fn (string $key): string => "Ref_Key eq guid'{$key}'", $chunk));

            foreach ($client->fetchAll('Catalog_Контрагенты', ['$filter' => $filter, '$select' => 'Ref_Key,Description'], 1) as $row) {
                $names[$row['Ref_Key']] = (string) $row['Description'];
            }
        }

        return $names;
    }
}
