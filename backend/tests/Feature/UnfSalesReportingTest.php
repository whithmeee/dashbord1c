<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeAccountingBase;
use Tests\TestCase;

class UnfSalesReportingTest extends TestCase
{
    use RefreshDatabase;

    public function test_financial_report_uses_the_unf_sale_operation_and_bank_currency(): void
    {
        $company = Company::factory()->create();
        $integration = Integration::factory()->for($company)->create(['config_name' => 'Бухгалтерия']);
        $this->actingAs($company, 'company');
        $this->fakeUnf();

        $this->getJson('/cabinet/finance/sales?integration_id='.$integration->id.'&from=2026-09-01&to=2026-09-30')
            ->assertOk()
            ->assertJsonPath('metrics.sales_documents', 1)
            ->assertJsonPath('money.currency_key', 'rub')
            ->assertJsonPath('total_amount', '150.00')
            ->assertJsonPath('receipts.0.amount', '100.00')
            ->assertJsonPath('payments.0.amount', '25.00');

        Http::assertSent(fn (Request $request): bool => str_contains(urldecode($request->url()), "ВидОперации eq 'ПродажаПокупателю'"));
        Http::assertSent(fn (Request $request): bool => str_contains(urldecode($request->url()), 'ВалютаДенежныхСредств_Key'));
    }

    private function fakeUnf(): void
    {
        $schema = str_replace('ПоступлениеТоваровУслуг', 'РасходнаяНакладная', FakeAccountingBase::METADATA);

        Http::fake(function (Request $request) use ($schema) {
            $url = urldecode($request->url());

            return match (true) {
                str_contains($url, '$metadata') => Http::response($schema),
                str_contains($url, 'Document_РасходнаяНакладная') => Http::response(['value' => [
                    $this->document('sale', 150, 'ВалютаДокумента_Key'),
                ]]),
                str_contains($url, 'Document_ПоступлениеНаСчет') => Http::response(['value' => [
                    $this->document('receipt', 100, 'ВалютаДенежныхСредств_Key'),
                ]]),
                str_contains($url, 'Document_РасходСоСчета') => Http::response(['value' => [
                    $this->document('payment', 25, 'ВалютаДенежныхСредств_Key'),
                ]]),
                str_contains($url, 'Catalog_') => Http::response(['value' => []]),
                default => Http::response('', 404),
            };
        });
    }

    private function document(string $key, int $amount, string $currencyField): array
    {
        return [
            'Ref_Key' => $key,
            'Date' => '2026-09-09T10:00:00',
            'Контрагент_Key' => 'buyer',
            'Организация_Key' => 'org',
            'СуммаДокумента' => $amount,
            $currencyField => 'rub',
            'Posted' => true,
            'DeletionMark' => false,
        ];
    }
}
