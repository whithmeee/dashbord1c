<?php

namespace Tests\Support;

use App\Models\Company;
use App\Models\Integration;
use Illuminate\Testing\TestResponse;

trait ReadsPayables
{
    private Company $company;

    private Integration $integration;

    private function preparePayables(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 2));
        $this->company = Company::factory()->create();
        $this->integration = Integration::factory()->for($this->company)->create(['odata_url' => 'https://onec.test/odata/standard.odata']);
        $this->actingAs($this->company, 'company');
    }

    private function payables(array $query = [], string $path = '/api/payables'): TestResponse
    {
        return $this->getJson($path.'?'.http_build_query(['integration_id' => $this->integration->id, 'date' => '2026-11-30'] + $query));
    }
}
