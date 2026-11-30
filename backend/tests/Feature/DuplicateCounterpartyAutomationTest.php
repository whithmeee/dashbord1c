<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Employee;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DuplicateCounterpartyAutomationTest extends TestCase
{
    use RefreshDatabase;

    private const FIRST = '00000002-16c9-11f1-a49b-aa6d27756d10';

    private const SECOND = '00000003-16c9-11f1-a49b-aa6d27756d10';

    private const THIRD = '00000004-16c9-11f1-a49b-aa6d27756d10';

    private const ARCHIVED = '00000005-16c9-11f1-a49b-aa6d27756d10';

    public function test_a_duplicate_group_keeps_one_task_with_current_card_links_until_resolved(): void
    {
        $this->travelTo(now()->parse('2026-12-01 03:00:00 UTC'));
        $company = Company::factory()->create();
        $accountant = Employee::factory()->for($company)->create(['sections' => ['automation']]);
        $integration = Integration::factory()->for($company)->create([
            'odata_url' => 'https://base.test/demo/odata/standard.odata',
        ]);
        $this->actingAs($company, 'company');
        $cards = [
            $this->card(self::FIRST, 'Бета'),
            $this->card(self::SECOND, 'Бета Север'),
            $this->card(self::THIRD, 'Бета Юг'),
            $this->card(self::ARCHIVED, 'Архив', deleted: true),
        ];
        Http::fake(function (Request $request) use (&$cards) {
            $url = urldecode($request->url());

            return match (true) {
                str_contains($url, '$metadata') => Http::response(file_get_contents(base_path('tests/Fixtures/data-quality-metadata.xml'))),
                str_contains($url, 'Catalog_Контрагенты') => Http::response(['value' => $cards]),
                default => Http::response([], 404),
            };
        });

        $rule = $this->postJson('/api/automation/rules', [
            'kind' => 'data_quality_duplicates', 'integration_id' => $integration->id, 'employee_id' => $accountant->id,
            'time' => '09:00', 'weekdays' => true, 'timezone' => 'Asia/Omsk',
        ])->assertCreated()->json('id');
        $path = "/api/automation/rules/{$rule}";
        $this->postJson($path.'/preview')->assertOk()->assertJsonPath('total', 1)
            ->assertJsonCount(3, 'items.0.related_links')
            ->assertJsonPath('items.0.related_links.0', [
                'label' => 'Бета', 'url' => 'https://base.test/demo/#e1cib/data/Catalog.Контрагенты?ref=a49baa6d27756d1011f116c900000002',
            ]);
        $this->assertDatabaseCount('automation_tasks', 0);
        $this->patchJson($path, ['enabled' => true])->assertOk();
        $this->runRule($path);
        $task = $this->getJson('/api/automation?kind=data_quality')->assertOk()
            ->assertJsonCount(1, 'tasks.data')->assertJsonPath('rules.0.kind', 'data_quality_duplicates')->json('tasks.data.0.id');

        $cards[2]['КПП'] = '770802001';
        $this->runRule($path);
        $this->assertDatabaseCount('automation_tasks', 1);
        $this->getJson('/api/automation?kind=data_quality')->assertOk()
            ->assertJsonPath('tasks.data.0.id', $task)
            ->assertJsonCount(2, 'tasks.data.0.related_links')->assertJsonPath('runs.0.created_tasks', 0);

        $this->app['auth']->forgetGuards();
        $this->actingAs($accountant, 'employee');
        $this->getJson('/api/automation?kind=data_quality')->assertOk()
            ->assertJsonPath('tasks.data.0.id', $task);

        $this->app['auth']->forgetGuards();
        $this->actingAs($company, 'company');
        $cards[1]['КПП'] = '770803001';
        $this->runRule($path);
        $this->getJson('/api/automation?kind=data_quality')->assertOk()
            ->assertJsonCount(0, 'tasks.data')->assertJsonPath('runs.0.closed_tasks', 1);
    }

    private function runRule(string $path): void
    {
        $this->travel(1)->minute();
        $this->postJson($path.'/run')->assertAccepted();
        $this->artisan('queue:work database --queue=automations --once')->assertSuccessful();
    }

    private function card(string $id, string $name, bool $deleted = false): array
    {
        return [
            'Ref_Key' => $id,
            'Description' => $name,
            'ИНН' => '7707083893',
            'КПП' => '770701001',
            'DeletionMark' => $deleted,
        ];
    }
}
