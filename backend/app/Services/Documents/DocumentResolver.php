<?php

namespace App\Services\Documents;

use App\Services\OneCClient;
use App\Services\OneCSchemaIndex;
use Carbon\CarbonImmutable;
use Throwable;

class DocumentResolver
{
    private const CANDIDATE_LIMIT = 10;

    public function __construct(
        private readonly CatalogLookup $catalog,
        private readonly PartyMatcher $parties,
        private readonly OneCSchemaIndex $schemaIndex,
    ) {}

    public function resolve(OneCClient $client, array $data): array
    {
        $data['counterparty'] = $this->parties->counterparty($client, $data['counterparty']);
        $data['buyer'] = $this->parties->organization($client, $data['buyer']);
        $data['contract'] = $this->contract($client, $data['counterparty'], $data['buyer'], $data['contract']['chosen_key'] ?? null);
        $found = [];

        foreach ($data['items'] as $index => $item) {
            unset($item['candidates']);
            $chosenKey = $item['chosen_key'] ?? null;
            $found[$item['name']."\0".$chosenKey] ??= $this->nomenclature($client, $item['name'], $chosenKey);
            $data['items'][$index] = array_merge($item, $found[$item['name']."\0".$chosenKey]);
        }

        return $data;
    }

    private function contract(OneCClient $client, array $counterparty, array $buyer, ?string $chosenKey): array
    {
        $result = ['ref_key' => null, 'match' => 'missing', 'chosen_key' => $chosenKey];

        if ($counterparty['ref_key'] === null || $buyer['ref_key'] === null) {
            return $result;
        }

        $entity = 'Catalog_ДоговорыКонтрагентов';
        $fields = $this->schemaIndex->load($client)[$entity] ?? [];
        $owner = $counterparty['ref_key'];
        $ownerFilter = isset($fields['Owner']) && ! isset($fields['Owner_Key'])
            ? 'Owner eq '.$this->catalog->literal($owner)
            : "Owner_Key eq guid'{$owner}'";
        $filter = "{$ownerFilter} and Организация_Key eq guid'{$buyer['ref_key']}' and DeletionMark eq false";
        if (isset($fields['Недействителен'])) {
            $filter .= ' and Недействителен eq false';
        }
        $rows = $this->catalog->rows(
            $client,
            $entity,
            $filter,
            self::CANDIDATE_LIMIT,
            '',
        );

        $resolved = match (true) {
            $rows === [] => $result,
            count($rows) === 1 => ['ref_key' => $rows[0]['Ref_Key'], 'match' => 'found'] + $result,
            default => $this->catalog->pick($rows, $chosenKey, fn (array $row): array => $this->described($row, $this->contractDetails($row))) + $result,
        };
        $selected = $this->catalog->chosen($rows, $resolved['ref_key']);
        $currency = $selected['ВалютаРасчетов_Key'] ?? null;

        return $currency === null || $currency === '00000000-0000-0000-0000-000000000000'
            ? $resolved
            : $resolved + ['currency_key' => $currency];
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

    private function contractDetails(array $row): string
    {
        $number = trim((string) ($row['Номер'] ?? $row['НомерДоговора'] ?? ''));
        $date = $this->shortDate((string) ($row['Дата'] ?? $row['ДатаДоговора'] ?? ''));

        return implode(' ', array_filter([$number !== '' ? "№ {$number}" : null, $date !== '' ? "от {$date}" : null]));
    }

    private function shortDate(string $value): string
    {
        try {
            return $value === '' ? '' : CarbonImmutable::parse($value)->format('d.m.Y');
        } catch (Throwable) {
            return '';
        }
    }
}
