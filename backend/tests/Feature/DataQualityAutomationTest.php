<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Employee;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DataQualityAutomationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_assigned_employee_gets_one_task_and_the_next_successful_scan_closes_it(): void
    {
        $this->travelTo(now()->parse('2026-11-30 03:00:00 UTC'));
        $company = Company::factory()->create();
        $assignee = Employee::factory()->for($company)->create(['sections' => ['automation']]);
        $integration = Integration::factory()->for($company)->create([
            'odata_url' => 'https://base.test/demo/odata/standard.odata',
        ]);
        $this->actingAs($company, 'company');
        $inn = '123';
        $available = true;
        $id = '00000002-16c9-11f1-a49b-aa6d27756d10';
        Http::fake(function (Request $request) use (&$inn, &$available, $id) {
            $url = urldecode($request->url());

            return match (true) {
                str_contains($url, '$metadata') => Http::response(file_get_contents(base_path('tests/Fixtures/data-quality-metadata.xml'))),
                str_contains($url, 'Catalog_Контрагенты') && $available => Http::response(['value' => [
                    ['Ref_Key' => $id, 'Description' => 'Поставщик', 'ИНН' => $inn],
                    ['Ref_Key' => 'missing', 'Description' => 'Без ИНН', 'ИНН' => ''],
                ]]),
                default => Http::response([], 503),
            };
        });

        $ruleId = $this->postJson('/api/automation/rules', [
            'kind' => 'data_quality', 'integration_id' => $integration->id, 'employee_id' => $assignee->id,
            'time' => '09:00', 'weekdays' => true, 'timezone' => 'Asia/Omsk',
        ])->assertCreated()->assertJsonPath('assign_to_owner', false)->json('id');
        $rule = "/api/automation/rules/{$ruleId}";
        $link = 'https://base.test/demo/#e1cib/data/Catalog.Контрагенты?ref=a49baa6d27756d1011f116c900000002';
        $this->postJson($rule.'/preview')->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('items.0.counterparty', 'Поставщик')
            ->assertJsonPath('items.0.open_url', $link);
        $this->assertDatabaseCount('automation_tasks', 0);
        $this->patchJson($rule, ['enabled' => true])->assertOk();
        $this->runNow($rule);
        $this->runNow($rule);

        $this->assertDatabaseCount('automation_tasks', 1);
        $this->getJson('/api/automation')->assertOk()->assertJsonCount(0, 'rules')->assertJsonCount(0, 'tasks.data');
        $this->getJson('/api/automation?kind=data_quality')->assertOk()
            ->assertJsonPath('tasks.data.0.details', 'ИНН указан неверно: не сходится контрольная сумма или длина.')
            ->assertJsonPath('tasks.data.0.open_url', $link);

        $this->app['auth']->forgetGuards();
        $this->actingAs($assignee, 'employee');
        $this->getJson('/api/automation?kind=data_quality')->assertOk()->assertJsonCount(1, 'tasks.data');

        $this->app['auth']->forgetGuards();
        $this->actingAs($company, 'company');
        $available = false;
        $this->runNow($rule);
        $this->getJson('/api/automation?kind=data_quality')->assertOk()->assertJsonCount(1, 'tasks.data');

        $available = true;
        $inn = '7707083893';
        $this->travel(2)->minutes();
        $this->artisan('queue:work database --queue=automations --once')->assertSuccessful();
        $this->getJson('/api/automation?kind=data_quality')->assertOk()
            ->assertJsonCount(0, 'tasks.data')->assertJsonPath('runs.0.closed_tasks', 1);
        $this->assertDatabaseHas('automation_tasks', ['counterparty_key' => $id, 'completed' => true, 'matching' => false]);

        $inn = '123';
        $this->runNow($rule);
        $this->getJson('/api/automation?kind=data_quality')->assertOk()->assertJsonCount(1, 'tasks.data');
        $this->assertDatabaseCount('automation_tasks', 1);
    }

    private function runNow(string $rule): void
    {
        $this->travel(1)->minute();
        $this->postJson($rule.'/run')->assertAccepted();
        $this->artisan('queue:work database --queue=automations --once')->assertSuccessful();
    }
}
