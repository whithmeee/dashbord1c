<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeAccountingBase;
use Tests\TestCase;

class UnpaidReceivablesAutomationTest extends TestCase
{
    use RefreshDatabase;

    public function test_unpaid_rule_finds_prior_debt_above_the_threshold_and_can_assign_the_owner(): void
    {
        $this->travelTo(now()->parse('2026-11-13 05:30:00 UTC'));
        $company = Company::factory()->create();
        $integration = Integration::factory()->for($company)->create();
        $this->actingAs($company, 'company');
        $metadata = str_replace('ПоступлениеТоваровУслуг', 'РасходнаяНакладная', FakeAccountingBase::METADATA);
        $metadata = str_replace(
            '<EntityContainer Name="Container">',
            '<EntityType Name="AccumulationRegister_РасчетыСПокупателями"/>'
            .'<EntityContainer Name="Container"><EntitySet Name="AccumulationRegister_РасчетыСПокупателями" EntityType="StandardODATA.AccumulationRegister_РасчетыСПокупателями"/>',
            $metadata,
        );
        $balance = fn (string $key, int $amount): array => [
            'Контрагент_Key' => $key, 'Организация_Key' => 'org', 'СуммаРегBalance' => $amount,
        ];
        $payment = fn (string $key, int $amount): array => [
            'Контрагент_Key' => $key, 'СуммаРегReceipt' => 0, 'СуммаРегExpense' => $amount,
        ];
        Http::fake(function (Request $request) use ($metadata, $balance, $payment) {
            $url = urldecode($request->url());

            return match (true) {
                str_contains($url, '$metadata') => Http::response($metadata),
                str_contains($url, "Turnovers(StartPeriod=datetime'2026-11-01T00:00:00',EndPeriod=datetime'2026-11-13T11:30:00'") => Http::response(['value' => [$payment('paid', 1)]]),
                str_contains($url, "Balance(Period=datetime'2026-11-13T11:30:01'") => Http::response(['value' => [$balance('old', 150000), $balance('exact', 100000), $balance('paid', 300000)]]),
                default => Http::response([], 400),
            };
        });

        $id = $this->postJson('/api/automation/rules', [
            'kind' => 'receivables_unpaid', 'integration_id' => $integration->id, 'employee_id' => null,
            'minimum_amount' => 100000, 'time' => '09:00', 'weekdays' => true, 'timezone' => 'Asia/Omsk',
        ])->assertCreated()->assertJsonPath('assign_to_owner', true)->json('id');
        $rule = "/api/automation/rules/{$id}";
        $this->postJson($rule.'/preview')->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('items.0.counterparty_key', 'old')
            ->assertJsonPath('items.0.amount', 150000);
        $this->patchJson($rule, ['enabled' => true])->assertOk();
        $this->postJson($rule.'/run')->assertAccepted();
        $this->artisan('queue:work database --queue=automations --once')->assertSuccessful();

        $this->getJson('/api/automation?kind=receivables')->assertOk()
            ->assertJsonPath('rules.0.kind', 'receivables_unpaid')
            ->assertJsonPath('tasks.data.0.amount', 150000);
    }
}
