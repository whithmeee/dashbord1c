<?php

namespace App\Services\Documents;

use App\Services\OneCClient;

class DocumentResolver
{
    private const CANDIDATE_LIMIT = 10;

    public function __construct(
        private readonly CatalogLookup $catalog,
        private readonly PartyMatcher $parties,
        private readonly DocumentContractMatcher $contracts,
    ) {}

    public function resolve(OneCClient $client, array $data): array
    {
        $transfer = $data['type'] === StockTransfer::TYPE;
        if (! $transfer) {
            $data['counterparty'] = $this->parties->counterparty($client, $data['counterparty']);
        }
        $data['buyer'] = $this->parties->organization($client, $data['buyer'],
            $data['type'] === 'reconciliation' || CashOrder::tryFrom($data['type']) !== null
            || ($transfer && ($data['buyer']['inn'] !== '' || $data['buyer']['name'] !== '')),
        );
        if ($data['type'] === 'reconciliation') {
            $data['contract'] += ['ref_key' => null, 'match' => 'missing'];

            return $data;
        }
        if (! $transfer) {
            $data = $this->contracts->resolve($client, $data);
        } else {
            $data['contract'] += ['ref_key' => null, 'match' => 'missing'];
        }
        $found = [];

        foreach ($data['items'] as $index => $item) {
            unset($item['candidates']);
            $chosenKey = $item['chosen_key'] ?? null;
            $found[$item['name']."\0".$chosenKey] ??= $this->nomenclature($client, $item['name'], $chosenKey);
            $data['items'][$index] = array_merge($item, $found[$item['name']."\0".$chosenKey]);
        }

        return $data;
    }

    public function nomenclature(OneCClient $client, string $name, ?string $chosenKey = null): array
    {
        if ($name === '') {
            return ['ref_key' => null, 'match' => 'missing'];
        }

        $literal = $this->catalog->literal($name);
        $exact = $this->catalog->rows($client, 'Catalog_Номенклатура', "Description eq {$literal} and DeletionMark eq false", self::CANDIDATE_LIMIT, '');

        if (count($exact) > 1) {
            return $this->catalog->pick($exact, $chosenKey, fn (array $row): array => $this->described($row, $this->nomenclatureDetails($row)));
        }

        if ($exact !== []) {
            return ['ref_key' => $exact[0]['Ref_Key'], 'match' => 'found'];
        }

        $similar = $this->catalog->rows(
            $client,
            'Catalog_Номенклатура',
            "substringof({$literal},Description) eq true and DeletionMark eq false",
            self::CANDIDATE_LIMIT,
            'Ref_Key,Description,Code',
        );

        return match (count($similar)) {
            0 => ['ref_key' => null, 'match' => 'missing'],
            1 => ['ref_key' => $similar[0]['Ref_Key'], 'match' => 'matched'],
            default => $this->catalog->pick($similar, $chosenKey, fn (array $row): array => $this->described($row, $this->nomenclatureDetails($row))),
        };
    }

    private function described(array $row, string $details): array
    {
        return ['name' => (string) ($row['Description'] ?? ''), 'details' => $details];
    }

    private function nomenclatureDetails(array $row): string
    {
        return implode(', ', array_filter([
            ($row['Артикул'] ?? '') !== '' ? 'арт. '.$row['Артикул'] : null,
            ($row['Code'] ?? '') !== '' ? 'код '.trim((string) $row['Code']) : null,
        ]));
    }
}
