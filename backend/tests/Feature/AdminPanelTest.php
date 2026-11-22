<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Employee;
use App\Models\Integration;
use App\Models\Role;
use App\Models\User;

class AdminPanelTest extends AdminPanelTestBase
{
    public function test_roles_are_seeded_with_fixed_ids(): void
    {
        $this->assertSame('admin', Role::findOrFail(1)->name);
        $this->assertSame('user', Role::findOrFail(2)->name);
    }

    public function test_admin_panel_is_hidden_from_everyone_but_administrators(): void
    {
        $this->getJson('/admin-panel/companies')->assertNotFound();

        $this->actingAs(User::factory()->create());
        $this->getJson('/admin-panel/companies')->assertNotFound();

        $this->actingAs(Company::factory()->create(), 'company');
        $this->getJson('/admin-panel/companies')->assertNotFound();
        $this->postJson('/admin-panel/companies', [])->assertNotFound();

        $this->actingAs(Employee::factory()->create(), 'employee');
        $this->getJson('/admin-panel/users')->assertNotFound();
        $this->getJson('/admin-panel/integrations')->assertNotFound();
    }

    public function test_admin_attaches_integration_to_a_company_and_password_stays_hidden(): void
    {
        $this->actAsAdmin();
        $company = Company::factory()->create();

        $response = $this->postJson('/admin-panel/integrations', [
            'company_id' => $company->id,
            'odata_url' => 'https://1cfresh.test/a/demo/odata/standard.odata',
            'login' => 'admin',
            'password' => 'secret',
        ])->assertCreated()->assertJsonMissingPath('password');

        $integration = Integration::findOrFail($response->json('id'));

        $this->assertSame($company->id, $integration->company_id);
        $this->assertSame('secret', $integration->password);
        $this->assertNotSame('secret', $integration->getRawOriginal('password'));
    }

    public function test_admin_disables_and_edits_an_integration_keeping_the_password(): void
    {
        $this->actAsAdmin();
        $integration = Integration::factory()->create(['password' => 'keep-me']);

        $this->patchJson("/admin-panel/integrations/{$integration->id}", [
            'name' => 'Филиал',
            'is_active' => false,
            'password' => '',
        ])->assertOk()
            ->assertJsonPath('name', 'Филиал')
            ->assertJsonPath('status', 'inactive')
            ->assertJsonMissingPath('password');

        $this->assertSame('keep-me', $integration->fresh()->password);

        $this->patchJson("/admin-panel/integrations/{$integration->id}", ['password' => 'new-one'])->assertOk();
        $this->assertSame('new-one', $integration->fresh()->password);
    }

    public function test_admin_creates_another_administrator(): void
    {
        $this->actAsAdmin();

        $response = $this->postJson('/admin-panel/users', [
            'name' => 'Второй админ',
            'email' => 'admin2@example.com',
            'role_id' => Role::ADMIN_ID,
        ])->assertCreated()->assertJsonPath('is_admin', true);

        $this->assertNotEmpty($response->json('initial_password'));
    }

    public function test_staff_email_cannot_duplicate_a_company_email(): void
    {
        $this->actAsAdmin();
        $company = Company::factory()->create();

        $this->postJson('/admin-panel/users', ['name' => 'X', 'email' => $company->email])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_admin_cannot_delete_or_demote_themselves(): void
    {
        $admin = $this->actAsAdmin();

        $this->deleteJson("/admin-panel/users/{$admin->id}")->assertUnprocessable();
        $this->patchJson("/admin-panel/users/{$admin->id}", ['role_id' => Role::USER_ID])->assertUnprocessable();
    }
}
