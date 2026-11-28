<?php

namespace App\Services\Documents;

use App\Exceptions\OneCException;
use App\Exceptions\OneCRejectedException;
use App\Services\OneCClient;
use App\Services\OneCSchemaIndex;

class DocumentContractMatcher
{
    private const ENTITY = 'Catalog_ДоговорыКонтрагентов';

    private const EMPTY_REF = '00000000-0000-0000-0000-000000000000';

    public function __construct(
        private readonly CatalogLookup $catalog,
        private readonly PartyMatcher $parties,
        private readonly OneCSchemaIndex $schemaIndex,
    ) {}

    public function resolve(OneCClient $client, array $data): array
    {
        $source = $data['contract'] ?? [];
        $result = [
            'number' => $source['number'] ?? '',
            'date' => $source['date'] ?? '',
            'chosen_key' => $source['chosen_key'] ?? null,
            'ref_key' => null,
            'match' => 'missing',
        ];
        $current = $data['counterparty']['ref_key'];
        $organization = $data['buyer']['ref_key'];

        try {
            [$result, $party] = $organization === null
                ? [$result, null]
                : $this->select($client, $organization, $data['counterparty'], $current, $result);
        } catch (OneCException $exception) {
            if (! $exception instanceof OneCRejectedException && ! in_array($exception->getCode(), [401, 403], true)) {
                throw $exception;
            }

            $result['match'] = 'unavailable';
            $party = null;
        }

        if ($party !== null) {
            $data['counterparty'] = $this->parties->useContractOwner($data['counterparty'], $party);
        }

        $data['contract'] = $result;

        return $data;
    }

    private function select(OneCClient $client, string $organization, array $counterparty, ?string $current, array $result): array
    {
        $fields = $this->schemaIndex->load($client)[self::ENTITY] ?? [];
        $direct = $current === null ? [] : $this->rows($client, $organization, [$current], $fields);
        $exact = $this->matchingReference($direct, $result);
        $chosen = $this->catalog->chosen($direct, $result['chosen_key']);

        if ($chosen !== null || count($exact) === 1) {
            return [$this->linked($chosen ?? $exact[0], $result), null];
        }

        if ($exact !== []) {
            return [$this->candidates($exact, [], $result), null];
        }

        $related = $this->parties->equivalentCounterparties($client, $counterparty, $current);
        $other = [];
        $owners = [];
        if ($related !== []) {
            $byKey = array_column($related, null, 'Ref_Key');
            foreach ($this->matchingReference($this->rows($client, $organization, array_keys($byKey), $fields), $result) as $row) {
                $owner = $row['Owner_Key'] ?? $row['Owner'] ?? '';
                if (isset($byKey[$owner])) {
                    $owners[$row['Ref_Key']] = $byKey[$owner];
                    $other[] = $row;
                }
            }
        }

        $chosenOther = $this->catalog->chosen($other, $result['chosen_key']);
        if ($chosenOther !== null) {
            return [$this->linked($chosenOther, $result), $owners[$chosenOther['Ref_Key']]];
        }

        $cards = [...$other, ...$direct];
        if ($cards !== []) {
            return [$this->candidates($cards, $owners, $result), null];
        }

        if ($result['number'] !== '' || $result['date'] !== '') {
            $result['match'] = 'mismatch';
        }

        return [$result, null];
    }

    private function rows(OneCClient $client, string $organization, array $owners, array $fields): array
    {
        $stringOwner = isset($fields['Owner']) && ! isset($fields['Owner_Key']);
        $scope = implode(' or ', array_map(
            fn (string $key): string => $stringOwner
                ? 'Owner eq '.$this->catalog->literal($key)
                : 'Owner_Key eq guid'.$this->catalog->literal($key),
            $owners,
        ));
        $filter = "({$scope}) and Организация_Key eq guid".$this->catalog->literal($organization).' and DeletionMark eq false';
        if (isset($fields['Недействителен'])) {
            $filter .= ' and Недействителен eq false';
        }

        return array_values(array_filter(
            $client->fetchAll(self::ENTITY, ['$filter' => $filter, '$orderby' => 'Ref_Key asc'], 5),
            fn (array $row): bool => isset($row['Ref_Key']) && $row['Ref_Key'] !== self::EMPTY_REF
                && (! isset($row['Организация_Key']) || $row['Организация_Key'] === $organization)
                && ! ($row['DeletionMark'] ?? false)
                && ! ($row['Недействителен'] ?? false),
        ));
    }

    private function matchingReference(array $rows, array $reference): array
    {
        return array_values(array_filter($rows, function (array $row) use ($reference): bool {
            $matchesNumber = $reference['number'] === '' || $this->number($reference['number']) === $this->number((string) ($row['Номер'] ?? $row['НомерДоговора'] ?? ''));
            $matchesDate = $reference['date'] === '' || $reference['date'] === $this->date($row);

            return $matchesNumber && $matchesDate;
        }));
    }

    private function number(string $value): string
    {
        return mb_strtolower((string) preg_replace('/\s+/u', '', str_replace(['–', '—'], '-', $value)));
    }

    private function date(array $row): string
    {
        preg_match('/^\d{4}-\d{2}-\d{2}/', (string) ($row['Дата'] ?? $row['ДатаДоговора'] ?? ''), $parts);

        return $parts[0] ?? '';
    }

    private function linked(array $row, array $reference): array
    {
        $currency = $row['ВалютаРасчетов_Key'] ?? $row['ВалютаВзаиморасчетов_Key'] ?? null;

        return ['ref_key' => $row['Ref_Key'], 'match' => 'found', 'catalog_name' => (string) ($row['Description'] ?? '')]
            + ($currency === null || $currency === self::EMPTY_REF ? [] : ['currency_key' => $currency])
            + $reference;
    }

    private function candidates(array $rows, array $owners, array $reference): array
    {
        $items = array_map(function (array $row) use ($owners): array {
            $number = trim((string) ($row['Номер'] ?? $row['НомерДоговора'] ?? ''));
            $date = $this->date($row);
            $owner = $owners[$row['Ref_Key']]['Description'] ?? '';

            return [
                'key' => $row['Ref_Key'],
                'name' => (string) ($row['Description'] ?? ''),
                'details' => implode(', ', array_filter([
                    implode(' ', array_filter([$number !== '' ? "№ {$number}" : '', $date !== '' ? 'от '.date('d.m.Y', strtotime($date)) : ''])),
                    $owner !== '' ? "другая карточка: {$owner}" : '',
                ])),
            ];
        }, $rows);

        return ['match' => 'ambiguous', 'candidates' => $items] + $reference;
    }
}
