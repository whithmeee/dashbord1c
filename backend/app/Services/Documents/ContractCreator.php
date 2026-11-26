<?php

namespace App\Services\Documents;

use App\Exceptions\DocumentException;
use App\Services\Documents\Kinds\DocumentKind;
use App\Services\OneCClient;
use App\Services\OneCSchemaIndex;
use Carbon\CarbonImmutable;

class ContractCreator
{
    private const ENTITY = 'Catalog_ДоговорыКонтрагентов';

    private const KIND_ENUM = 'ВидыДоговоровКонтрагентов';

    private const KIND_NAMES = [
        DocumentKind::PURCHASE => 'СПоставщиком',
        DocumentKind::SALE => 'СПокупателем',
    ];

    private const CURRENCY_FIELDS = ['ВалютаВзаиморасчетов_Key', 'ВалютаРасчетов_Key'];

    private const RUBLE_CODE = '643';

    public function __construct(
        private readonly OneCSchemaIndex $schemaIndex,
        private readonly CatalogLookup $catalog,
    ) {}

    /**
     * Create the contract between the counterparty and the organization of the draft unless the base already has one.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws DocumentException
     */
    public function create(OneCClient $client, array $data, DocumentKind $kind): void
    {
        $owner = $data['counterparty']['ref_key'] ?? null;
        $organization = $data['buyer']['ref_key'] ?? null;

        if ($owner === null || $organization === null) {
            throw new DocumentException('Чтобы создать договор, контрагент и организация должны быть найдены в базе 1С.');
        }

        $fields = $this->schemaIndex->load($client)[self::ENTITY] ?? null;

        if ($fields === null) {
            throw new DocumentException('В базе 1С нет справочника договоров контрагентов.');
        }

        if (($data['contract']['match'] ?? 'missing') !== 'missing') {
            return;
        }

        $client->create(self::ENTITY, $this->payload($client, $data, $kind, $fields, $owner, $organization));
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $fields
     * @return array<string, mixed>
     */
    private function payload(OneCClient $client, array $data, DocumentKind $kind, array $fields, string $owner, string $organization): array
    {
        $values = [
            'Организация_Key' => $organization,
            'ВидДоговора' => $this->kindName($client, $kind),
            'Дата' => $this->date($data['date'] ?? ''),
        ];

        $currencyField = collect(self::CURRENCY_FIELDS)->first(fn (string $field): bool => isset($fields[$field]));

        if ($currencyField !== null) {
            $values[$currencyField] = $this->ruble($client);
        }

        $values += isset($fields['Owner_Key']) || ! isset($fields['Owner'])
            ? ['Owner_Key' => $owner]
            : ['Owner' => $owner];

        return ['Description' => 'Основной договор'] + array_filter(
            $values,
            fn (mixed $value, string $field): bool => isset($fields[$field]) && $value !== null,
            ARRAY_FILTER_USE_BOTH,
        );
    }

    private function kindName(OneCClient $client, DocumentKind $kind): ?string
    {
        $wanted = self::KIND_NAMES[$kind->direction];
        $members = $this->schemaIndex->enumMembers($client, self::KIND_ENUM) ?? [];

        return in_array($wanted, $members, true) || $members === [] ? $wanted : null;
    }

    private function ruble(OneCClient $client): ?string
    {
        $rows = $this->catalog->rows(
            $client,
            'Catalog_Валюты',
            'Code eq '.$this->catalog->literal(self::RUBLE_CODE).' and DeletionMark eq false',
        );

        return $rows[0]['Ref_Key'] ?? null;
    }

    private function date(string $value): ?string
    {
        return $value === '' ? null : CarbonImmutable::parse($value)->format('Y-m-d\T00:00:00');
    }
}
