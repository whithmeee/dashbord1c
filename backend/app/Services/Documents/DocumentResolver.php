<?php

namespace App\Services\Documents;

use App\Services\OneCClient;

class DocumentResolver
{
    public function __construct(
        private readonly CatalogLookup $catalog,
        private readonly PartyMatcher $parties,
    ) {}

    /**
     * Link every party, item and the contract of the draft to records of the customer's 1C base.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function resolve(OneCClient $client, array $data): array
    {
        $data['counterparty'] = $this->parties->counterparty($client, $data['counterparty']);
        $data['buyer'] = $this->parties->organization($client, $data['buyer']);
        $data['contract'] = $this->contract($client, $data['counterparty'], $data['buyer']);
        $names = [];

        foreach ($data['items'] as $index => $item) {
            $names[$item['name']] ??= $this->nomenclature($client, $item['name']);
            $data['items'][$index] = array_merge($item, $names[$item['name']]);
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $counterparty
     * @param  array<string, mixed>  $buyer
     * @return array{ref_key: ?string, match: string}
     */
    private function contract(OneCClient $client, array $counterparty, array $buyer): array
    {
        if ($counterparty['ref_key'] === null || $buyer['ref_key'] === null) {
            return ['ref_key' => null, 'match' => 'missing'];
        }

        $rows = $this->catalog->rows(
            $client,
            'Catalog_ДоговорыКонтрагентов',
            "Owner_Key eq guid'{$counterparty['ref_key']}' and Организация_Key eq guid'{$buyer['ref_key']}' and DeletionMark eq false",
        );

        return $rows === []
            ? ['ref_key' => null, 'match' => 'missing']
            : ['ref_key' => $rows[0]['Ref_Key'], 'match' => count($rows) === 1 ? 'found' : 'matched'];
    }

    /**
     * @return array{ref_key: ?string, match: string}
     */
    public function nomenclature(OneCClient $client, string $name): array
    {
        if ($name === '') {
            return ['ref_key' => null, 'match' => 'missing'];
        }

        $literal = $this->catalog->literal($name);
        $exact = $this->catalog->rows($client, 'Catalog_Номенклатура', "Description eq {$literal} and DeletionMark eq false");

        if ($exact !== []) {
            return ['ref_key' => $exact[0]['Ref_Key'], 'match' => 'found'];
        }

        $similar = $this->catalog->rows($client, 'Catalog_Номенклатура', "substringof({$literal},Description) eq true and DeletionMark eq false");

        return count($similar) === 1
            ? ['ref_key' => $similar[0]['Ref_Key'], 'match' => 'matched']
            : ['ref_key' => null, 'match' => 'missing'];
    }
}
