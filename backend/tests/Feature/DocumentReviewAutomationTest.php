<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\DocumentDraft;
use App\Models\Employee;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DocumentReviewAutomationTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_ready_old_drafts_and_write_failures_get_tasks_and_the_assignee_can_review_them(): void
    {
        $this->travelTo(now()->parse('2026-11-30 06:00:00 UTC'));
        $company = Company::factory()->create();
        $integration = Integration::factory()->for($company)->create();
        $assignee = Employee::factory()->for($company)->create(['sections' => ['automation', 'documents']]);
        $other = Employee::factory()->for($company)->create(['sections' => ['automation', 'documents']]);
        $this->actingAs($company, 'company');

        $drafts = DocumentDraft::factory()->for($integration)->state(['author_id' => $company->id]);
        $overdue = $drafts->create(['file_name' => 'Старый черновик.pdf', 'review_started_at' => '2026-11-27 05:59:00']);
        $now = now();
        $failed = $drafts->create(['file_name' => 'Ошибка записи.xml', 'profile' => 'unf', 'review_started_at' => $now]);
        $recent = $drafts->create(['review_started_at' => '2026-11-27 06:00:00', 'created_at' => '2026-11-26 01:00:00']);
        $drafts->create(['created_at' => '2026-11-25 00:00:00', 'processing_status' => DocumentDraft::PROCESSING_RUNNING]);
        $drafts->create(['status' => DocumentDraft::STATUS_WRITTEN, 'created_at' => '2026-11-25 00:00:00']);

        Http::fake(['*$metadata*' => Http::response([], 503)]);
        $this->postJson("/api/documents/{$failed->id}/write")->assertStatus(502);
        $this->assertDatabaseHas('document_drafts', [
            'id' => $failed->id, 'write_failed_at' => '2026-11-30 06:00:00', 'status' => DocumentDraft::STATUS_DRAFT,
        ]);

        $input = [
            'kind' => 'documents', 'integration_id' => $integration->id,
            'time' => '09:00', 'weekdays' => true, 'timezone' => 'Asia/Omsk',
        ];
        $this->postJson('/api/automation/rules', $input + ['employee_id' => null])
            ->assertCreated()->assertJsonPath('assign_to_owner', true);
        $id = $this->postJson('/api/automation/rules', $input + ['employee_id' => $assignee->id])->assertCreated()->json('id');
        $rule = "/api/automation/rules/{$id}";
        $this->postJson($rule.'/preview')->assertOk()->assertJsonPath('total', 2)
            ->assertJsonPath('items.0.related_links.0.url', "/?section=documents&integration_id={$integration->id}&document_id={$overdue->id}")
            ->assertJsonPath('items.1.details', 'При записи документа в 1С возникла ошибка.');
        $this->patchJson($rule, ['enabled' => true])->assertOk();
        $this->postJson($rule.'/run')->assertAccepted();
        $this->artisan('queue:work database --queue=automations --once')->assertSuccessful();

        $this->app['auth']->forgetGuards();
        $this->actingAs($assignee, 'employee');
        $this->getJson('/api/automation?kind=documents')->assertOk()->assertJsonCount(2, 'tasks.data');
        $this->getJson('/api/documents?integration_id='.$integration->id)->assertOk()->assertJsonCount(2);
        $this->getJson("/api/documents/{$failed->id}")->assertOk()->assertJsonPath('can_remove', false);
        $this->getJson("/api/documents/{$recent->id}")->assertForbidden();
        $this->deleteJson("/api/documents/{$failed->id}")->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->actingAs($other, 'employee');
        $this->getJson("/api/documents/{$failed->id}")->assertForbidden();
        $this->getJson('/api/automation?kind=documents')->assertOk()->assertJsonCount(0, 'tasks.data');
    }
}
