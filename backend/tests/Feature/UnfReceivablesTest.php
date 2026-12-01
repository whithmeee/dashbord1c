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
        $buyer = 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa';
        $recorder = 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb';

        $metadata = str_replace('ПоступлениеТоваровУслуг', 'РасходнаяНакладная', FakeAccountingBase::METADATA);
        $metadata = str_replace(
            '<EntityContainer Name="Container">',
            '<EntityType Name="AccumulationRegister_РасчетыСПокупателями"><Property Name="Recorder" Type="Edm.String"/></EntityType>'
            .'<EntityContainer Name="Container"><EntitySet Name="AccumulationRegister_РасчетыСПокупателями" EntityType="StandardODATA.AccumulationRegister_РасчетыСПокупателями"/>',
            $metadata,
        );
        $records = 'AccumulationRegister_РасчетыСПокупателями_RecordType';
        $fields = ['Period', 'RecordType', 'ТипРасчетов', 'Контрагент_Key', 'СуммаРег', 'Recorder', 'Recorder_Type', 'Active'];
        $properties = implode('', array_map(fn (string $field): string => "<Property Name=\"{$field}\" Type=\"Edm.String\"/>", $fields));
        $metadata = str_replace('<EntityContainer Name="Container">', "<EntityType Name=\"{$records}\">{$properties}</EntityType>"
            ."<EntityContainer Name=\"Container\"><EntitySet Name=\"{$records}\" EntityType=\"StandardODATA.{$records}\"/>", $metadata);
        Http::fake(function (Request $request) use ($metadata, $buyer, $records, $recorder) {
            $url = urldecode($request->url());

            return match (true) {
                str_contains($url, '$metadata') => Http::response($metadata),
                str_contains($url, '/Turnovers(') => Http::response(['value' => [[
                    'Контрагент_Key' => $buyer,
                    'СуммаРегReceipt' => 100,
                    'СуммаРегExpense' => 80,
                ]]]),
                str_contains($url, '/Balance(') => Http::response(['value' => [
                    ['Контрагент_Key' => $buyer, 'Организация_Key' => 'org', 'СуммаРегBalance' => 170],
                    ['Контрагент_Key' => $buyer, 'Организация_Key' => 'other-org', 'СуммаРегBalance' => -10],
                    ['Контрагент_Key' => 'prior-buyer', 'Организация_Key' => 'org', 'СуммаРегBalance' => 30],
                ]]),
                str_contains($url, $records) && str_contains($url, "Контрагент_Key eq guid'{$buyer}'") => Http::response(['value' => [
                    ['RecordType' => 'Receipt', 'СуммаРег' => 100, 'Period' => '2026-09-10T12:00:00', 'Recorder' => $recorder, 'Recorder_Type' => 'StandardODATA.Document_РасходнаяНакладная'],
                    ['RecordType' => 'Expense', 'СуммаРег' => 80, 'Period' => '2026-09-15T12:00:00'],
                ]]),
                default => Http::response('', 404),
            };
        });

        $query = '?integration_id='.$integration->id.'&month=2026-09';
        $snapshot = $this->getJson('/api/receivables'.$query)
            ->assertOk()
            ->assertJsonPath('basis', 'settlements')
            ->assertJsonPath('shipped', 100)
            ->assertJsonPath('paid', 80)
            ->assertJsonPath('outstanding', 200)
            ->assertJsonPath('debtors_total', 2)
            ->json('snapshot_id');

        $query .= '&snapshot_id='.$snapshot;
        $this->getJson('/api/receivables/debt'.$query)
            ->assertOk()
            ->assertJsonPath('outstanding', 200)
            ->assertJsonPath('total', 2)
            ->assertJsonPath('items.0.outstanding', 170)
            ->assertJsonPath('items.0.opening', 140)
            ->assertJsonPath('items.0.excluded_negative', 10)
            ->assertJsonPath('items.1.opening', 30);
        $documents = $this->getJson('/api/receivables/debt/'.$buyer.'/documents'.$query)
            ->assertOk()
            ->assertJsonPath('state', 'available')
            ->assertJsonPath('total', 2)
            ->assertJsonPath('items.0.amount', 80)
            ->assertJsonPath('items.1.amount', 100);
        $this->assertStringContainsString('РасходнаяНакладная', urldecode((string) $documents->json('items.1.open_url')));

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
