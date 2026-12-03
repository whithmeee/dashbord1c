<?php

namespace App\Services;

use App\Exceptions\OneCException;
use App\Exceptions\OneCRejectedException;
use App\Models\Integration;

class DataQualityInspector
{
    private const COUNTERPARTIES = 'Catalog_Контрагенты';

    private const CONTRACTS = 'Catalog_ДоговорыКонтрагентов';

    public function __construct(
        private readonly OneCSchemaIndex $schemaIndex,
        private readonly DataQualityRules $rules,
        private readonly CounterpartyActivity $activity,
    ) {}

    public function inspect(Integration $integration): DataQualitySnapshot
    {
        $client = new OneCClient($integration);
        $schema = $this->schemaIndex->load($client);
        $counterpartyFields = $schema[self::COUNTERPARTIES] ?? [];
        $contractFields = $schema[self::CONTRACTS] ?? [];
        $ownerField = $this->ownerField($contractFields);
        $capabilities = $this->capabilities($counterpartyFields, $contractFields);
        $counterparties = $this->counterparties($client, $counterpartyFields);
        $contracts = $capabilities['contracts'] ? $this->contracts($client, $contractFields, $ownerField) : [];
        $owners = [];

        foreach ($contracts as $contract) {
            $owner = $contract[$ownerField] ?? '';
            $ownerType = $contract['Owner_Type'] ?? 'StandardODATA.'.self::COUNTERPARTIES;
            if ($owner !== '' && $ownerType === 'StandardODATA.'.self::COUNTERPARTIES
                && ! ($contract['DeletionMark'] ?? false) && ! ($contract['Недействителен'] ?? false)) {
                $owners[(string) $owner] = true;
            }
        }

        return new DataQualitySnapshot(
            $integration->id,
            now()->toISOString(),
            count($counterparties) + count($contracts),
            $capabilities,
            $this->rules->inspect($counterparties, $owners, $capabilities, $capabilities['contracts'] ? $this->activity->tradeByCounterparty($client, $schema) : null),
        );
    }

    public function invalidInnIssues(Integration $integration): array
    {
        [$client, $fields] = $this->taxSource($integration);

        return $this->rules->invalidInnIssues($this->counterparties($client, $fields), $this->capabilities($fields, []));
    }

    public function duplicateInnGroups(Integration $integration): array
    {
        [$client, $fields] = $this->taxSource($integration);
        $selected = $this->availableFields(['Ref_Key', 'Description', 'DeletionMark', 'IsFolder', 'ИНН', 'КПП'], $fields);
        $cards = $client->fetchAll(self::COUNTERPARTIES, ['$select' => implode(',', $selected)]);

        foreach ($cards as $card) {
            if (! ($card['IsFolder'] ?? false) && ! ($card['DeletionMark'] ?? false)
                && (empty($card['Ref_Key']) || ! array_key_exists('ИНН', $card) || ! array_key_exists('КПП', $card))) {
                throw new OneCException('1С вернула неполные реквизиты контрагентов.');
            }
        }

        return $this->rules->duplicateInnGroups($cards);
    }

    private function taxSource(Integration $integration): array
    {
        $client = new OneCClient($integration);
        $fields = $this->schemaIndex->load($client)[self::COUNTERPARTIES] ?? [];
        if (! isset($fields['Ref_Key'], $fields['Description'], $fields['ИНН'], $fields['КПП'])) {
            throw new OneCRejectedException('Для этой базы недоступна проверка ИНН и КПП контрагентов.');
        }

        return [$client, $fields];
    }

    private function counterparties(OneCClient $client, array $fields): array
    {
        if ($fields === []) {
            return [];
        }

        return $client->fetchAll(self::COUNTERPARTIES, [
            '$select' => implode(',', $this->availableFields([
                'Ref_Key', 'Description', 'DeletionMark', 'IsFolder', 'ЮридическоеФизическоеЛицо', 'ИНН', 'КПП', 'ИННВведенКорректно', 'КППВведенКорректно',
            ], $fields)),
        ]);
    }

    private function contracts(OneCClient $client, array $fields, string $ownerField): array
    {
        $selected = $this->availableFields(['Ref_Key', 'Description', $ownerField, 'DeletionMark', 'Недействителен'], $fields);
        if ($ownerField === 'Owner') {
            $selected[] = 'Owner_Type';
        }

        return $client->fetchAll(self::CONTRACTS, ['$select' => implode(',', $selected)]);
    }

    private function ownerField(array $fields): ?string
    {
        return match (true) {
            isset($fields['Owner_Key']) => 'Owner_Key',
            isset($fields['Owner']) => 'Owner',
            default => null,
        };
    }

    private function availableFields(array $wanted, array $available): array
    {
        return array_values(array_filter($wanted, fn (string $field): bool => isset($available[$field])));
    }

    private function capabilities(array $counterparty, array $contract): array
    {
        return [
            'tax_details' => isset($counterparty['ИНН'], $counterparty['КПП']),
            'inn_validation' => isset($counterparty['ИННВведенКорректно']),
            'kpp_validation' => isset($counterparty['КППВведенКорректно']),
            'legal_type' => isset($counterparty['ЮридическоеФизическоеЛицо']),
            'contracts' => $this->ownerField($contract) !== null && isset($contract['DeletionMark']),
        ];
    }
}
