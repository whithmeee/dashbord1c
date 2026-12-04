<?php

namespace App\Services\Payables;

use App\Exceptions\OneCException;
use App\Services\OneCClient;
use Illuminate\Support\Str;

final class SupplierDocumentHeaders
{
    private const CHUNK = 15;

    private const DUE_DATE_FIELDS = ['ОплатитьДо', 'ОплатаДо', 'СрокОплаты', 'ПлановаяДатаОплаты', 'ДатаПланируемойОплаты', 'ПлановаяДатаПлатежа'];

    private const DATE_TYPES = ['DateTime', 'DateTimeOffset'];

    private const BASE_FIELDS = ['ДокументОснование', 'Заказ'];

    private const EMPTY_REF = '00000000-0000-0000-0000-000000000000';

    public function dueDateFields(array $schema, string $entity): array
    {
        $candidates = array_intersect_key($schema[$entity] ?? [], array_flip(self::DUE_DATE_FIELDS));

        return array_keys(array_filter($candidates, fn (mixed $type): bool => in_array($type, self::DATE_TYPES, true)));
    }

    public function supportsDueDates(array $schema, array $entities): bool
    {
        foreach ($entities as $entity) {
            if ($this->dueDateFields($schema, $entity) !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array{entity: string, reference: string}>  $documents
     * @return array{headers: array<string, array<string, mixed>>, complete: bool}
     */
    public function load(OneCClient $client, array $schema, array $documents, bool $withDueDates, bool $withBases = false): array
    {
        $byEntity = [];
        foreach ($documents as $document) {
            $byEntity[$document['entity']][$document['reference']] = true;
        }

        $headers = [];
        $complete = true;
        foreach ($byEntity as $entity => $references) {
            if (! isset($schema[$entity]['Number'], $schema[$entity]['Date'])) {
                $complete = false;

                continue;
            }

            $dueFields = $withDueDates ? $this->dueDateFields($schema, $entity) : [];
            $baseFields = $withBases ? array_values(array_filter(self::BASE_FIELDS, fn (string $field): bool => isset($schema[$entity][$field]))) : [];
            $select = implode(',', ['Ref_Key', 'Number', 'Date', ...$dueFields, ...$baseFields, ...$this->optional($schema, $entity)]);
            foreach (array_chunk(array_keys($references), self::CHUNK) as $chunk) {
                try {
                    $filter = implode(' or ', array_map(fn (string $ref): string => "Ref_Key eq guid'{$ref}'", $chunk));
                    $rows = $client->fetchTop($entity, ['$select' => $select, '$filter' => $filter], count($chunk));
                } catch (OneCException) {
                    $complete = false;

                    continue;
                }

                foreach ($rows as $row) {
                    $headers[$entity.':'.$row['Ref_Key']] = $this->header($entity, $row, $dueFields);
                }
            }
        }

        return ['headers' => $headers, 'complete' => $complete];
    }

    private function optional(array $schema, string $entity): array
    {
        return array_values(array_filter(['СуммаДокумента', 'ВалютаДокумента_Key'], fn (string $field): bool => isset($schema[$entity][$field])));
    }

    private function header(string $entity, array $row, array $dueFields): array
    {
        $number = trim((string) ($row['Number'] ?? ''));
        $date = $this->date($row['Date'] ?? null);
        $dueDates = array_values(array_unique(array_filter(array_map(fn (string $field): ?string => $this->date($row[$field] ?? null), $dueFields))));
        $amount = $row['СуммаДокумента'] ?? null;

        return [
            'label' => SupplierDocumentTitles::label($entity, $number, $date ?? ''),
            'due_date' => count($dueDates) === 1 ? $dueDates[0] : null,
            'amount' => is_numeric($amount) ? (int) round($amount * 100) : null,
            'currency' => is_string($row['ВалютаДокумента_Key'] ?? null) ? $row['ВалютаДокумента_Key'] : null,
            'bases' => $this->bases($row),
        ];
    }

    private function bases(array $row): array
    {
        $bases = [];
        foreach (self::BASE_FIELDS as $field) {
            $value = $row[$field] ?? null;
            if (is_string($value) && Str::isUuid($value) && $value !== self::EMPTY_REF) {
                $bases[] = $value;
            }
        }

        return array_values(array_unique($bases));
    }

    private function date(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^(20\d{2})-(\d{2})-(\d{2})(?:T|$)/', $value, $parts)
            || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return null;
        }

        return substr($value, 0, 10);
    }
}
