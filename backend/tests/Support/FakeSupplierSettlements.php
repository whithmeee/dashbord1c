<?php

namespace Tests\Support;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

final class FakeSupplierSettlements
{
    public const ORGANIZATION = 'dddddddd-dddd-dddd-dddd-dddddddddddd';

    public const SECOND_ORGANIZATION = 'dddddddd-dddd-dddd-dddd-eeeeeeeeeeee';

    public const SUPPLIER = 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa';

    public const CONTRACT = 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb';

    public const OTHER_CONTRACT = 'bbbbbbbb-bbbb-bbbb-bbbb-cccccccccccc';

    public const RECEIPT = 'Document_ПриходнаяНакладная';

    public const REGISTER = 'AccumulationRegister_РасчетыСПоставщиками';

    public const INVOICES = 'Document_СчетНаОплатуПоставщика';

    public const LINES = 'Document_СчетНаОплатуПоставщика_ПлатежныйКалендарь';

    public static function metadata(bool $dueDates = true, bool $calendar = false): string
    {
        $receipt = ['Date' => 'Edm.DateTime', 'Number' => 'Edm.String', 'СуммаДокумента' => 'Edm.Double', 'ВалютаДокумента_Key' => 'Edm.Guid']
            + ($dueDates ? ['ОплатитьДо' => 'Edm.DateTime'] : [])
            + ($calendar ? ['Заказ' => 'Edm.String', 'ДокументОснование' => 'Edm.String'] : []);
        $calendarEntities = $calendar ? [
            self::INVOICES => ['ДокументОснование_Key' => 'Edm.Guid', 'СуммаДокумента' => 'Edm.Double'],
            self::LINES => ['ДатаОплаты' => 'Edm.DateTime', 'СуммаОплаты' => 'Edm.Double'],
        ] : [];

        return DocumentMetadata::append(str_replace('РеализацияТоваровУслуг', 'РасходнаяНакладная', FakeOneCBase::METADATA), $calendarEntities + [
            self::REGISTER => ['Recorder' => 'Edm.String'],
            'Catalog_Контрагенты' => ['Description' => 'Edm.String'],
            'Catalog_Организации' => ['Description' => 'Edm.String'],
            'Catalog_ДоговорыКонтрагентов' => ['Description' => 'Edm.String'],
            'Catalog_Валюты' => ['Code' => 'Edm.String'],
            self::RECEIPT => $receipt,
        ]);
    }

    public static function balance(string $type, float $amount, string $contract = self::CONTRACT, string $organization = self::ORGANIZATION, string $supplier = self::SUPPLIER): array
    {
        return [
            'Контрагент_Key' => $supplier,
            'Организация_Key' => $organization,
            'Договор_Key' => $contract,
            'ТипРасчетов' => $type,
            'СуммаРегBalance' => $type === 'Аванс' ? -$amount : $amount,
        ];
    }

    public static function document(string $reference, float $amount, string $contract = self::CONTRACT, string $organization = self::ORGANIZATION, string $supplier = self::SUPPLIER): array
    {
        return self::balance('Долг', $amount, $contract, $organization, $supplier)
            + ['Документ' => $reference, 'Документ_Type' => 'StandardODATA.'.self::RECEIPT];
    }

    public static function header(string $reference, string $number, string $date, ?string $due = null, ?float $amount = null, ?string $currency = null, ?string $order = null, ?string $base = null): array
    {
        return array_filter([
            'Ref_Key' => $reference,
            'Number' => $number,
            'Date' => $date.'T10:00:00',
            'ОплатитьДо' => $due === null ? null : $due.'T00:00:00',
            'СуммаДокумента' => $amount,
            'ВалютаДокумента_Key' => $currency,
            'Заказ' => $order,
            'ДокументОснование' => $base,
        ], fn (mixed $value): bool => $value !== null);
    }

    /**
     * @param  array{balances: list<array>, documents?: list<array>|null, headers?: list<array>|null, suppliers?: array<string, string>, organizations?: array<string, string>, contracts?: array<string, string>, currencies?: list<array>, metadata?: string}  $scenario
     */
    public static function fake(array $scenario): void
    {
        $metadata = $scenario['metadata'] ?? self::metadata();
        Http::fake(function (Request $request) use ($scenario, $metadata) {
            $url = urldecode($request->url());

            return match (true) {
                str_contains($url, '$metadata') => Http::response($metadata),
                str_contains($url, "ТипРасчетов,Документ'") => ($scenario['documents'] ?? null) === null
                    ? Http::response('timeout', 504)
                    : Http::response(['value' => $scenario['documents']]),
                str_contains($url, self::REGISTER.'/Balance(') => Http::response(['value' => $scenario['balances']]),
                str_contains($url, self::LINES) => Http::response(['value' => $scenario['lines'] ?? []]),
                str_contains($url, self::INVOICES) => Http::response(['value' => $scenario['invoices'] ?? []]),
                str_contains($url, self::RECEIPT) => array_key_exists('headers', $scenario) && $scenario['headers'] === null
                    ? Http::response('timeout', 504)
                    : Http::response(['value' => $scenario['headers'] ?? []]),
                str_contains($url, 'Catalog_Контрагенты') => self::catalog($scenario['suppliers'] ?? []),
                str_contains($url, 'Catalog_Организации') => self::catalog($scenario['organizations'] ?? []),
                str_contains($url, 'Catalog_ДоговорыКонтрагентов') => self::catalog($scenario['contracts'] ?? []),
                str_contains($url, 'Catalog_Валюты') => Http::response(['value' => $scenario['currencies'] ?? []]),
                default => Http::response(['value' => []]),
            };
        });
    }

    private static function catalog(array $names): mixed
    {
        return Http::response(['value' => array_map(
            fn (string $key, string $name): array => ['Ref_Key' => $key, 'Description' => $name],
            array_keys($names),
            array_values($names),
        )]);
    }
}
