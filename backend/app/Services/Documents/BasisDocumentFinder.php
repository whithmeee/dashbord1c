<?php

namespace App\Services\Documents;

use App\Services\Documents\Kinds\DocumentKind;
use App\Services\OneCClient;
use Carbon\CarbonImmutable;
use Throwable;

class BasisDocumentFinder
{
    private const LIMIT = 100;

    private const NUMBER_FIELDS = ['НомерВходящегоДокумента', 'Number'];

    private const DATE_FIELDS = ['ДатаВходящегоДокумента', 'Date'];

    public function __construct(private readonly CatalogLookup $catalog) {}

    public function apply(OneCClient $client, array $data, DocumentKind $kind, ConfigurationProfile $profile, array $schema): array
    {
        if ($kind->basisKind === null) {
            return $data;
        }

        $unfCorrection = $profile instanceof UnfProfile && $kind->isCorrection();
        if ($unfCorrection) {
            $entities = UnfCorrection::basisEntities($kind->key, $schema);
        } elseif ($kind->isCorrection()) {
            $entity = $profile->entity($kind->basisKind, $schema);
            $entities = $entity === null ? [] : [$entity => ''];
        } else {
            $entities = UnfTaxInvoice::basisEntities($kind->key, $schema);
        }

        $base = $data['base_document'] ?? ['number' => '', 'date' => '', 'chosen_key' => null];
        unset($base['candidates'], $base['entity']);
        $data['base_document'] = $this->resolve($client, $base + ['chosen_key' => null], $data, $entities, $unfCorrection || ! $kind->isCorrection());

        return $data;
    }

    private function resolve(OneCClient $client, array $base, array $data, array $entities, bool $posted): array
    {
        $missing = ['ref_key' => null, 'match' => 'missing'] + $base;
        $counterparty = $data['counterparty']['ref_key'] ?? null;
        $organization = $data['buyer']['ref_key'] ?? null;

        if ($entities === [] || $counterparty === null || $organization === null || ($base['number'] === '' && $base['date'] === '')) {
            return $missing;
        }

        $filter = "Контрагент_Key eq guid'{$counterparty}' and Организация_Key eq guid'{$organization}' and DeletionMark eq false";
        $found = [];
        $filter .= $posted ? ' and Posted eq true' : '';
        foreach ($entities as $entity => $operation) {
            $query = $operation === '' ? $filter : $filter.' and ВидОперации eq '.$this->catalog->literal($operation);
            $rows = $this->catalog->rows($client, $entity, $query, self::LIMIT, '', 'Date desc');
            foreach ($rows as $row) {
                if ($this->matches($row, $base)) {
                    $found[] = ['entity' => $entity] + $row;
                }
            }
        }

        $selected = count($found) === 1 ? $found[0] : $this->catalog->chosen($found, $base['chosen_key']);
        if ($selected !== null) {
            return ['ref_key' => $selected['Ref_Key'], 'match' => 'found', 'entity' => $selected['entity']] + $base;
        }

        return $found === [] ? $missing : $this->catalog->pick($found, null, fn (array $row): array => $this->described($row)) + $base;
    }

    private function matches(array $row, array $base): bool
    {
        $numberMatches = $base['number'] === '' || in_array($this->plain($base['number']), array_map(fn (string $field): string => $this->plain((string) ($row[$field] ?? '')), self::NUMBER_FIELDS), true);
        $dateMatches = $base['date'] === '' || in_array($base['date'], array_map(fn (string $field): string => substr((string) ($row[$field] ?? ''), 0, 10), self::DATE_FIELDS), true);

        return $numberMatches && $dateMatches;
    }

    private function plain(string $number): string
    {
        $plain = mb_strtoupper(preg_replace('/\s+/u', '', $number) ?? '');

        return ltrim($plain, '0') === '' ? $plain : ltrim($plain, '0');
    }

    private function described(array $row): array
    {
        $number = trim((string) ($row['НомерВходящегоДокумента'] ?? '')) ?: trim((string) ($row['Number'] ?? ''));
        $date = $this->shortDate((string) ($row['ДатаВходящегоДокумента'] ?? '') ?: (string) ($row['Date'] ?? ''));
        $sum = isset($row['СуммаДокумента']) ? number_format((float) $row['СуммаДокумента'], 2, ',', ' ').' ₽' : '';

        return ['name' => trim("№ {$number} от {$date}"), 'details' => $sum];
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
