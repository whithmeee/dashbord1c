<?php

namespace App\Services\MonthClose;

use App\Services\OneCConfiguration;
use App\Services\OneCCounterpartyReference;

class MonthCloseTurnover
{
    public const CHECK = 'unpaid_sales';

    public const DEFINITION = ['label' => 'Неоплаченные реализации', 'severity' => 'warning'];

    private const COMMON = ['Организация_Key', 'СуммаДокумента'];

    private const DOCUMENT_CURRENCY = 'ВалютаДокумента_Key';

    private const MONEY_CURRENCY = 'ВалютаДенежныхСредств_Key';

    private const EMPTY_REF = '00000000-0000-0000-0000-000000000000';

    public function sources(array $schema, array $published): array
    {
        $profile = OneCConfiguration::detect($schema);
        [$sales, $payments] = match ($profile) {
            OneCConfiguration::Unf => [[
                OneCConfiguration::UNF_SALE => [self::DOCUMENT_CURRENCY, 'ПродажаПокупателю'],
                'Document_АктВыполненныхРабот' => [self::DOCUMENT_CURRENCY, ''],
            ], [
                'Document_ПоступлениеНаСчет' => [self::MONEY_CURRENCY, 'ОтПокупателя'],
                'Document_ПоступлениеВКассу' => [self::MONEY_CURRENCY, 'ОтПокупателя'],
            ]],
            OneCConfiguration::Accounting => [[
                OneCConfiguration::ACCOUNTING_SALE => [self::DOCUMENT_CURRENCY, ''],
            ], [
                'Document_ПоступлениеНаРасчетныйСчет' => [self::DOCUMENT_CURRENCY, 'ОплатаПокупателя'],
                'Document_ПриходныйКассовыйОрдер' => [self::DOCUMENT_CURRENCY, 'ОплатаПокупателя'],
            ]],
            default => [[], []],
        };

        $sales = array_intersect_key($sales, $schema);
        if ($sales === []) {
            return [];
        }

        $sources = [];
        foreach ($sales + $payments as $entity => [$currency, $operation]) {
            $extra = $operation === '' ? [$currency] : [$currency, 'ВидОперации'];
            $fields = [...self::COMMON, ...$extra];
            $available = $schema[$entity] ?? [];
            $counterparty = OneCCounterpartyReference::fields($available);
            if (! isset($published[$entity]) || $counterparty === [] || array_diff($fields, array_keys($available)) !== []) {
                return [];
            }

            $sources[$entity] = [
                'currency' => $currency,
                'operation' => $operation,
                'fields' => [...$fields, ...$counterparty],
                'payment' => isset($payments[$entity]),
            ];
        }

        return $sources;
    }

    public function analyze(array $sources, array $documents): array
    {
        $totals = [];
        foreach ($sources as $entity => $source) {
            $this->accumulate($totals, $documents[$entity], $entity, $source);
        }

        $issues = [];
        $flagged = [];
        $threshold = max(0, (int) round(100 * config('services.onec.month_close_payment_threshold')));
        foreach ($totals as $group) {
            $gap = $group['shipped'] - $group['paid'];
            if ($group['sales'] === [] || $gap <= $threshold) {
                continue;
            }

            foreach ($group['sales'] as $entity => $keys) {
                $flagged[$entity] = ($flagged[$entity] ?? []) + $keys;
            }

            $issues[] = [
                'check' => self::CHECK,
                ...$group['dimensions'],
                'shipped' => $group['shipped'] / 100,
                'paid' => $group['paid'] / 100,
                'difference' => $gap / 100,
            ];
        }
        usort($issues, fn (array $left, array $right): int => $right['difference'] <=> $left['difference']);

        return ['issues' => $issues, 'flagged' => $flagged];
    }

    private function accumulate(array &$totals, array $rows, string $entity, array $source): void
    {
        $seen = [];
        foreach ($rows as $row) {
            $ref = $row['Ref_Key'] ?? '';
            if ($ref === '' || isset($seen[$ref]) || ($row['Posted'] ?? false) !== true
                || ($source['operation'] !== '' && ($row['ВидОперации'] ?? '') !== $source['operation'])
                || ! is_numeric($row['СуммаДокумента'] ?? null)) {
                continue;
            }
            $seen[$ref] = true;

            $dimensions = [
                'organization_key' => (string) ($row['Организация_Key'] ?? ''),
                'counterparty_key' => OneCCounterpartyReference::key($row),
                'currency_key' => (string) ($row[$source['currency']] ?? ''),
            ];
            if (in_array('', $dimensions, true) || in_array(self::EMPTY_REF, $dimensions, true)) {
                continue;
            }

            $key = implode('|', $dimensions);
            $totals[$key] ??= ['dimensions' => $dimensions, 'shipped' => 0, 'paid' => 0, 'sales' => []];
            $column = $source['payment'] ? 'paid' : 'shipped';
            $totals[$key][$column] += (int) round(100 * (float) $row['СуммаДокумента']);
            if (! $source['payment']) {
                $totals[$key]['sales'][$entity][$ref] = true;
            }
        }
    }
}
