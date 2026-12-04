<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Employee;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeSupplierSettlements as Fake;
use Tests\TestCase;

class PayablesAccessTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Integration $integration;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2026, 12, 2));
        $this->company = Company::factory()->create();
        $this->integration = Integration::factory()->for($this->company)->create(['odata_url' => 'https://onec.test/odata/standard.odata']);
        Fake::fake(['balances' => [Fake::balance('Долг', 150)], 'documents' => []]);
    }

    public function test_the_owner_opens_the_payables_list(): void
    {
        $this->actingAs($this->company, 'company');

        $this->getJson($this->url('/api/payables', $this->integration))
            ->assertOk()
            ->assertJsonPath('summary.due', '150.00')
            ->assertJsonPath('items.0.key', Fake::SUPPLIER);
    }

    public function test_an_employee_with_the_payables_section_opens_the_list(): void
    {
        $employee = Employee::factory()->for($this->company)->create(['sections' => ['payables']]);
        $this->actingAs($employee, 'employee');

        $this->getJson($this->url('/api/payables', $this->integration))->assertOk();
    }

    public function test_an_employee_without_the_section_gets_not_found_everywhere(): void
    {
        $employee = Employee::factory()->for($this->company)->create(['sections' => ['receivables']]);
        $this->actingAs($employee, 'employee');

        $this->getJson($this->url('/api/payables', $this->integration))->assertNotFound();
        $this->getJson($this->url('/api/payables/export', $this->integration))->assertNotFound();
        $this->getJson($this->url('/api/payables/suppliers/'.Fake::SUPPLIER, $this->integration))->assertNotFound();
    }

    public function test_a_foreign_database_is_not_found_for_the_owner_and_the_employee(): void
    {
        $foreign = Integration::factory()->for(Company::factory()->create())->create();
        $employee = Employee::factory()->for($this->company)->create(['sections' => ['payables']]);

        foreach ([[$this->company, 'company'], [$employee, 'employee']] as [$account, $guard]) {
            $this->actingAs($account, $guard);

            $this->getJson($this->url('/api/payables', $foreign))->assertNotFound();
            $this->getJson($this->url('/api/payables/export', $foreign))->assertNotFound();
            $this->getJson($this->url('/api/payables/suppliers/'.Fake::SUPPLIER, $foreign))->assertNotFound();
        }
    }

    public function test_an_employee_of_another_company_can_not_read_this_database(): void
    {
        $stranger = Employee::factory()->for(Company::factory()->create())->create(['sections' => ['payables']]);
        $this->actingAs($stranger, 'employee');

        $this->getJson($this->url('/api/payables', $this->integration))->assertNotFound();
    }

    public function test_guests_are_rejected_and_disabled_databases_are_refused(): void
    {
        $this->getJson($this->url('/api/payables', $this->integration))->assertUnauthorized();

        $this->integration->update(['is_active' => false]);
        $this->actingAs($this->company, 'company');
        $this->getJson($this->url('/api/payables', $this->integration))
            ->assertStatus(409)
            ->assertJsonPath('code', 'integration_inactive');
    }

    public function test_the_section_is_offered_when_assigning_employee_permissions(): void
    {
        $this->actingAs($this->company, 'company');

        $this->postJson('/cabinet/employees', [
            'name' => 'Анна', 'position' => 'Бухгалтер', 'login' => 'anna-payables', 'password' => 'secret-pass1', 'sections' => ['payables'],
        ])->assertCreated()->assertJsonPath('sections', ['payables']);
    }

    private function url(string $path, Integration $integration): string
    {
        return $path.'?'.http_build_query(['integration_id' => $integration->id, 'date' => '2026-11-30']);
    }
}
