<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\DocumentDraft;
use App\Models\Employee;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DuplicateDocumentAutomationTest extends TestCase
{
    use RefreshDatabase;

    private const DATA = [
        'type' => 'receipt',
        'number' => 'АБ-15',
        'date' => '2026-11-25',
        'total' => 1000.25,
        'counterparty' => ['inn' => '7707083893', 'kpp' => '773601001', 'name' => 'Поставщик'],
        'buyer' => ['inn' => '7702070139', 'kpp' => '770201001'],
    ];

    public static function connections(): array
    {
        return [
            'БП' => ['accounting', 'https://bp.test/odata/standard.odata'],
            'УНФ' => ['unf', 'https://unf.test/odata/standard.odata'],
            '1С Фреш' => ['unf', 'https://1cfresh.com/a/ea/1234/odata/standard.odata'],
        ];
    }

    #[DataProvider('connections')]
    public function test_preview_and_worker_find_a_duplicate_group_without_accessing_one_c(string $profile, string $url): void
    {
        Http::fake();
        $company = Company::factory()->create();
        $integration = Integration::factory()->for($company)->create(['odata_url' => $url]);
        $drafts = DocumentDraft::factory()->for($integration)->state(['profile' => $profile, 'data' => self::DATA, 'author_id' => $company->id]);
        $first = $drafts->create(['file_name' => 'original.pdf', 'status' => DocumentDraft::STATUS_WRITTEN]);
        $second = $drafts->create(['file_name' => 'copy.xml', 'data' => ['number' => 'аб-15', 'total' => '1000.2500'] + self::DATA]);
        $drafts->create(['data' => ['total' => 1000.24] + self::DATA]);
        $drafts->create(['data' => ['type' => 'invoice'] + self::DATA]);
        $drafts->create(['data' => ['date' => '2026-11-26'] + self::DATA]);
        $drafts->create(['data' => ['number' => 'АБ-16'] + self::DATA]);
        $drafts->create(['data' => ['counterparty' => ['inn' => '7702070139']] + self::DATA]);
        $drafts->create(['data' => ['buyer' => ['inn' => '7702070139', 'kpp' => '999999999']] + self::DATA]);
        $drafts->create(['processing_status' => DocumentDraft::PROCESSING_RUNNING]);
        $drafts->create(['data' => ['number' => ''] + self::DATA]);
        DocumentDraft::factory()->for(Integration::factory()->for($company))->create(['data' => self::DATA]);

        $this->actingAs($company, 'company');
        $rule = $this->createRule($integration);
        $this->postJson($rule.'/preview')->assertOk()->assertJsonPath('total', 1)
            ->assertJsonCount(2, 'items.0.related_links')
            ->assertJsonPath('items.0.related_links.0.url', "/?section=documents&integration_id={$integration->id}&document_id={$first->id}")
            ->assertJsonPath('items.0.related_links.1.url', "/?section=documents&integration_id={$integration->id}&document_id={$second->id}");
        $this->assertDatabaseCount('automation_tasks', 0);
        $this->patchJson($rule, ['enabled' => true])->assertOk();
        $this->runRule($rule);
        $this->runRule($rule);
        $this->getJson('/api/automation?kind=documents')->assertOk()
            ->assertJsonPath('rules.0.assign_to_owner', true)->assertJsonCount(1, 'tasks.data');
        Http::assertNothingSent();
    }

    public function test_assignee_can_open_group_documents_and_new_upload_reopens_completed_task(): void
    {
        $company = Company::factory()->create();
        $integration = Integration::factory()->for($company)->create();
        $assignee = Employee::factory()->for($company)->create(['sections' => ['automation', 'documents']]);
        $outsider = Employee::factory()->for($company)->create(['sections' => ['automation', 'documents']]);
        $withoutDocuments = Employee::factory()->for($company)->create(['sections' => ['automation']]);
        $drafts = DocumentDraft::factory()->for($integration)->state(['data' => self::DATA, 'author_id' => $company->id]);
        $first = $drafts->create();
        $second = $drafts->create(['author_type' => 'employee', 'author_id' => $outsider->id]);
        $unrelated = $drafts->create(['data' => ['number' => 'other'] + self::DATA]);

        $this->actingAs($company, 'company');
        $this->postJson('/api/automation/rules', $this->ruleInput($integration, $withoutDocuments->id))
            ->assertUnprocessable()->assertJsonValidationErrors('employee_id');
        $rule = $this->createRule($integration, $assignee->id);
        $this->postJson($rule.'/preview')->assertOk()->assertJsonCount(2, 'items.0.related_links')
            ->assertJsonPath('items.0.related_links.1.url', null);
        $this->patchJson($rule, ['enabled' => true])->assertOk();
        $this->runRule($rule);

        $this->switchTo($outsider);
        $this->getJson("/api/documents/{$first->id}")->assertForbidden();
        $this->getJson('/api/automation?kind=documents')->assertOk()->assertJsonCount(0, 'tasks.data');

        $this->switchTo($assignee);
        $taskId = $this->getJson('/api/automation?kind=documents')->assertOk()
            ->assertJsonCount(2, 'tasks.data.0.related_links')->json('tasks.data.0.id');
        $this->getJson('/api/documents?integration_id='.$integration->id)->assertOk()->assertJsonCount(2);
        $this->getJson("/api/documents/{$first->id}")->assertOk();
        $this->getJson("/api/documents/{$second->id}")->assertOk();
        $this->getJson("/api/documents/{$unrelated->id}")->assertForbidden();
        $this->patchJson("/api/automation/tasks/{$taskId}", ['completed' => true])->assertNoContent();

        $this->switchTo($company);
        $this->runRule($rule);
        $this->getJson('/api/automation?kind=documents')->assertOk()->assertJsonCount(0, 'tasks.data');
        $third = $drafts->create();
        $this->runRule($rule);
        $this->getJson('/api/automation?kind=documents')->assertOk()->assertJsonPath('tasks.data.0.id', $taskId)
            ->assertJsonCount(3, 'tasks.data.0.related_links');
        $second->delete();
        $third->delete();
        $this->runRule($rule);
        $this->getJson('/api/automation?kind=documents')->assertOk()->assertJsonCount(0, 'tasks.data');
    }

    private function ruleInput(Integration $integration, ?int $employee): array
    {
        return [
            'kind' => 'documents_duplicates',
            'integration_id' => $integration->id,
            'employee_id' => $employee,
            'time' => '09:00',
            'weekdays' => true,
            'timezone' => 'Asia/Omsk',
        ];
    }

    private function createRule(Integration $integration, ?int $employee = null): string
    {
        $id = $this->postJson('/api/automation/rules', $this->ruleInput($integration, $employee))->assertCreated()->json('id');

        return "/api/automation/rules/{$id}";
    }

    private function runRule(string $rule): void
    {
        $this->travel(1)->second();
        $this->postJson($rule.'/run')->assertAccepted();
        $this->artisan('queue:work database --queue=automations --once')->assertSuccessful();
    }

    private function switchTo(Company|Employee $account): void
    {
        $this->app['auth']->forgetGuards();
        $this->actingAs($account, $account instanceof Company ? 'company' : 'employee');
    }
}
