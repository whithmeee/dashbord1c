<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Employee;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IntegrationAndAutomationAccessTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::factory()->create();
    }

    public function test_an_employee_can_choose_a_base_without_access_to_connection_settings(): void
    {
        $integration = Integration::factory()->for($this->company)->create([
            'name' => 'Основная база', 'config_name' => 'УНФ', 'is_active' => true,
        ]);
        Integration::factory()->for(Company::factory())->create();
        $employee = Employee::factory()->for($this->company)->create(['sections' => ['receivables']]);
        $this->actingAs($employee, 'employee');

        $this->getJson('/cabinet/integrations')->assertNotFound();
        $this->getJson('/cabinet/integrations/'.$integration->id.'/check')->assertNotFound();
        $this->getJson('/cabinet/integrations/options')->assertOk()->assertExactJson([[
            'id' => $integration->id, 'name' => 'Основная база', 'config_name' => 'УНФ',
            'is_active' => true, 'status' => 'active',
        ]]);
        $this->getJson('/api/automation')->assertNotFound();

        $employee->update(['sections' => ['automation']]);
        $this->getJson('/api/automation')->assertOk()->assertJsonPath('can_manage', false);
        $this->getJson('/api/receivables')->assertNotFound();
        $this->getJson('/cabinet/integrations/options')->assertNotFound();
        $this->postJson('/api/automation/rules', [])->assertForbidden();
    }

    public function test_migration_preserves_the_existing_automation_access_only(): void
    {
        $withAccess = Employee::factory()->for($this->company)->create(['sections' => ['receivables']]);
        $withoutAccess = Employee::factory()->for($this->company)->create(['sections' => ['chat']]);
        $migration = require database_path('migrations/2026_11_30_140000_preserve_employee_automation_access.php');

        $migration->up();
        $migration->up();

        $this->assertSame(['receivables', 'automation'], $withAccess->fresh()->sections);
        $this->assertSame(['chat'], $withoutAccess->fresh()->sections);
    }
}
