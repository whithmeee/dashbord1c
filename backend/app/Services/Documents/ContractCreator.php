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

    private const KIND_ENUMS = ['ВидыДоговоровКонтрагентов', 'ВидыДоговоров'];

    private const DATE_FIELDS = ['Дата', 'ДатаДоговора'];

    private const OWNER_TYPE = 'StandardODATA.Catalog_Контрагенты';

    private const KIND_NAMES = [
        DocumentKind::PURCHASE => 'СПоставщиком',
        DocumentKind::SALE => 'СПокупателем',
    ];

    private const CURRENCY_FIELDS = ['ВалютаВзаиморасчетов_Key', 'ВалютаРасчетов_Key'];

    private const RUBLE_CODE = '643';

    public function __construct(
        private readonly OneCSchemaIndex $schemaIndex,
        private readonly CatalogLookup $catalog,
        private readonly DocumentContractMatcher $matcher,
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

        $match = $this->matcher->resolve($client, $data)['contract']['match'];
        if (in_array($match, ['unavailable', 'mismatch'], true)) {
            throw new DocumentException('Сначала проверьте договор в 1С и сохраните черновик повторно.');
        }
        if ($match !== 'missing') {
            return;
        }

        $fields = $this->schemaIndex->load($client)[self::ENTITY] ?? null;

        if ($fields === null) {
            throw new DocumentException('В базе 1С нет справочника договоров контрагентов.');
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
        ];

        foreach (self::DATE_FIELDS as $field) {
            $values[$field] = $this->date($data['date'] ?? '');
        }

        $currencyField = collect(self::CURRENCY_FIELDS)->first(fn (string $field): bool => isset($fields[$field]));

        if ($currencyField !== null) {
            $values[$currencyField] = $this->ruble($client);
        }

        $stringOwner = ! isset($fields['Owner_Key']) && isset($fields['Owner']);
        $values[$stringOwner ? 'Owner' : 'Owner_Key'] = $owner;

        return ['Description' => 'Основной договор'] + array_filter(
            $values,
            fn (mixed $value, string $field): bool => isset($fields[$field]) && $value !== null,
            ARRAY_FILTER_USE_BOTH,
        ) + ($stringOwner ? ['Owner_Type' => self::OWNER_TYPE] : []);
    }

    private function kindName(OneCClient $client, DocumentKind $kind): ?string
    {
        $wanted = self::KIND_NAMES[$kind->direction];
        $members = collect(self::KIND_ENUMS)
            ->map(fn (string $enum): ?array => $this->schemaIndex->enumMembers($client, $enum))
            ->first(fn (?array $found): bool => $found !== null) ?? [];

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
