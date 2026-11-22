<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class AccessSeeder extends Seeder
{
    public function run(): void
    {
        $admin = config('seed.admin');
        $companies = config('seed.companies');

        if (! $this->hasCredentials($admin) && ! $this->hasAnyCompanyCredentials($companies)) {
            $this->command?->warn('Данные seed-аккаунтов не заданы.');

            return;
        }

        $this->ensureCompleteCredentials($admin, $companies);

        DB::transaction(function () use ($admin, $companies): void {
            $this->seedAdmin($admin);

            foreach ($companies as $company) {
                $this->seedCompany($company);
            }
        });
    }

    private function seedAdmin(array $credentials): void
    {
        User::updateOrCreate(
            ['email' => $credentials['email']],
            [
                'name' => $credentials['name'],
                'password' => $credentials['password'],
                'role_id' => Role::ADMIN_ID,
                'email_verified_at' => now(),
            ],
        );
    }

    private function seedCompany(array $credentials): void
    {
        Company::updateOrCreate(
            ['email' => $credentials['email']],
            [
                'name' => $credentials['name'],
                'password' => $credentials['password'],
                'email_verified_at' => now(),
                'subscription_starts_at' => now()->subDay()->toDateString(),
                'subscription_ends_at' => now()->addYear()->toDateString(),
            ],
        );
    }

    private function ensureCompleteCredentials(array $admin, array $companies): void
    {
        if (! $this->hasCredentials($admin)) {
            throw new RuntimeException('Данные администратора заданы не полностью.');
        }

        foreach ($companies as $company) {
            if (! $this->hasCredentials($company)) {
                throw new RuntimeException('Данные одной из компаний заданы не полностью.');
            }
        }
    }

    private function hasCredentials(array $credentials): bool
    {
        return filled($credentials['name'])
            && filled($credentials['email'])
            && filled($credentials['password']);
    }

    private function hasAnyCompanyCredentials(array $companies): bool
    {
        return collect($companies)->contains(
            fn (array $company): bool => collect($company)->contains(fn ($value): bool => filled($value)),
        );
    }
}
