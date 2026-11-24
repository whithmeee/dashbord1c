<?php

namespace App\Services\Documents;

use App\Services\Documents\Kinds\DocumentKinds;
use App\Services\OneCClient;
use Carbon\CarbonImmutable;
use Throwable;

class BasisDocumentFinder
{
    private const LIMIT = 100;

    private const NUMBER_FIELDS = ['НомерВходящегоДокумента', 'Number'];

    private const DATE_FIELDS = ['ДатаВходящегоДокумента', 'Date'];

    public function __construct(private readonly CatalogLookup $catalog) {}

    /**
     * Link the document a correction refers to with the document of the same parties in the customer's base.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function apply(OneCClient $client, array $data, ?string $entity): array
    {
        if (! DocumentKinds::find($data['type'])->isCorrection()) {
            return $data;
        }

        $base = $data['base_document'] ?? ['number' => '', 'date' => '', 'chosen_key' => null];
        unset($base['candidates']);
        $data['base_document'] = $this->resolve($client, $base + ['chosen_key' => null], $data, $entity);

        return $data;
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function resolve(OneCClient $client, array $base, array $data, ?string $entity): array
    {
        $missing = ['ref_key' => null, 'match' => 'missing'] + $base;
        $counterparty = $data['counterparty']['ref_key'] ?? null;
        $organization = $data['buyer']['ref_key'] ?? null;

        if ($entity === null || $counterparty === null || $organization === null || ($base['number'] === '' && $base['date'] === '')) {
            return $missing;
        }

        $rows = $this->catalog->rows(
            $client,
            $entity,
            "Контрагент_Key eq guid'{$counterparty}' and Организация_Key eq guid'{$organization}' and DeletionMark eq false",
            self::LIMIT,
            '',
            'Date desc',
        );
        $found = array_values(array_filter($rows, fn (array $row): bool => $this->matches($row, $base)));

        return match (count($found)) {
            0 => $missing,
            1 => ['ref_key' => $found[0]['Ref_Key'], 'match' => 'found'] + $base,
            default => $this->catalog->pick($found, $base['chosen_key'], fn (array $row): array => $this->described($row)) + $base,
        };
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $base
     */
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

    /**
     * @param  array<string, mixed>  $row
     * @return array{name: string, details: string}
     */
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
