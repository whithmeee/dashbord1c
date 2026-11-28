<?php

namespace App\Services\Documents;

use App\Exceptions\DocumentException;
use App\Exceptions\OneCException;
use App\Exceptions\OneCRejectedException;
use App\Services\Documents\Kinds\DocumentKinds;
use App\Services\OneCClient;
use App\Services\OneCSchemaIndex;

class NomenclatureCreator
{
    private const ENTITY = 'Catalog_Номенклатура';

    private const KINDS = 'Catalog_ВидыНоменклатуры';

    private const CATEGORIES = 'Catalog_КатегорииНоменклатуры';

    private const UNITS = 'Catalog_КлассификаторЕдиницИзмерения';

    private const CATALOG_LIMIT = 200;

    public function __construct(
        private readonly OneCSchemaIndex $schemaIndex,
        private readonly DocumentResolver $resolver,
        private readonly NomenclatureDefaults $defaults,
    ) {}

    public function options(OneCClient $client, array $data): array
    {
        $schema = $this->requireSchema($client);
        $kindCatalog = isset($schema[self::ENTITY]['КатегорияНоменклатуры_Key']) ? self::CATEGORIES : self::KINDS;
        $kinds = $this->catalog($client, $schema, $kindCatalog);
        $units = $this->unitCatalog($client, $schema);
        $items = [];
        $mixed = DocumentKinds::find($data['type'])->isMixed();

        foreach ($data['items'] as $index => $item) {
            $lineType = $item['line_type'] ?? null;
            if ($item['match'] === 'missing' && $item['name'] !== '' && (! $mixed || $lineType !== null)) {
                $items[] = [
                    'index' => $index,
                    'name' => $item['name'],
                    'kind_key' => $mixed && $lineType === 'services' ? $this->serviceKind($kinds) : $this->defaults->kind($kinds),
                    'unit_key' => $this->defaults->unit($units, (string) ($item['unit'] ?? '')),
                    'vat_rate' => $this->defaults->vat((string) ($item['vat_rate'] ?? '')),
                ];
            }
        }

        return [
            'kinds' => $kinds,
            'units' => $units,
            'vat_rates' => array_map(
                fn (string $value, string $label): array => ['value' => $value, 'label' => $label],
                array_keys(NomenclatureDefaults::VAT_RATES),
                NomenclatureDefaults::VAT_RATES,
            ),
            'items' => $items,
        ];
    }

    public function create(OneCClient $client, array $data, array $specs): void
    {
        $fields = $this->requireSchema($client)[self::ENTITY];
        $created = [];
        $kind = DocumentKinds::find($data['type']);

        if ($kind->isMixed()) {
            foreach ($specs as $spec) {
                if (isset($data['items'][$spec['index']]) && empty($data['items'][$spec['index']]['line_type'])) {
                    throw new DocumentException('Укажите тип каждой позиции смешанного документа перед созданием номенклатуры.');
                }
            }
        }

        foreach ($specs as $spec) {
            $item = $data['items'][$spec['index']] ?? null;

            if ($item === null || $item['name'] === '' || isset($created[$item['name']])) {
                continue;
            }

            $created[$item['name']] = true;

            if (in_array($this->resolver->nomenclature($client, $item['name'])['match'], ['found', CatalogLookup::AMBIGUOUS], true)) {
                continue;
            }

            $service = $kind->isMixed() ? $item['line_type'] === 'services' : $kind->itemsPart === 'Услуги';
            $client->create(self::ENTITY, $this->payload($item['name'], $spec, $fields, $service));
        }
    }

    private function serviceKind(array $kinds): ?string
    {
        foreach ($kinds as $kind) {
            if (preg_match('/услуг|работ/iu', $kind['name']) === 1) {
                return $kind['key'];
            }
        }

        return null;
    }

    private function payload(string $name, array $spec, array $fields, bool $service): array
    {
        $values = [
            'НаименованиеПолное' => $name,
            'ВидНоменклатуры_Key' => $spec['kind_key'] ?? null,
            'КатегорияНоменклатуры_Key' => $spec['kind_key'] ?? null,
            'ЕдиницаИзмерения_Key' => $spec['unit_key'] ?? null,
            'СтавкаНДС' => $spec['vat_rate'] ?? null,
        ];
        if (isset($fields['КатегорияНоменклатуры_Key'])) {
            $values['ТипНоменклатуры'] = $service ? 'Услуга' : 'Запас';
            $values['ВидСтавкиНДС'] = $this->unfTaxRate($spec['vat_rate'] ?? null);
        }

        return ['Description' => $name] + array_filter(
            $values,
            fn (mixed $value, string $field): bool => isset($fields[$field]) && $value !== null,
            ARRAY_FILTER_USE_BOTH,
        );
    }

    private function unfTaxRate(?string $rate): ?string
    {
        return match ($rate) {
            'НДС20', 'НДС22' => 'Общая',
            'НДС10' => 'Пониженная',
            'НДС7' => 'ОбщаяУСН',
            'НДС5' => 'ПониженнаяУСН',
            'НДС0' => 'Нулевая',
            'БезНДС' => 'БезНДС',
            default => null,
        };
    }

    private function requireSchema(OneCClient $client): array
    {
        $schema = $this->schemaIndex->load($client);

        if (! isset($schema[self::ENTITY])) {
            throw new DocumentException('В базе 1С нет справочника номенклатуры.');
        }

        return $schema;
    }

    private function unitCatalog(OneCClient $client, array $schema): array
    {
        try {
            $entity = $this->schemaIndex->unitCatalogs($client)[self::ENTITY] ?? self::UNITS;
        } catch (OneCException) {
            $entity = self::UNITS;
        }

        return isset($schema[$entity]['Owner_Key']) ? [] : $this->catalog($client, $schema, $entity);
    }

    private function catalog(OneCClient $client, array $schema, string $entity): array
    {
        if (! isset($schema[$entity])) {
            return [];
        }

        try {
            $rows = $client->fetchTop($entity, ['$filter' => 'DeletionMark eq false', '$select' => 'Ref_Key,Description'], self::CATALOG_LIMIT);
        } catch (OneCRejectedException) {
            return [];
        }

        return array_values(array_map(
            fn (array $row): array => ['key' => (string) $row['Ref_Key'], 'name' => (string) ($row['Description'] ?? '')],
            array_filter($rows, fn (array $row): bool => isset($row['Ref_Key'])),
        ));
    }
}
