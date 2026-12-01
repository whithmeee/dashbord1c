<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeOneCBase;
use Tests\TestCase;

class SalesRegisterProductsTest extends TestCase
{
    use RefreshDatabase;

    private const CURRENCY = 'cccccccc-cccc-cccc-cccc-cccccccccccc';

    private const PRODUCT = 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa';

    private const GROUP = 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb';

    private const ROOT = 'dddddddd-dddd-dddd-dddd-dddddddddddd';

    private Integration $integration;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2026, 8, 3));
        $company = Company::factory()->create();
        $this->integration = Integration::factory()->for($company)->create();
        $this->actingAs($company, 'company');
    }

    private function fakeBase(string $currencyCode, int $products = 1, bool $nested = false): void
    {
        $keys = $products === 1 ? [self::PRODUCT] : array_map(fn (int $n): string => sprintf('00000000-0000-0000-0000-%012d', $n), range(1, $products));
        $metadata = str_replace(
            '<EntityContainer Name="Container">',
            '<EntityType Name="Catalog_Номенклатура"><Property Name="Parent_Key" Type="Edm.Guid"/></EntityType>'
            .'<EntityType Name="AccumulationRegister_Продажи"><Property Name="Recorder" Type="Edm.String"/></EntityType>'
            .'<EntityType Name="AccumulationRegister_Продажи_RecordType"><Property Name="Номенклатура_Key" Type="Edm.Guid"/><Property Name="Сумма" Type="Edm.Decimal"/></EntityType>'
            .'<EntityContainer Name="Container"><EntitySet Name="Catalog_Номенклатура" EntityType="StandardODATA.Catalog_Номенклатура"/>'
            .'<EntitySet Name="AccumulationRegister_Продажи" EntityType="StandardODATA.AccumulationRegister_Продажи"/>'
            .'<EntitySet Name="AccumulationRegister_Продажи_RecordType" EntityType="StandardODATA.AccumulationRegister_Продажи_RecordType"/>',
            FakeOneCBase::METADATA,
        );

        Http::fake(function (Request $request) use ($metadata, $currencyCode, $keys, $nested) {
            $url = urldecode($request->url());
            $rows = match (true) {
                str_contains($url, '$metadata') => null,
                str_contains($url, 'Catalog_Валюты') => [['Ref_Key' => self::CURRENCY, 'Code' => $currencyCode]],
                str_contains($url, "StartPeriod=datetime'2026-08-02") => array_map(fn (string $key): array => ['Номенклатура_Key' => $key, 'СуммаTurnover' => 120.5], $keys),
                str_contains($url, 'Turnovers') => array_map(fn (string $key): array => ['Номенклатура_Key' => $key, 'СуммаTurnover' => 60], $keys),
                str_contains($url, 'Catalog_Номенклатура') && str_contains($url, 'Parent_Key') => [...array_map(fn (string $key): array => ['Ref_Key' => $key, 'Parent_Key' => self::GROUP, 'Description' => 'Товар'], array_filter($keys, fn (string $key): bool => str_contains($url, $key))), ['Ref_Key' => self::GROUP, 'Parent_Key' => $nested ? self::ROOT : '00000000-0000-0000-0000-000000000000', 'Description' => 'Инструменты'], ['Ref_Key' => self::ROOT, 'Description' => 'Каталог']],
                str_contains($url, 'Catalog_Номенклатура') => array_map(fn (string $key): array => ['Ref_Key' => $key, 'Description' => 'Товар'], $keys),
                default => [],
            };

            return $rows === null ? Http::response($metadata) : Http::response(['value' => $rows]);
        });
    }

    private function compare(string $groupBy = 'group'): TestResponse
    {
        return $this->getJson('/cabinet/finance/sales/comparison?'.http_build_query([
            'integration_id' => $this->integration->id, 'from' => '2026-08-02', 'to' => '2026-08-02',
            'currency_key' => self::CURRENCY, 'section' => 'products', 'group_by' => $groupBy,
        ]));
    }

    public function test_product_groups_come_from_the_sales_register_in_one_read_per_period_without_reading_documents(): void
    {
        $this->fakeBase('643');

        $this->compare()->assertOk()
            ->assertJsonPath('product_groups.up.0.name', 'Инструменты')
            ->assertJsonPath('product_groups.up.0.current_amount', '120.50')
            ->assertJsonPath('product_groups.up.0.change_amount', '60.50');
        Http::assertNotSent(fn (Request $request): bool => str_contains(urldecode($request->url()), 'Document_'));
        Http::assertSent(fn (Request $request): bool => str_contains(urldecode($request->url()), "Dimensions='Номенклатура'"));
    }

    public function test_group_rankings_show_ancestry_and_product_rankings_show_items(): void
    {
        $this->fakeBase('643', nested: true);

        $this->compare()->assertOk()->assertJsonPath('product_groups.up.0.name', 'Каталог → Инструменты');
        $this->compare('product')->assertOk()
            ->assertJsonPath('products.up.0.name', 'Товар')
            ->assertJsonPath('products.up.0.key', self::PRODUCT)
            ->assertJsonPath('products.up.0.change_amount', '60.50');
    }

    public function test_a_currency_other_than_the_ruble_is_read_from_the_documents_as_before(): void
    {
        $this->fakeBase('978');

        $this->compare()->assertOk();
        Http::assertNotSent(fn (Request $request): bool => str_contains(urldecode($request->url()), 'Turnovers'));
        Http::assertSent(fn (Request $request): bool => str_contains(urldecode($request->url()), 'Document_РеализацияТоваровУслуг'));
    }

    public function test_many_products_are_looked_up_in_small_batches_and_their_groups_are_remembered(): void
    {
        $this->fakeBase('643', 60);

        $this->compare()->assertOk()
            ->assertJsonPath('product_groups.up.0.name', 'Инструменты')
            ->assertJsonPath('product_groups.up.0.current_amount', '7230.00');
        $lookups = Http::recorded(fn (Request $request): bool => str_contains(urldecode($request->url()), '$select=Ref_Key,Parent_Key'));

        $this->assertCount(3, $lookups);
        $lookups->each(fn (array $pair) => $this->assertLessThanOrEqual(20, substr_count(urldecode($pair[0]->url()), 'Ref_Key eq guid')));
        $this->compare()->assertOk();
        $this->assertCount(3, Http::recorded(fn (Request $request): bool => str_contains(urldecode($request->url()), '$select=Ref_Key,Parent_Key')));
    }

    public function test_a_slow_catalog_is_resolved_gradually_and_the_covered_share_is_reported(): void
    {
        config(['services.onec.query_concurrency' => 1, 'services.onec.product_groups_budget' => 0]);
        $this->fakeBase('643', 60);

        $this->compare()->assertOk()->assertJsonPath('product_groups.coverage_percent', 33);
        $this->compare()->assertOk()->assertJsonPath('product_groups.coverage_percent', 66);
        $this->compare()->assertOk()->assertJsonPath('product_groups.coverage_percent', 100);
    }
}
