<?php

namespace Tests\Feature;

use App\Models\Integration;
use App\Services\Receivables\ReceivablesSettlements;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ReceivablesSettlementTest extends TestCase
{
    private const SALE = 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa';

    private const ADVANCE = 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb';

    private const BUYER = 'cccccccc-cccc-cccc-cccc-cccccccccccc';

    private const CONTRACT = 'dddddddd-dddd-dddd-dddd-dddddddddddd';

    public function test_accounting_uses_ledger_balances_without_offsetting_another_currency(): void
    {
        Http::fake(function (Request $request) {
            $url = urldecode($request->url());
            if (str_contains($url, 'ChartOfAccounts_')) {
                return Http::response(['value' => [
                    ['Ref_Key' => self::SALE, 'Code' => '62.01'],
                    ['Ref_Key' => self::ADVANCE, 'Code' => '62.02'],
                ]]);
            }

            return Http::response(['value' => [
                $this->balance(self::SALE, 'rub', 138.44, 0),
                $this->balance(self::ADVANCE, 'rub', 0, 100.05),
                $this->balance(self::ADVANCE, 'usd', 0, 70.0),
                $this->balance(self::ADVANCE, 'rub', 0, 90.0, '00000000-0000-0000-0000-000000000000'),
            ]]);
        });

        $this->assertSame(
            ['debt' => 138.44, 'advance' => 260.05, 'due' => 38.39, 'as_of' => '2026-09-30'],
            $this->settlement(),
        );
        Http::assertSent(fn (Request $request): bool => str_contains(urldecode($request->url()), 'AccountCondition=')
            && str_contains(urldecode($request->url()), "Period=datetime'2026-10-01T00:00:00'"));
    }

    public function test_accounting_with_unpublished_balances_leaves_amounts_unknown(): void
    {
        Http::fake(['*' => Http::response('', 404)]);

        $this->assertNull($this->settlement());
    }

    private function settlement(): ?array
    {
        $integration = new Integration(['odata_url' => 'https://fresh.test/odata/standard.odata', 'login' => 'test', 'password' => 'test']);
        $report = [
            'debt' => ['positions' => [self::BUYER => ['counterparty_key' => self::BUYER]]],
            'debtors' => [],
            'issues' => [],
        ];

        return app(ReceivablesSettlements::class)->enrich($integration, '2026-09', $report)['debt']['positions'][self::BUYER]['settlement'];
    }

    private function balance(string $account, string $currency, float $debt, float $advance, string $contract = self::CONTRACT): array
    {
        return [
            'Account_Key' => $account,
            'Организация_Key' => 'org',
            'Валюта_Key' => $currency,
            'ExtDimension1' => self::BUYER,
            'ExtDimension1_Type' => 'StandardODATA.Catalog_Контрагенты',
            'ExtDimension2' => $contract,
            'ExtDimension2_Type' => 'StandardODATA.Catalog_ДоговорыКонтрагентов',
            'СуммаBalanceDr' => $debt,
            'СуммаBalanceCr' => $advance,
        ];
    }
}
