<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminPanelTest extends TestCase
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

    private function companyPayload(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'ООО Ромашка',
            'email' => 'director@romashka.test',
            'subscription_starts_at' => '2026-11-01',
            'subscription_ends_at' => '2027-10-31',
            'phones' => [
                ['phone' => '+79001112233', 'label' => 'Директор'],
                ['phone' => '+79004445566'],
            ],
            'messengers' => [
                ['name' => 'Telegram', 'contact' => '@romashka'],
                ['name' => 'WhatsApp', 'contact' => '+79001112233'],
            ],
        ];
    }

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

    public function test_admin_registers_a_company_with_contacts_and_subscription(): void
    {
        $this->actAsAdmin();

        $response = $this->postJson('/admin-panel/companies', $this->companyPayload())
            ->assertCreated()
            ->assertJsonPath('name', 'ООО Ромашка')
            ->assertJsonPath('email_verified', false)
            ->assertJsonPath('subscription_status', 'active')
            ->assertJsonPath('subscription_starts_at', '2026-11-01')
            ->assertJsonPath('subscription_ends_at', '2027-10-31')
            ->assertJsonCount(2, 'phones')
            ->assertJsonPath('phones.0.phone', '+79001112233')
            ->assertJsonPath('messengers.1.name', 'WhatsApp')
            ->assertJsonMissingPath('password');

        $company = Company::findOrFail($response->json('id'));
        $initialPassword = $response->json('initial_password');

        $this->assertNotEmpty($initialPassword);
        $this->assertNotSame($initialPassword, $company->password);
        $this->assertTrue(password_verify($initialPassword, $company->password));
        $this->assertCount(2, $company->phones);
        $this->assertCount(2, $company->messengers);
    }

    public function test_verified_flag_marks_new_company_email_as_verified(): void
    {
        $this->actAsAdmin();
        $verified = $this->postJson('/admin-panel/companies', $this->companyPayload() + ['verified' => true])->assertCreated();
        $plain = $this->postJson('/admin-panel/companies', array_merge($this->companyPayload(), ['email' => 'plain@example.test']))->assertCreated();

        $this->assertNotNull(Company::findOrFail($verified->json('id'))->email_verified_at);
        $this->assertNull(Company::findOrFail($plain->json('id'))->email_verified_at);
    }

    public function test_company_can_log_in_with_the_issued_password(): void
    {
        $this->actAsAdmin();
        $password = $this->postJson('/admin-panel/companies', $this->companyPayload())->json('initial_password');

        $this->app['auth']->forgetGuards();
        $this->postJson('/auth/login', ['login' => 'director@romashka.test', 'password' => $password])
            ->assertOk()
            ->assertJsonPath('type', 'company');
    }

    public function test_company_validation(): void
    {
        $admin = $this->actAsAdmin();
        Company::factory()->create(['email' => 'taken@example.com']);

        $this->postJson('/admin-panel/companies', [])->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'subscription_starts_at', 'subscription_ends_at']);

        $this->postJson('/admin-panel/companies', $this->companyPayload(['email' => 'taken@example.com']))
            ->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->postJson('/admin-panel/companies', $this->companyPayload(['email' => $admin->email]))
            ->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->postJson('/admin-panel/companies', $this->companyPayload([
            'subscription_starts_at' => '2027-01-01',
            'subscription_ends_at' => '2026-01-01',
        ]))->assertUnprocessable()->assertJsonValidationErrors('subscription_ends_at');

        $this->postJson('/admin-panel/companies', $this->companyPayload(['phones' => [['label' => 'нет номера']]]))
            ->assertUnprocessable()->assertJsonValidationErrors('phones.0.phone');
    }

    public function test_future_subscription_is_inactive(): void
    {
        $this->actAsAdmin();

        $this->postJson('/admin-panel/companies', $this->companyPayload([
            'subscription_starts_at' => now()->addMonth()->toDateString(),
            'subscription_ends_at' => now()->addYear()->toDateString(),
        ]))->assertCreated()->assertJsonPath('subscription_status', 'inactive');
    }
}
