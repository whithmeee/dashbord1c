<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeOneCBase;
use Tests\Support\ReadsPayables;
use Tests\TestCase;

class PayablesAccountingTest extends TestCase
{
    use ReadsPayables;
    use RefreshDatabase;

    private const SUPPLIER = 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa';

    private const CONTRACT = 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb';

    private const DEBT_ACCOUNT = '22222222-2222-2222-2222-222222222222';

    private const ADVANCE_ACCOUNT = '33333333-3333-3333-3333-333333333333';

    protected function setUp(): void
    {
        parent::setUp();

        $this->preparePayables();
    }

    public function test_an_advance_in_another_currency_is_not_offset_against_the_debt(): void
    {
        $this->fakeAccounting([
            $this->entry(self::DEBT_ACCOUNT, 'rub', 1000, 0),
            $this->entry(self::ADVANCE_ACCOUNT, 'usd', 0, 400),
        ]);

        $this->payables()
            ->assertOk()
            ->assertJsonPath('configuration', 'accounting')
            ->assertJsonPath('summary.debt', '1000.00')
            ->assertJsonPath('summary.advance', '400.00')
            ->assertJsonPath('summary.due', '1000.00');
    }

    public function test_an_advance_in_the_same_currency_and_contract_is_offset(): void
    {
        $this->fakeAccounting([
            $this->entry(self::DEBT_ACCOUNT, 'rub', 1000, 0),
            $this->entry(self::ADVANCE_ACCOUNT, 'rub', 0, 400),
        ]);

        $this->payables()->assertOk()->assertJsonPath('summary.due', '600.00');
    }

    public function test_the_credit_side_of_the_supplier_accounts_is_read_as_debt(): void
    {
        $this->fakeAccounting([$this->entry(self::DEBT_ACCOUNT, 'rub', 700.5, 0)]);

        $this->payables()->assertOk()->assertJsonPath('summary.debt', '700.50');
    }

    public function test_overpaid_documents_are_netted_inside_the_contract_instead_of_being_dropped(): void
    {
        $this->fakeAccounting([
            $this->entry(self::DEBT_ACCOUNT, 'rub', 1000, 0),
            $this->entry(self::DEBT_ACCOUNT, 'rub', -300, 0),
            $this->entry(self::DEBT_ACCOUNT, 'rub', -200, 0, 'cccccccc-cccc-cccc-cccc-cccccccccccc'),
        ]);

        $this->payables()
            ->assertOk()
            ->assertJsonPath('summary.debt', '700.00')
            ->assertJsonPath('summary.advance', '200.00')
            ->assertJsonPath('summary.due', '700.00');
    }

    private function entry(string $account, string $currency, float $credit, float $debit, string $contract = self::CONTRACT): array
    {
        return [
            'Account_Key' => $account,
            'Организация_Key' => 'dddddddd-dddd-dddd-dddd-dddddddddddd',
            'Валюта_Key' => $currency,
            'ExtDimension1' => self::SUPPLIER, 'ExtDimension1_Type' => 'StandardODATA.Catalog_Контрагенты',
            'ExtDimension2' => $contract, 'ExtDimension2_Type' => 'StandardODATA.Catalog_ДоговорыКонтрагентов',
            'СуммаBalanceDr' => $debit,
            'СуммаBalanceCr' => $credit,
        ];
    }

    private function fakeAccounting(array $entries): void
    {
        Http::fake(fn (Request $request) => match (true) {
            str_contains($request->url(), '$metadata') => Http::response(FakeOneCBase::METADATA),
            str_contains(urldecode($request->url()), 'ChartOfAccounts_') => Http::response(['value' => [
                ['Ref_Key' => self::DEBT_ACCOUNT, 'Code' => '60.01'], ['Ref_Key' => self::ADVANCE_ACCOUNT, 'Code' => '60.02'],
            ]]),
            str_contains(urldecode($request->url()), 'AccountingRegister_') => Http::response(['value' => $entries]),
            default => Http::response(['value' => []]),
        });
    }
}
