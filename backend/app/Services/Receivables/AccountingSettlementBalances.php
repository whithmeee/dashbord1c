<?php

namespace App\Services\Receivables;

use App\Exceptions\OneCRejectedException;
use App\Services\OneCClient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

final class AccountingSettlementBalances
{
    private const ACCOUNTS = 'ChartOfAccounts_Хозрасчетный';

    private const REGISTER = 'AccountingRegister_Хозрасчетный';

    private const PAIRS = [
        '62.01' => ['debt', '62.01'],
        '62.02' => ['advance', '62.01'],
        '62.21' => ['debt', '62.21'],
        '62.22' => ['advance', '62.21'],
        '62.31' => ['debt', '62.31'],
        '62.32' => ['advance', '62.31'],
    ];

    public function read(OneCClient $client, CarbonImmutable $asOf): array
    {
        $accounts = $this->accounts($client);
        $period = $asOf->addDay()->format('Y-m-d\T00:00:00');
        $dimensions = rawurlencode("'Организация,Валюта'");
        $condition = implode(' or ', array_map(fn (string $key): string => "Account_Key eq guid'{$key}'", array_keys($accounts)));
        $accountCondition = rawurlencode("'".str_replace("'", "''", $condition)."'");
        $query = [
            '$select' => 'Account_Key,Организация_Key,Валюта_Key,ExtDimension1,ExtDimension1_Type,ExtDimension2,ExtDimension2_Type,ExtDimension3,ExtDimension3_Type,СуммаBalanceDr,СуммаBalanceCr',
        ];
        $rows = $client->fetchAll(self::REGISTER, $query, (int) config('services.onec.query_max_pages'),
            "/Balance(Period=datetime'{$period}',Dimensions={$dimensions},AccountCondition={$accountCondition})");

        $balances = [];
        foreach ($rows as $row) {
            $balance = $this->balance($row, $accounts);
            if ($balance !== null) {
                $balances[] = $balance;
            }
        }

        return $balances;
    }

    private function accounts(OneCClient $client): array
    {
        $filter = implode(' or ', array_map(fn (string $code): string => "Code eq '{$code}'", array_keys(self::PAIRS)));
        $rows = $client->fetchTop(self::ACCOUNTS, ['$select' => 'Ref_Key,Code', '$filter' => $filter], count(self::PAIRS) + 1);
        $accounts = [];
        foreach ($rows as $row) {
            if (isset(self::PAIRS[$row['Code'] ?? '']) && Str::isUuid($row['Ref_Key'] ?? '')) {
                $accounts[$row['Ref_Key']] = $row['Code'];
            }
        }
        foreach (array_chunk(array_keys(self::PAIRS), 2) as $pair) {
            $present = count(array_intersect($pair, $accounts));
            if ($present === 1 || ($pair[0] === '62.01' && $present !== 2)) {
                throw new OneCRejectedException('В 1С недоступна пара счетов расчётов с покупателями.');
            }
        }

        return $accounts;
    }

    private function balance(array $row, array $accounts): ?array
    {
        $code = $accounts[$row['Account_Key'] ?? ''] ?? null;
        if ($code === null) {
            throw new OneCRejectedException('1С вернула остатки по несопоставленному счёту.');
        }

        [$direction, $pair] = self::PAIRS[$code];
        $field = $direction === 'debt' ? 'СуммаBalanceDr' : 'СуммаBalanceCr';
        $amount = $row[$field] ?? null;
        if (! is_numeric($amount)) {
            throw new OneCRejectedException('1С вернула неполные остатки по счетам расчётов с покупателями.');
        }
        if ($amount <= 0) {
            return null;
        }

        $buyer = $this->dimension($row, 'Catalog_Контрагенты');
        $contract = $this->dimension($row, 'Catalog_ДоговорыКонтрагентов');
        if ($buyer === '' || ! isset($row['Организация_Key']) || ! array_key_exists('Валюта_Key', $row)) {
            throw new OneCRejectedException('1С не предоставила аналитику остатков по счетам расчётов.');
        }

        return [
            'buyer' => $buyer,
            'organization' => $row['Организация_Key'],
            'contract' => $contract,
            'scope' => $pair.':'.$row['Валюта_Key'],
            'debt' => $direction === 'debt' ? (float) $amount : 0,
            'advance' => $direction === 'advance' ? (float) $amount : 0,
        ];
    }

    private function dimension(array $row, string $catalog): string
    {
        foreach (['ExtDimension1', 'ExtDimension2', 'ExtDimension3'] as $field) {
            if (($row[$field.'_Type'] ?? null) === 'StandardODATA.'.$catalog && Str::isUuid($row[$field] ?? '')) {
                return $row[$field];
            }
        }

        return '';
    }
}
