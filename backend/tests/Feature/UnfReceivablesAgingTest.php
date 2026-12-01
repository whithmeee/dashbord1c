<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Employee;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeAccountingBase;
use Tests\TestCase;

class UnfReceivablesAgingTest extends TestCase
{
    use RefreshDatabase;

    private function fakeUnf(): void
    {
        $metadata = str_replace('ПоступлениеТоваровУслуг', 'РасходнаяНакладная', FakeAccountingBase::METADATA);
        $metadata = str_replace(
            '<EntityContainer Name="Container">',
            '<EntityType Name="AccumulationRegister_РасчетыСПокупателями"><Property Name="Recorder" Type="Edm.String"/></EntityType>'
            .'<EntityContainer Name="Container"><EntitySet Name="AccumulationRegister_РасчетыСПокупателями" EntityType="StandardODATA.AccumulationRegister_РасчетыСПокупателями"/>',
            $metadata,
        );
        $record = fn (string $period, string $type, int $amount): array => [
            'Period' => $period, 'RecordType' => $type, 'Контрагент_Key' => 'buyer', 'СуммаРег' => $amount,
        ];

        Http::fake(function (Request $request) use ($metadata, $record) {
            $url = urldecode($request->url());

            return match (true) {
                str_contains($url, '$metadata') => Http::response($metadata),
                str_contains($url, '/Turnovers(') => Http::response(['value' => []]),
                str_contains($url, 'Организация,Контрагент,Договор,ТипРасчетов') => Http::response(['value' => [
                    $this->balance('buyer', 'org', 'contract', 'Долг', 900),
                    $this->balance('buyer', 'org', 'contract', 'Аванс', -901),
                    $this->balance('prior-buyer', 'org', 'one', 'Долг', 30),
                    $this->balance('prior-buyer', 'org', 'two', 'Аванс', -100),
                    $this->balance('prior-buyer', 'other-org', 'one', 'Аванс', -100),
                ]]),
                str_contains($url, '/Balance(') => Http::response(['value' => [
                    ['Контрагент_Key' => 'buyer', 'Организация_Key' => 'org', 'СуммаРегBalance' => 170],
                    ['Контрагент_Key' => 'prior-buyer', 'Организация_Key' => 'org', 'СуммаРегBalance' => 30],
                ]]),
                str_contains($url, "Period ge datetime'2026-05-01") => Http::response(['value' => [$record('2026-05-15T10:00:00', 'Receipt', 1000)]]),
                str_contains($url, "Period ge datetime'2026-07-01") => Http::response(['value' => [$record('2026-07-10T10:00:00', 'Expense', 400)]]),
                str_contains($url, "Period ge datetime'2026-09-01") => Http::response(['value' => [$record('2026-09-20T10:00:00', 'Receipt', 300)]]),
                str_contains($url, 'RecordType') => Http::response(['value' => []]),
                default => Http::response('', 404),
            };
        });
    }

    private function balance(string $buyer, string $organization, string $contract, string $type, int $amount): array
    {
        return [
            'Контрагент_Key' => $buyer, 'Организация_Key' => $organization,
            'Договор_Key' => $contract, 'ТипРасчетов' => $type, 'СуммаРегBalance' => $amount,
        ];
    }

    public function test_unf_ages_the_debt_from_the_settlements_register_including_the_opening_balance(): void
    {
        $company = Company::factory()->create();
        $integration = Integration::factory()->for($company)->create();
        $this->actingAs($company, 'company');
        $this->fakeUnf();

        $this->getJson('/api/receivables?integration_id='.$integration->id.'&month=2026-09')->assertOk()
            ->assertJsonPath('aging.complete', true)
            ->assertJsonPath('aging.total', 1100)
            ->assertJsonPath('aging.debtors', 2)
            ->assertJsonPath('aging.buckets.0.amount', 300)
            ->assertJsonPath('aging.buckets.3.amount', 800);

        $url = '/api/receivables/checks/long_overdue?integration_id='.$integration->id.'&month=2026-09';
        $this->getJson($url)->assertOk()
            ->assertJsonPath('items.0.settlement', ['debt' => 900, 'advance' => 901, 'due' => 0, 'as_of' => '2026-09-30'])
            ->assertJsonPath('items.1.settlement', ['debt' => 30, 'advance' => 200, 'due' => 30, 'as_of' => '2026-09-30']);
    }

    public function test_automation_preview_reads_unf_debt_including_the_opening_balance(): void
    {
        $this->travelTo(now()->parse('2026-09-30 09:00:00 UTC'));
        $company = Company::factory()->create();
        $integration = Integration::factory()->for($company)->create();
        $assignee = Employee::factory()->for($company)->create();
        $this->actingAs($company, 'company');
        $this->fakeUnf();

        $rule = $this->postJson('/api/automation/rules', [
            'integration_id' => $integration->id,
            'employee_id' => $assignee->id,
            'minimum_amount' => 170,
            'age' => 90,
            'time' => '09:00',
            'weekdays' => true,
            'timezone' => 'UTC',
        ])->assertCreated()->json('id');

        $this->postJson("/api/automation/rules/{$rule}/preview")->assertOk()
            ->assertJsonPath('complete', true)
            ->assertJsonPath('total', 1)
            ->assertJsonPath('items.0.counterparty_key', 'buyer')
            ->assertJsonPath('items.0.amount', 770);
    }
}
