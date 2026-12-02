<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Employee;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RichStoneDashboardTest extends TestCase
{
    use RefreshDatabase;

    private const ORGANIZATION = 'c0dd99c9-6879-42e5-80d5-dc5bf359626a';

    private Integration $integration;

    protected function setUp(): void
    {
        parent::setUp();

        $company = Company::factory()->create();
        $this->integration = Integration::factory()->for($company)->create();
        $this->actingAs($company, 'company');
        config(['rich-stone' => [
            'company_id' => $company->id,
            'integration_id' => $this->integration->id,
            'organizations' => json_encode([self::ORGANIZATION => 'Тестовая организация']),
        ]]);
        Http::preventStrayRequests();
    }

    public function test_returns_confirmed_document_counts_and_leaves_unknown_money_unavailable(): void
    {
        $this->fakeReturns(['value' => [$this->returnRow(), $this->returnRow()]]);

        $this->getJson('/cabinet/integrations/options')->assertJsonPath('0.analytics_preset', 'rich-stone');
        $this->getJson($this->url())
            ->assertOk()
            ->assertJsonCount(9, 'cards')
            ->assertJsonPath('cards.1.metrics.0.value', null)
            ->assertJsonPath('cards.3.metrics.0.status', 'available')
            ->assertJsonPath('cards.3.metrics.0.value', 1)
            ->assertJsonCount(1, 'cards.3.metrics.0.rows')
            ->assertJsonPath('cards.3.metrics.1.status', 'empty')
            ->assertJsonPath('cards.3.metrics.1.value', 0)
            ->assertJsonPath('cards.8.metrics.0.value', 2);

        Http::assertSent(function (Request $request): bool {
            $url = rawurldecode($request->url());

            return str_contains($url, 'Document_ПриходнаяНакладная')
                && str_contains($url, "Организация_Key eq guid'".self::ORGANIZATION."'")
                && str_contains($url, "Date ge datetime'2026-11-01T00:00:00'")
                && str_contains($url, "Date lt datetime'2026-12-01T00:00:00'")
                && str_contains($url, '$top=501')
                && ! str_contains($request->url(), '+');
        });
        $this->getJson($this->url())->assertOk();
        Http::assertSentCount(2);
        $this->getJson($this->url().'&refresh=1')->assertOk();
        Http::assertSentCount(4);
    }

    public function test_incomplete_or_invalid_response_cannot_be_read_as_a_total(): void
    {
        $this->fakeReturns(['value' => [$this->returnRow()], 'odata.nextLink' => 'more']);

        $this->getJson($this->url())->assertOk()
            ->assertJsonPath('cards.3.metrics.0.status', 'partial')
            ->assertJsonPath('cards.3.metrics.0.value', null)
            ->assertJsonPath('cards.3.metrics.1.status', 'empty')
            ->assertJsonCount(0, 'cards.3.metrics.0.rows');
    }

    public function test_source_failure_does_not_hide_the_other_return_direction(): void
    {
        $this->fakeReturns(['error' => 'unexpected envelope']);

        $this->getJson($this->url())->assertOk()
            ->assertJsonPath('cards.3.metrics.0.status', 'error')
            ->assertJsonPath('cards.3.metrics.0.value', null)
            ->assertJsonPath('cards.3.metrics.1.status', 'empty');
    }

    public function test_cap_rejects_an_entire_page_that_exceeds_the_maximum(): void
    {
        $this->fakeReturns(['value' => array_fill(0, 501, $this->returnRow())]);

        $this->getJson($this->url())->assertOk()
            ->assertJsonPath('cards.3.metrics.0.status', 'partial')
            ->assertJsonPath('cards.3.metrics.0.value', null);
    }

    public function test_a_response_escaping_the_organization_or_period_is_rejected(): void
    {
        $this->fakeReturns(['value' => [array_replace($this->returnRow(), ['Date' => '2026-12-01T00:00:00'])]]);

        $this->getJson($this->url())->assertOk()
            ->assertJsonPath('cards.3.metrics.0.status', 'error')
            ->assertJsonPath('cards.3.metrics.0.value', null);
    }

    public function test_scope_is_verified_before_reading_onec(): void
    {
        $other = Integration::factory()->create(['company_id' => $this->integration->company_id]);
        $this->getJson($this->url($other->id))->assertNotFound();
        $this->getJson($this->url(organization: '2e3db096-6d3e-4543-a044-dab133d9cd62'))->assertUnprocessable();
        $employee = Employee::factory()->create(['company_id' => $this->integration->company_id, 'sections' => ['chat']]);
        app('auth')->forgetGuards();
        $this->actingAs($employee, 'employee');
        $this->getJson($this->url())->assertNotFound();
        app('auth')->forgetGuards();
        $this->actingAs(Company::factory()->create(), 'company');
        $this->getJson($this->url())->assertNotFound();
        Http::assertNothingSent();
    }

    private function url(?int $integration = null, string $organization = self::ORGANIZATION): string
    {
        return '/cabinet/finance/rich-stone?'.http_build_query([
            'integration_id' => $integration ?? $this->integration->id,
            'organization' => $organization,
            'month' => '2026-11',
        ]);
    }

    private function fakeReturns(array $incoming): void
    {
        Http::fake(fn (Request $request) => Http::response(
            str_contains(rawurldecode($request->url()), 'Document_ПриходнаяНакладная') ? $incoming : ['value' => []],
        ));
    }

    private function returnRow(): array
    {
        return [
            'Ref_Key' => '748f8e51-a80f-4359-8a57-3cb8f839cee4',
            'Number' => '0001',
            'Date' => '2026-11-10T10:00:00',
            'Организация_Key' => self::ORGANIZATION,
            'Posted' => true,
            'DeletionMark' => false,
            'ВидОперации' => 'ВозвратОтПокупателя',
        ];
    }
}
