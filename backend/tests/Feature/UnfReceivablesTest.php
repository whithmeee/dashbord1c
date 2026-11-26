<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeAccountingBase;
use Tests\TestCase;

class UnfReceivablesTest extends TestCase
{
    use RefreshDatabase;

    public function test_unf_uses_the_closing_balance_instead_of_subtracting_monthly_payments_from_sales(): void
    {
        $company = Company::factory()->create();
        $integration = Integration::factory()->for($company)->create();
        $this->actingAs($company, 'company');

        $metadata = str_replace('ПоступлениеТоваровУслуг', 'РасходнаяНакладная', FakeAccountingBase::METADATA);
        $metadata = str_replace(
            '<EntityContainer Name="Container">',
            '<EntityType Name="AccumulationRegister_РасчетыСПокупателями"><Property Name="Recorder" Type="Edm.String"/></EntityType>'
            .'<EntityContainer Name="Container"><EntitySet Name="AccumulationRegister_РасчетыСПокупателями" EntityType="StandardODATA.AccumulationRegister_РасчетыСПокупателями"/>',
            $metadata,
        );
        Http::fake(function (Request $request) use ($metadata) {
            $url = urldecode($request->url());

            return match (true) {
                str_contains($url, '$metadata') => Http::response($metadata),
                str_contains($url, '/Turnovers(') => Http::response(['value' => [[
                    'Контрагент_Key' => 'buyer',
                    'СуммаРегReceipt' => 100,
                    'СуммаРегExpense' => 80,
                ]]]),
                str_contains($url, '/Balance(') => Http::response(['value' => [
                    ['Контрагент_Key' => 'buyer', 'Организация_Key' => 'org', 'СуммаРегBalance' => 170],
                    ['Контрагент_Key' => 'prior-buyer', 'Организация_Key' => 'org', 'СуммаРегBalance' => 30],
                ]]),
                default => Http::response('', 404),
            };
        });

        $this->getJson('/api/receivables?integration_id='.$integration->id.'&month=2026-09')
            ->assertOk()
            ->assertJsonPath('basis', 'settlements')
            ->assertJsonPath('shipped', 100)
            ->assertJsonPath('paid', 80)
            ->assertJsonPath('outstanding', 200)
            ->assertJsonPath('debtors_total', 2);

        Http::assertSent(fn (Request $request): bool => str_contains(
            urldecode($request->url()),
            "Turnovers(StartPeriod=datetime'2026-09-01T00:00:00',EndPeriod=datetime'2026-09-30T23:59:59'",
        ));
        Http::assertSent(fn (Request $request): bool => str_contains(
            urldecode($request->url()),
            "Balance(Period=datetime'2026-10-01T00:00:00',Dimensions='Организация,Контрагент'",
        ));
    }
}
