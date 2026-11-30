<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FakeAccountingBase;
use Tests\TestCase;

class MonthCloseAutomationTest extends TestCase
{
    use RefreshDatabase;

    public static function configurations(): array
    {
        return [
            'accounting' => ['https://accounting.test/odata/standard.odata', false],
            'unf' => ['https://unf.test/odata/standard.odata', true],
            'fresh accounting' => ['https://fresh.test/a/ea/100/odata/standard.odata', false],
            'fresh unf' => ['https://fresh.test/a/ea/200/odata/standard.odata', true],
        ];
    }

    #[DataProvider('configurations')]
    public function test_the_owner_gets_one_task_at_the_start_of_the_closing_window(string $url, bool $unf): void
    {
        $this->travelTo(now()->parse('2026-12-02 06:00:00 UTC'));
        $company = Company::factory()->create();
        $integration = Integration::factory()->for($company)->create(['odata_url' => $url]);
        $this->actingAs($company, 'company');
        $critical = true;
        $metadata = $unf
            ? str_replace('ПоступлениеТоваровУслуг', 'ПриходнаяНакладная', FakeAccountingBase::METADATA)
            : FakeAccountingBase::METADATA;
        Http::fake(function (Request $request) use (&$critical, $metadata) {
            $url = urldecode($request->url());

            return match (true) {
                str_contains($url, '$metadata') => Http::response($metadata),
                str_contains($url, "Date ge datetime'2026-11-01T00:00:00'") => Http::response(['value' => [
                    ['Ref_Key' => 'one', 'Number' => '01', 'Posted' => ! $critical, 'СуммаДокумента' => 0],
                    ['Ref_Key' => 'two', 'Number' => '02', 'Posted' => ! $critical, 'СуммаДокумента' => 0],
                    ['Ref_Key' => 'warning', 'Number' => '03', 'Posted' => true, 'СуммаДокумента' => 0],
                ]]),
                default => Http::response([], 400),
            };
        });

        $id = $this->postJson('/api/automation/rules', [
            'kind' => 'month_close', 'integration_id' => $integration->id, 'employee_id' => null,
            'closing_day' => 5, 'time' => '09:00', 'weekdays' => false, 'timezone' => 'Asia/Omsk',
        ])->assertCreated()->assertJsonPath('assign_to_owner', true)->json('id');
        $rule = "/api/automation/rules/{$id}";
        $link = "/?section=month-close&integration_id={$integration->id}&month=2026-11&check=unposted";
        $this->postJson($rule.'/preview')->assertOk()
            ->assertJsonPath('starts_on', '2026-12-03')->assertJsonPath('closing_on', '2026-12-05')
            ->assertJsonPath('total', 1)->assertJsonPath('items.0.related_links', [['label' => 'Не проведены · 2', 'url' => $link]]);
        $this->patchJson($rule, ['enabled' => true])->assertOk();
        $this->runRule($rule);
        $this->assertDatabaseCount('automation_tasks', 0);

        $this->travel(1)->day();
        $this->runRule($rule);
        $this->getJson('/api/automation?kind=month_close')->assertOk()->assertJsonCount(1, 'tasks.data')
            ->assertJsonPath('tasks.data.0.counterparty', 'Закрытие месяца 2026-11')
            ->assertJsonPath('tasks.data.0.related_links.0.url', $link);
        $this->travel(1)->day();
        $this->runRule($rule);
        $this->assertDatabaseCount('automation_tasks', 1);

        $critical = false;
        $this->travel(3)->days();
        $this->runRule($rule);
        $this->getJson('/api/automation?kind=month_close')->assertOk()->assertJsonCount(0, 'tasks.data')
            ->assertJsonPath('runs.0.closed_tasks', 1);
    }

    private function runRule(string $rule): void
    {
        $this->postJson($rule.'/run')->assertAccepted();
        $this->artisan('queue:work database --queue=automations --once')->assertSuccessful();
    }
}
