<?php

namespace App\Services\MonthClose;

use App\Exceptions\OneCException;
use App\Exceptions\OneCRejectedException;
use App\Services\OneCClient;
use App\Services\OneCConfiguration;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

final class MonthCloseBalances
{
    public const ACCOUNTS_CHECK = 'accounting_balances';

    public const STOCK_CHECK = 'negative_stock';

    private const PLAN = 'ChartOfAccounts_Хозрасчетный';

    private const LEDGER = 'AccountingRegister_Хозрасчетный';

    private const STOCK = 'AccumulationRegister_ЗапасыНаСкладах';

    public function inspect(OneCClient $client, array $schema, CarbonImmutable $month): array
    {
        $mode = OneCConfiguration::detect($schema);
        $period = $month->startOfMonth()->addMonth()->format('Y-m-d\T00:00:00');
        $date = $month->endOfMonth()->toDateString();

        try {
            return match (true) {
                $mode === OneCConfiguration::Accounting && isset($schema[self::PLAN], $schema[self::LEDGER]) => $this->result(self::ACCOUNTS_CHECK, 'Незакрытые счета 26, 90 и 91', $this->accounts($client, $period, $date)),
                $mode === OneCConfiguration::Unf && isset($schema[self::STOCK], $schema['Catalog_Номенклатура'], $schema['Catalog_СтруктурныеЕдиницы']) => $this->result(self::STOCK_CHECK, 'Отрицательные остатки товаров', $this->stock($client, $period, $date)),
                default => [[], []],
            };
        } catch (OneCException) {
            $check = $mode === OneCConfiguration::Unf ? self::STOCK_CHECK : self::ACCOUNTS_CHECK;
            $entity = $mode === OneCConfiguration::Unf ? self::STOCK : self::LEDGER;
            $label = $mode === OneCConfiguration::Unf ? 'Отрицательные остатки товаров' : 'Незакрытые счета 26, 90 и 91';

            return $this->result($check, $label, [
                $this->issue($check, $entity, $label, 'unavailable', $date, '1С не предоставила остатки для проверки. Проверьте публикацию регистра и права чтения.'),
            ], 'warning');
        }
    }

    private function accounts(OneCClient $client, string $period, string $date): array
    {
        $rows = $client->fetchAll(self::PLAN, [
            '$select' => 'Ref_Key,Code',
            '$filter' => "Code eq '26' or Code eq '90' or Code eq '91' or startswith(Code,'26.') or startswith(Code,'90.') or startswith(Code,'91.')",
            '$orderby' => 'Code,Ref_Key',
        ]);
        $accounts = [];
        foreach ($rows as $row) {
            if (Str::isUuid($row['Ref_Key'] ?? '') && preg_match('/^(26|90|91)(?:\.|$)/', $row['Code'] ?? '', $code)) {
                $accounts[$row['Ref_Key']] = $code[1];
            }
        }
        if (array_diff(['26', '90', '91'], $accounts) !== []) {
            throw new OneCRejectedException('В 1С недоступны счета для проверки закрытия.');
        }

        $filter = implode(' or ', array_map(fn (string $key): string => "Account_Key eq guid'{$key}'", array_keys($accounts)));
        $condition = rawurlencode("'".str_replace("'", "''", $filter)."'");
        $dimensions = rawurlencode("'Организация'");
        $balances = $client->fetchAll(self::LEDGER, [
            '$select' => 'Account_Key,Организация_Key,СуммаBalanceDr,СуммаBalanceCr',
            '$orderby' => 'Account_Key,Организация_Key',
        ], (int) config('services.onec.query_max_pages'), "/Balance(Period=datetime'{$period}',Dimensions={$dimensions},AccountCondition={$condition})");

        $groups = [];
        foreach ($balances as $row) {
            $code = $accounts[$row['Account_Key'] ?? ''] ?? null;
            $organization = $row['Организация_Key'] ?? null;
            $debit = $row['СуммаBalanceDr'] ?? null;
            $credit = $row['СуммаBalanceCr'] ?? null;
            if ($code === null || ! is_string($organization) || ! is_numeric($debit) || ! is_numeric($credit)) {
                throw new OneCRejectedException('1С вернула неполную расшифровку сальдо.');
            }
            $groups[$organization][$code] = ($groups[$organization][$code] ?? BigDecimal::zero())->plus((string) $debit)->minus((string) $credit);
        }

        $names = $groups === [] ? [] : $client->catalogNames('Catalog_Организации');
        $issues = [];
        foreach ($groups as $organization => $codes) {
            foreach ($codes as $code => $balance) {
                if ($balance->isZero()) {
                    continue;
                }
                $name = $names[$organization] ?? 'Организация не определена';
                $issues[] = $this->issue(self::ACCOUNTS_CHECK, self::LEDGER, 'Счёт '.$code, $organization.'-'.$code, $date,
                    $name.' · Сальдо '.($balance->isNegative() ? 'по кредиту' : 'по дебету'), $balance->abs()->toFloat());
            }
        }

        return $issues;
    }

    private function stock(OneCClient $client, string $period, string $date): array
    {
        $dimensions = rawurlencode("'Номенклатура,СтруктурнаяЕдиница'");
        $rows = $client->fetchAll(self::STOCK, [
            '$select' => 'Номенклатура_Key,СтруктурнаяЕдиница_Key,КоличествоBalance',
            '$filter' => 'КоличествоBalance lt 0',
            '$orderby' => 'Номенклатура_Key,СтруктурнаяЕдиница_Key',
        ], (int) config('services.onec.query_max_pages'), "/Balance(Period=datetime'{$period}',Dimensions={$dimensions})");

        $issues = [];
        $products = $rows === [] ? [] : $client->catalogNames('Catalog_Номенклатура');
        $warehouses = $rows === [] ? [] : $client->catalogNames('Catalog_СтруктурныеЕдиницы');
        foreach ($rows as $row) {
            $product = $row['Номенклатура_Key'] ?? null;
            $warehouse = $row['СтруктурнаяЕдиница_Key'] ?? null;
            $quantity = $row['КоличествоBalance'] ?? null;
            if (! is_string($product) || ! is_string($warehouse) || ! is_numeric($quantity)) {
                throw new OneCRejectedException('1С вернула неполную расшифровку складских остатков.');
            }
            if ((float) $quantity < 0) {
                $issues[] = $this->issue(self::STOCK_CHECK, self::STOCK, $products[$product] ?? 'Номенклатура не определена', $product.'-'.$warehouse, $date,
                    ($warehouses[$warehouse] ?? 'Склад не определён').' · Остаток: '.str_replace('.', ',', (string) $quantity));
            }
        }

        return $issues;
    }

    private function result(string $check, string $label, array $issues, string $severity = 'critical'): array
    {
        return [[$check => ['label' => $label, 'severity' => $severity]], $issues];
    }

    private function issue(string $check, string $entity, string $label, string $key, string $date, string $message, ?float $amount = null): array
    {
        return [
            'check' => $check,
            'entity' => $entity,
            'entity_label' => $label,
            'ref_key' => $key,
            'number' => null,
            'date' => $date,
            'message' => $message,
            'amount' => $amount,
            'open_url' => null,
        ];
    }
}
