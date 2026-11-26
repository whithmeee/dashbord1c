<?php

namespace App\Services\Documents;

use App\Exceptions\OneCRejectedException;
use App\Services\OneCClient;

class PartyMatcher
{
    public const AMBIGUOUS = CatalogLookup::AMBIGUOUS;

    private const COUNTERPARTIES = 'Catalog_Контрагенты';

    private const ORGANIZATIONS = 'Catalog_Организации';

    private const CANDIDATE_LIMIT = 10;

    private const SELECT = 'Ref_Key,Description,ИНН,КПП';

    public function __construct(private readonly CatalogLookup $catalog) {}

    public function equivalentCounterparties(OneCClient $client, array $party, ?string $current): array
    {
        $inn = $party['inn'];
        $kpp = $party['kpp'];
        if ($inn === '' || ($kpp === '' && strlen($inn) !== 12)) {
            return [];
        }

        $filter = 'ИНН eq '.$this->catalog->literal($inn).' and КПП eq '.$this->catalog->literal($kpp).' and DeletionMark eq false';
        $rows = $client->fetchTop(self::COUNTERPARTIES, [
            '$filter' => $filter,
            '$select' => self::SELECT,
            '$orderby' => 'Ref_Key asc',
        ], self::CANDIDATE_LIMIT + 1);
        if (count($rows) > self::CANDIDATE_LIMIT) {
            throw new OneCRejectedException('Слишком много карточек контрагента с одинаковыми ИНН и КПП.');
        }

        return array_values(array_filter($rows, fn (array $row): bool => isset($row['Ref_Key'])
            && $row['Ref_Key'] !== $current
            && trim((string) ($row['ИНН'] ?? '')) === $inn
            && trim((string) ($row['КПП'] ?? '')) === $kpp));
    }

    public function useContractOwner(array $party, array $owner): array
    {
        return $this->link(['chosen_key' => $owner['Ref_Key']] + $this->fresh($party), $owner, 'found');
    }

    public function counterparty(OneCClient $client, array $party): array
    {
        $party = $this->fresh($party);
        $found = $party['inn'] !== '' ? $this->byInn($client, self::COUNTERPARTIES, $party['inn']) : [];

        if (count($found) > 1 && $party['kpp'] !== '') {
            $found = $this->byInn($client, self::COUNTERPARTIES, $party['inn'], $party['kpp']) ?: $found;
        }

        if ($found !== []) {
            return $this->decide($party, $found, 'found');
        }

        $byName = $party['name'] !== ''
            ? $this->catalog->rows($client, self::COUNTERPARTIES, "Description eq {$this->catalog->literal($party['name'])} and DeletionMark eq false", self::CANDIDATE_LIMIT, self::SELECT)
            : [];

        return $this->decide($party, $byName, 'matched');
    }

    /**
     * @param  array<string, mixed>  $party
     * @return array<string, mixed>
     */
    public function organization(OneCClient $client, array $party): array
    {
        $party = $this->fresh($party);
        $found = $party['inn'] !== '' ? $this->byInn($client, self::ORGANIZATIONS, $party['inn']) : [];

        if ($found !== []) {
            return $this->decide($party, $found, 'found');
        }

        $all = $this->catalog->rows($client, self::ORGANIZATIONS, 'DeletionMark eq false');

        return $this->decide($party, count($all) === 1 ? $all : [], 'matched');
    }

    /**
     * @param  array<string, mixed>  $party
     */
    public function isOwnOrganization(OneCClient $client, array $party): bool
    {
        $inn = preg_replace('/\D/', '', (string) ($party['inn'] ?? ''));

        return $inn !== '' && $this->byInn($client, self::ORGANIZATIONS, $inn) !== [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function byInn(OneCClient $client, string $entity, string $inn, string $kpp = ''): array
    {
        $filter = "ИНН eq {$this->catalog->literal($inn)}";

        if ($kpp !== '') {
            $filter .= " and КПП eq {$this->catalog->literal($kpp)}";
        }

        return $this->catalog->rows($client, $entity, "{$filter} and DeletionMark eq false", self::CANDIDATE_LIMIT, self::SELECT);
    }

    /**
     * @param  array<string, mixed>  $party
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function decide(array $party, array $rows, string $match): array
    {
        if ($rows === []) {
            return ['ref_key' => null, 'match' => 'missing'] + $party;
        }

        if (count($rows) === 1) {
            return $this->link($party, $rows[0], $match);
        }

        $chosen = $this->catalog->chosen($rows, $party['chosen_key'] ?? null);

        return $chosen !== null ? $this->link($party, $chosen, 'found') : $this->ambiguous($party, $rows);
    }

    /**
     * @param  array<string, mixed>  $party
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function link(array $party, array $row, string $match): array
    {
        return ['ref_key' => $row['Ref_Key'], 'match' => $match, 'catalog_name' => (string) ($row['Description'] ?? '')] + $party;
    }

    /**
     * @param  array<string, mixed>  $party
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function ambiguous(array $party, array $rows): array
    {
        $candidates = array_map(fn (array $row): array => [
            'key' => $row['Ref_Key'],
            'name' => (string) ($row['Description'] ?? ''),
            'inn' => (string) ($row['ИНН'] ?? ''),
            'kpp' => (string) ($row['КПП'] ?? ''),
        ], $rows);

        return ['ref_key' => null, 'match' => self::AMBIGUOUS, 'candidates' => $candidates] + $party;
    }

    /**
     * @param  array<string, mixed>  $party
     * @return array<string, mixed>
     */
    private function fresh(array $party): array
    {
        unset($party['candidates'], $party['catalog_name']);

        return $party;
    }
}
