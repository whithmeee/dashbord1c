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

    private const BUYER_PAIRS = [
        '62.01' => ['debt', '62.01'],
        '62.02' => ['advance', '62.01'],
        '62.21' => ['debt', '62.21'],
        '62.22' => ['advance', '62.21'],
        '62.31' => ['debt', '62.31'],
        '62.32' => ['advance', '62.31'],
    ];

    private const SUPPLIER_PAIRS = [
        '60.01' => ['debt', '60.01'],
        '60.02' => ['advance', '60.01'],
        '60.21' => ['debt', '60.21'],
        '60.22' => ['advance', '60.21'],
        '60.31' => ['debt', '60.31'],
        '60.32' => ['advance', '60.31'],
    ];

    public function read(OneCClient $client, CarbonImmutable $asOf, bool $suppliers = false, bool $documents = false): array
    {
        $pairs = $suppliers ? self::SUPPLIER_PAIRS : self::BUYER_PAIRS;
        $accounts = $this->accounts($client, $pairs);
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
            $balance = $this->balance($row, $accounts, $pairs, $suppliers, $documents);
            if ($balance !== null) {
                $balances[] = $balance;
            }
        }

        return $suppliers ? $this->netted($balances, $documents) : $balances;
    }

    private function netted(array $balances, bool $documents): array
    {
        $groups = [];
        foreach ($balances as $balance) {
            $key = implode('|', [$balance['counterparty'], $balance['organization'], $balance['contract'], $balance['scope'], $documents ? ($balance['document'] ?? '') : '']);
            $groups[$key] ??= ['debt' => 0, 'advance' => 0] + $balance;
            $groups[$key]['debt'] += $balance['debt'];
            $groups[$key]['advance'] += $balance['advance'];
        }

        $netted = [];
        foreach ($groups as $group) {
            $debt = round(max(0, $group['debt']) + max(0, -$group['advance']), 2);
            $advance = round(max(0, $group['advance']) + max(0, -$group['debt']), 2);
            if ($debt > 0 || $advance > 0) {
                $netted[] = [...$group, 'debt' => $debt, 'advance' => $advance];
            }
        }

        return $netted;
    }

    private function accounts(OneCClient $client, array $pairs): array
    {
        $filter = implode(' or ', array_map(fn (string $code): string => "Code eq '{$code}'", array_keys($pairs)));
        $rows = $client->fetchTop(self::ACCOUNTS, ['$select' => 'Ref_Key,Code', '$filter' => $filter], count($pairs) + 1);
        $accounts = [];
        foreach ($rows as $row) {
            if (isset($pairs[$row['Code'] ?? '']) && Str::isUuid($row['Ref_Key'] ?? '')) {
                $accounts[$row['Ref_Key']] = $row['Code'];
            }
        }
        $main = array_key_first($pairs);
        foreach (array_chunk(array_keys($pairs), 2) as $pair) {
            $present = count(array_intersect($pair, $accounts));
            if ($present === 1 || ($pair[0] === $main && $present !== 2)) {
                throw new OneCRejectedException('В 1С недоступна пара счетов взаиморасчётов.');
            }
        }

        return $accounts;
    }

    private function balance(array $row, array $accounts, array $pairs, bool $suppliers, bool $documents): ?array
    {
        $code = $accounts[$row['Account_Key'] ?? ''] ?? null;
        if ($code === null) {
            throw new OneCRejectedException('1С вернула остатки по несопоставленному счёту.');
        }

        [$direction, $pair] = $pairs[$code];
        $debit = ($direction === 'debt') !== $suppliers;
        $field = $debit ? 'СуммаBalanceDr' : 'СуммаBalanceCr';
        $amount = $row[$field] ?? null;
        if (! is_numeric($amount)) {
            throw new OneCRejectedException('1С вернула неполные остатки по счетам взаиморасчётов.');
        }
        if ($suppliers) {
            $opposite = $row[$debit ? 'СуммаBalanceCr' : 'СуммаBalanceDr'] ?? 0;
            $amount -= is_numeric($opposite) ? $opposite : 0;
        }
        if ($amount == 0 || ($amount < 0 && ! $suppliers)) {
            return null;
        }

        $counterparty = $this->dimension($row, 'Catalog_Контрагенты');
        $contract = $this->dimension($row, 'Catalog_ДоговорыКонтрагентов');
        if ($amount < 0 && $counterparty === '') {
            return null;
        }
        if ($counterparty === '' || ! isset($row['Организация_Key']) || ! array_key_exists('Валюта_Key', $row)) {
            throw new OneCRejectedException('1С не предоставила аналитику остатков по счетам расчётов.');
        }

        return [
            'counterparty' => $counterparty,
            'organization' => $row['Организация_Key'],
            'contract' => $contract,
            'scope' => $pair.':'.$row['Валюта_Key'],
            ...($documents ? ['document' => $row['ExtDimension3'] ?? null, 'document_type' => $row['ExtDimension3_Type'] ?? null] : []),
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
