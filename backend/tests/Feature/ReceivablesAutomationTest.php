<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Employee;
use App\Models\Integration;
use App\Services\Automation\ReceivablesAutomation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReceivablesAutomationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_owner_can_run_a_rule_now_without_an_employee_or_changing_the_schedule(): void
    {
        $this->travelTo(now()->parse('2026-11-27 02:00:00 UTC'));
        $company = Company::factory()->create();
        $integration = Integration::factory()->for($company)->create(['is_active' => true]);
        $this->actingAs($company, 'company');
        $this->mock(ReceivablesAutomation::class)->shouldReceive('scan')->twice()->andReturn([
            'complete' => true,
            'matches' => [[
                'counterparty_key' => 'buyer', 'counterparty' => 'Покупатель',
                'amount' => 125000, 'age' => 30, 'open_url' => null,
            ]],
        ]);

        $id = $this->postJson('/api/automation/rules', [
            'integration_id' => $integration->id, 'employee_id' => null,
            'minimum_amount' => 100000, 'age' => 30, 'time' => '09:00',
            'weekdays' => true, 'timezone' => 'Asia/Omsk',
        ])->assertCreated()->json('id');
        $rule = "/api/automation/rules/{$id}";
        $this->postJson($rule.'/run')->assertConflict();
        $this->postJson($rule.'/preview')->assertOk();
        $this->patchJson($rule, ['enabled' => true])->assertOk();
        $runId = $this->postJson($rule.'/run')->assertAccepted()->assertJsonPath('status', 'queued')->json('id');
        $this->postJson($rule.'/run')->assertAccepted()->assertJsonPath('id', $runId);
        $this->assertDatabaseCount('jobs', 1);
        $this->artisan('queue:work database --queue=automations --once')->assertSuccessful();

        $this->getJson('/api/automation')->assertOk()
            ->assertJsonPath('rules.0.assign_to_owner', true)
            ->assertJsonPath('rules.0.next_run_at', '2026-11-27T03:00:00.000000Z')
            ->assertJsonPath('runs.0.status', 'succeeded')
            ->assertJsonCount(1, 'tasks.data');

        $this->app['auth']->forgetGuards();
        $this->actingAs(Employee::factory()->for($company)->create(), 'employee');
        $this->getJson('/api/automation')->assertOk()->assertJsonCount(0, 'tasks.data');
        $this->postJson($rule.'/run')->assertForbidden();
    }

    public function test_a_rule_requires_preview_and_schedules_one_task_per_debtor(): void
    {
        $this->travelTo(now()->parse('2026-11-27 02:00:00 UTC'));
        $company = Company::factory()->create();
        $employee = Employee::factory()->for($company)->create();
        $integration = Integration::factory()->for($company)->create(['is_active' => true]);
        $this->actingAs($company, 'company');
        $debt = [
            'counterparty_key' => 'buyer', 'counterparty' => 'Покупатель',
            'amount' => 125000, 'age' => 30, 'open_url' => null,
        ];
        $this->mock(ReceivablesAutomation::class)->shouldReceive('scan')->times(3)
            ->andReturn(['matches' => [$debt], 'complete' => true]);

        $id = $this->postJson('/api/automation/rules', [
            'integration_id' => $integration->id, 'employee_id' => $employee->id,
            'minimum_amount' => 100000, 'age' => 30, 'time' => '09:00',
            'weekdays' => true, 'timezone' => 'Asia/Omsk',
        ])->assertCreated()->json('id');
        $rule = "/api/automation/rules/{$id}";
        $this->patchJson($rule, ['enabled' => true])->assertUnprocessable();
        $this->postJson($rule.'/preview')->assertOk()->assertJsonPath('total', 1);
        $this->assertDatabaseCount('automation_tasks', 0);
        $this->patchJson($rule, ['enabled' => true])->assertOk()
            ->assertJsonPath('next_run_at', '2026-11-27T03:00:00.000000Z');

        $this->travelTo(now()->parse('2026-11-27 03:00:00 UTC'));
        $this->artisan('automation:dispatch')->assertSuccessful();
        $this->artisan('automation:dispatch')->assertSuccessful();
        $this->assertDatabaseCount('jobs', 1);
        $this->travelTo(now()->parse('2026-11-30 03:00:00 UTC'));
        $this->artisan('automation:dispatch')->assertSuccessful();
        $this->assertDatabaseCount('jobs', 2);
        $this->artisan('queue:work database --queue=automations --stop-when-empty')->assertSuccessful();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseHas('automation_runs', ['status' => 'succeeded', 'created_tasks' => 1]);
        $this->assertDatabaseHas('automation_runs', ['status' => 'succeeded', 'created_tasks' => 0]);
        $this->assertDatabaseCount('automation_tasks', 1);
        $this->assertDatabaseCount('automation_runs', 2);

        $this->app['auth']->forgetGuards();
        $this->actingAs($employee, 'employee');
        $task = $this->getJson('/api/automation')->assertOk()
            ->assertJsonCount(1, 'tasks.data')->assertJsonCount(0, 'rules')->json('tasks.data.0.id');
        $this->patchJson("/api/automation/tasks/{$task}", ['completed' => true])->assertNoContent();
        $this->assertDatabaseHas('automation_tasks', ['id' => $task, 'completed' => true]);
        $this->patchJson($rule, ['enabled' => false])->assertForbidden();

        $other = Company::factory()->create();
        $this->app['auth']->forgetGuards();
        $this->actingAs($other, 'company');
        $this->patchJson("/api/automation/tasks/{$task}", ['completed' => true])->assertNotFound();
    }
}
