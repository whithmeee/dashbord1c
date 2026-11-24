<?php

namespace App\Services\Documents;

use App\Exceptions\OneCRejectedException;
use App\Services\OneCClient;

class CatalogLookup
{
    public const AMBIGUOUS = 'ambiguous';

    private const EMPTY_REF = '00000000-0000-0000-0000-000000000000';

    /**
     * @param  string  $select  comma separated fields, empty to read whole records
     * @return list<array<string, mixed>>
     */
    public function rows(OneCClient $client, string $entity, string $filter, int $top = 2, string $select = 'Ref_Key,Description', string $order = ''): array
    {
        $query = ['$filter' => $filter];

        if ($select !== '') {
            $query['$select'] = $select;
        }

        if ($order !== '') {
            $query['$orderby'] = $order;
        }

        try {
            $rows = $client->fetchTop($entity, $query, $top);
        } catch (OneCRejectedException) {
            return [];
        }

        return array_values(array_filter($rows, fn (array $row): bool => ($row['Ref_Key'] ?? self::EMPTY_REF) !== self::EMPTY_REF));
    }

    public function literal(string $value): string
    {
        return "'".str_replace("'", "''", $value)."'";
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>|null
     */
    public function chosen(array $rows, mixed $key): ?array
    {
        foreach ($rows as $row) {
            if ($key !== null && $row['Ref_Key'] === $key) {
                return $row;
            }
        }

        return null;
    }

    /**
     * Link the record the user chose among duplicates, or offer all of them.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  callable(array<string, mixed>): array{name: string, details: string}  $describe
     * @return array<string, mixed>
     */
    public function pick(array $rows, mixed $chosenKey, callable $describe): array
    {
        $chosen = $this->chosen($rows, $chosenKey);

        if ($chosen !== null) {
            return ['ref_key' => $chosen['Ref_Key'], 'match' => 'found'];
        }

        return [
            'ref_key' => null,
            'match' => self::AMBIGUOUS,
            'candidates' => array_map(fn (array $row): array => ['key' => $row['Ref_Key']] + $describe($row), $rows),
        ];
    }
}
