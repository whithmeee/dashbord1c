<?php

namespace App\Services\Documents;

use App\Exceptions\DocumentException;
use App\Services\OneCClient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

final class BankStatementOneC
{
    private const ACCOUNT = 'Catalog_БанковскиеСчета';

    private const PARTY = 'Catalog_Контрагенты';

    private const EMPTY_REF = '00000000-0000-0000-0000-000000000000';

    public function __construct(private readonly CatalogLookup $catalog, private readonly DocumentContractMatcher $contracts) {}

    public function account(OneCClient $client, string $number, array $schema): array
    {
        $fields = $schema[self::ACCOUNT] ?? [];
        $ownerField = isset($fields['Owner_Key']) ? 'Owner_Key' : 'Owner';
        if (! isset($fields[$ownerField], $fields['Ref_Key'], $fields['НомерСчета'], $fields['ВалютаДенежныхСредств_Key'])) {
            throw new DocumentException('В 1С не опубликован справочник расчётных счетов.');
        }

        $rubles = $this->catalog->rows($client, 'Catalog_Валюты', "Code eq '643'", select: 'Ref_Key');
        if (count($rubles) !== 1) {
            throw new DocumentException('В 1С не удалось однозначно определить валюту RUB.');
        }

        $select = array_keys(array_intersect_key($fields, array_flip(['Ref_Key', $ownerField, 'ВалютаДенежныхСредств_Key', 'СчетБанк_Key'])));
        $filter = 'НомерСчета eq '.$this->catalog->literal($number);
        foreach (['DeletionMark', 'Недействителен'] as $field) {
            if (isset($fields[$field])) {
                $filter .= " and {$field} eq false";
            }
        }
        $accounts = $client->fetchTop(self::ACCOUNT, ['$select' => implode(',', $select), '$filter' => $filter], 10);
        $matches = [];
        foreach ($accounts as $account) {
            $owner = $account[$ownerField] ?? '';
            if (! Str::isUuid($owner) || ! Str::isUuid($account['Ref_Key'] ?? '') || $owner === self::EMPTY_REF) {
                continue;
            }

            $organization = $this->catalog->rows($client, 'Catalog_Организации', "Ref_Key eq guid'{$owner}'", select: 'Ref_Key,Description,ИНН');
            if (count($organization) === 1 && ($account['ВалютаДенежныхСредств_Key'] ?? '') === $rubles[0]['Ref_Key']) {
                $matches[] = [
                    'key' => $account['Ref_Key'],
                    'organization' => $owner,
                    'organization_name' => $organization[0]['Description'] ?? '',
                    'organization_inn' => $organization[0]['ИНН'] ?? '',
                    'currency' => $rubles[0]['Ref_Key'],
                    'accounting_account' => ($account['СчетБанк_Key'] ?? self::EMPTY_REF) === self::EMPTY_REF ? null : $account['СчетБанк_Key'],
                ];
            }
        }

        if (count($matches) !== 1) {
            throw new DocumentException('В 1С не найден один действующий рублёвый расчётный счёт организации с таким номером.');
        }

        return $matches[0];
    }

    public function parties(OneCClient $client, array $inns): array
    {
        if ($inns === []) {
            return [];
        }

        $queries = array_map(fn (array $group): array => [
            '$select' => 'Ref_Key,Description,ИНН',
            '$filter' => 'DeletionMark eq false and ('.implode(' or ', array_map(
                fn (string $inn): string => 'ИНН eq '.$this->catalog->literal($inn), $group,
            )).')',
        ], array_chunk(array_values(array_unique($inns)), 20));
        $groups = $client->fetchWindows(self::PARTY, $queries, 4, 3);

        $matches = [];
        foreach (array_merge(...$groups) as $row) {
            if (Str::isUuid($row['Ref_Key'] ?? '') && isset($row['ИНН'])) {
                $matches[$row['ИНН']][] = ['key' => $row['Ref_Key'], 'name' => $row['Description'] ?? ''];
            }
        }

        return $matches;
    }

    public function contract(OneCClient $client, array $account, array $row, string $party, ?string $chosen): array
    {
        $resolved = $this->contracts->resolve($client, [
            'buyer' => ['ref_key' => $account['organization']],
            'counterparty' => ['ref_key' => $party, 'inn' => $row['inn'], 'name' => $row['counterparty'], 'kpp' => ''],
            'contract' => ['chosen_key' => $chosen],
        ]);
        if ($resolved['counterparty']['ref_key'] !== $party) {
            throw new DocumentException('Выбранный договор относится к другому контрагенту.');
        }

        $contract = $resolved['contract'];
        if (! empty($contract['ref_key']) && ($contract['currency_key'] ?? $account['currency']) !== $account['currency']) {
            throw new DocumentException('Договор указан в другой валюте. Выберите рублёвый договор в 1С.');
        }

        return $contract;
    }

    public function existing(OneCClient $client, array $settings, string $account, string $first, string $last): array
    {
        $end = CarbonImmutable::parse($last)->addDay()->toDateString();
        $field = $settings['account'];
        $filter = "DeletionMark eq false and {$field} eq guid'{$account}' and Date ge datetime'{$first}T00:00:00' and Date lt datetime'{$end}T00:00:00'";
        $rows = $client->fetchAll($settings['entity'], [
            '$select' => 'Ref_Key,Date,СуммаДокумента,НомерВходящегоДокумента',
            '$filter' => $filter,
        ], 20, pageSize: 250);

        $matches = [];
        foreach ($rows as $item) {
            if (isset($item['Date'], $item['СуммаДокумента'])) {
                $number = self::number((string) ($item['НомерВходящегоДокумента'] ?? ''));
                $matches[substr($item['Date'], 0, 10).'|'.(int) round((float) $item['СуммаДокумента'] * 100)][$number] = true;
            }
        }

        return $matches;
    }

    public static function possibleDuplicate(array $existing, array $row): bool
    {
        $numbers = $existing[$row['date'].'|'.$row['amount_minor']] ?? [];

        return isset($numbers['']) || isset($numbers[self::number($row['number'])]);
    }

    private static function number(string $value): string
    {
        return ltrim(mb_strtolower(trim($value)), '0');
    }
}
