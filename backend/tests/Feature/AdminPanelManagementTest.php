<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Employee;
use App\Models\Integration;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminPanelManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function actAsAdmin(): User
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        return $admin;
    }

    private function companyPayload(): array
    {
        return [
            'name' => 'ООО Ромашка',
            'email' => 'director@romashka.test',
            'subscription_starts_at' => '2026-11-01',
            'subscription_ends_at' => '2027-10-31',
            'phones' => [['phone' => '+79001112233', 'label' => 'Директор']],
            'messengers' => [['name' => 'Telegram', 'contact' => '@romashka']],
        ];
    }

    public function test_admin_updates_company_replacing_contacts_and_prolonging_subscription(): void
    {
        $this->actAsAdmin();
        $id = $this->postJson('/admin-panel/companies', $this->companyPayload())->json('id');

        $this->patchJson("/admin-panel/companies/{$id}", [
            'subscription_ends_at' => '2028-10-31',
            'phones' => [['phone' => '+79990000000']],
        ])->assertOk()->assertJsonPath('subscription_ends_at', '2028-10-31')->assertJsonCount(1, 'phones');
    }

    public function test_changing_company_email_resets_its_verification(): void
    {
        $this->actAsAdmin();
        $company = Company::factory()->create();

        $this->patchJson("/admin-panel/companies/{$company->id}", ['email' => 'new@example.com'])->assertOk();

        $this->assertFalse($company->fresh()->hasVerifiedEmail());
    }

    public function test_admin_resets_company_password(): void
    {
        $this->actAsAdmin();
        $company = Company::factory()->create();

        $response = $this->postJson("/admin-panel/companies/{$company->id}/reset-password")->assertOk();

        $this->assertTrue(password_verify($response->json('initial_password'), $company->fresh()->password));
    }

    public function test_admin_lists_searches_shows_and_deletes_companies(): void
    {
        $this->actAsAdmin();
        $romashka = Company::factory()->create(['name' => 'Ромашка']);
        Company::factory()->create(['name' => 'Лютик']);
        Employee::factory()->count(2)->for($romashka)->create();
        Integration::factory()->for($romashka)->create();

        $this->getJson('/admin-panel/companies')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/admin-panel/companies?search=%D0%A0%D0%BE%D0%BC%D0%B0%D1%88%D0%BA%D0%B0')
            ->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/admin-panel/companies/{$romashka->id}")
            ->assertOk()->assertJsonPath('employees_count', 2)->assertJsonPath('integrations_count', 1);
        $this->deleteJson("/admin-panel/companies/{$romashka->id}")->assertNoContent();
        $this->assertDatabaseMissing('companies', ['id' => $romashka->id]);
    }

    public function test_admin_attaches_integration_and_password_stays_hidden(): void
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

    public function test_admin_disables_and_edits_integration_keeping_password(): void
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

    public function test_admin_manages_staff_accounts(): void
    {
        $admin = $this->actAsAdmin();
        $company = Company::factory()->create();

        $response = $this->postJson('/admin-panel/users', [
            'name' => 'Второй админ',
            'email' => 'admin2@example.com',
            'role_id' => Role::ADMIN_ID,
        ])->assertCreated()->assertJsonPath('is_admin', true);
        $this->assertNotEmpty($response->json('initial_password'));
        $this->postJson('/admin-panel/users', ['name' => 'X', 'email' => $company->email])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->deleteJson("/admin-panel/users/{$admin->id}")->assertUnprocessable();
        $this->patchJson("/admin-panel/users/{$admin->id}", ['role_id' => Role::USER_ID])->assertUnprocessable();
    }
}
