<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\AccessSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_access_seeder_creates_verified_accounts_with_known_passwords(): void
    {
        config(['seed' => $this->seedConfiguration()]);

        $this->seed(RoleSeeder::class);
        $this->seed(AccessSeeder::class);

        $admin = User::where('email', 'admin@osminog.local')->sole();

        $this->assertSame(Role::ADMIN_ID, $admin->role_id);
        $this->assertNotNull($admin->email_verified_at);
        $this->assertTrue(password_verify('OsminogAdmin2026!', $admin->password));

        $companies = Company::orderBy('email')->get();

        $this->assertCount(3, $companies);
        $this->assertTrue($companies->every(fn (Company $company) => $company->hasVerifiedEmail()));
        $this->assertTrue($companies->every(fn (Company $company) => $company->isSubscriptionActive()));
        $this->assertTrue(password_verify('AlphaCompany2026!', $companies[0]->password));
        $this->assertTrue(password_verify('BetaCompany2026!', $companies[1]->password));
        $this->assertTrue(password_verify('GammaCompany2026!', $companies[2]->password));
    }

    public function test_access_seeder_updates_credentials_without_duplicate_accounts(): void
    {
        config(['seed' => $this->seedConfiguration()]);

        $this->seed(RoleSeeder::class);
        $this->seed(AccessSeeder::class);
        config(['seed.admin.password' => 'ChangedAdmin2026!']);
        config(['seed.companies.0.password' => 'ChangedAlpha2026!']);

        $this->seed(AccessSeeder::class);

        $this->assertSame(1, User::where('email', 'admin@osminog.local')->count());
        $this->assertSame(1, Company::where('email', 'alpha@osminog.local')->count());
        $this->assertTrue(password_verify(
            'ChangedAdmin2026!',
            User::where('email', 'admin@osminog.local')->sole()->password,
        ));
        $this->assertTrue(password_verify(
            'ChangedAlpha2026!',
            Company::where('email', 'alpha@osminog.local')->sole()->password,
        ));
    }

    private function seedConfiguration(): array
    {
        return [
            'admin' => [
                'name' => 'Администратор Osminog',
                'email' => 'admin@osminog.local',
                'password' => 'OsminogAdmin2026!',
            ],
            'companies' => [
                ['name' => 'ООО Альфа', 'email' => 'alpha@osminog.local', 'password' => 'AlphaCompany2026!'],
                ['name' => 'ООО Бета', 'email' => 'beta@osminog.local', 'password' => 'BetaCompany2026!'],
                ['name' => 'ООО Гамма', 'email' => 'gamma@osminog.local', 'password' => 'GammaCompany2026!'],
            ],
        ];
    }
}
