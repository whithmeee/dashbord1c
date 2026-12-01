<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FakeOneCBase;
use Tests\TestCase;

class SalesComparisonTest extends TestCase
{
    use RefreshDatabase;

    public function test_compares_equal_days_in_the_same_currency_and_includes_buyers_who_stopped_buying(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 12));
        $company = Company::factory()->create();
        $integration = Integration::factory()->for($company)->create();
        $this->actingAs($company, 'company');
        Http::fake(function (Request $request) {
            $url = urldecode($request->url());
            if (str_contains($url, '$metadata')) {
                return Http::response(FakeOneCBase::METADATA);
            }

            $rows = match (true) {
                str_contains($url, 'Catalog_Контрагенты') => [
                    ['Ref_Key' => 'new', 'Description' => 'Новый покупатель'],
                    ['Ref_Key' => 'lost', 'Description' => 'Перестал покупать'],
                ],
                str_contains($url, "Date ge datetime'2026-10-20") => [$this->sale('old', '2026-10-31', 'lost', 100)],
                str_contains($url, "Date ge datetime'2026-11-01") => [
                    $this->sale('new', '2026-11-12', 'new', 150),
                    $this->sale('foreign', '2026-11-12', 'new', 900, 'eur'),
                ],
                default => [],
            };

            return Http::response(['value' => $rows]);
        });

        $url = '/cabinet/finance/sales/comparison?'.http_build_query([
            'integration_id' => $integration->id, 'from' => '2026-11-01', 'to' => '2026-11-30', 'currency_key' => 'rub',
        ]);
        $this->getJson($url)->assertOk()
            ->assertJsonPath('current_period', ['from' => '2026-11-01', 'to' => '2026-11-12'])
            ->assertJsonPath('previous_period', ['from' => '2026-10-20', 'to' => '2026-10-31'])
            ->assertJsonPath('change_amount', '50.00')
            ->assertJsonPath('change_percent', '50.00')
            ->assertJsonPath('buyers.up.0.name', 'Новый покупатель')
            ->assertJsonPath('buyers.up.0.change_percent', null)
            ->assertJsonPath('buyers.down.0.name', 'Перестал покупать')
            ->assertJsonPath('buyers.down.0.change_amount', '-100.00');
        Http::assertSent(fn (Request $request) => str_contains(urldecode($request->url()), "Date le datetime'2026-11-12T23:59:59'"));
        Http::assertNotSent(fn (Request $request) => str_contains(urldecode($request->url()), '$metadata'));
        $this->getJson($url)->assertOk()->assertJsonPath('change_amount', '50.00');
        $this->assertCount(2, Http::recorded(fn (Request $request) => str_contains(urldecode($request->url()), 'Document_РеализацияТоваровУслуг')));
    }

    private function sale(string $key, string $date, string $buyer, int $amount, string $currency = 'rub'): array
    {
        return ['Ref_Key' => $key, 'Date' => $date.'T12:00:00',
            'Контрагент_Key' => $buyer, 'ВалютаДокумента_Key' => $currency, 'СуммаДокумента' => $amount];
    }

    #[DataProvider('profiles')]
    public function test_compares_product_groups_from_the_sales_lines(string $entity, string $part, array $current, array $previous): void
    {
        $this->travelTo(now()->setDate(2026, 8, 3));
        $product = 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa';
        $group = 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb';
        $company = Company::factory()->create();
        $integration = Integration::factory()->for($company)->create();
        $this->actingAs($company, 'company');
        $metadata = str_replace(
            ['Document_РеализацияТоваровУслуг', '<EntityContainer Name="Container">', '<Property Name="СуммаДокумента" Type="Edm.Decimal"/>'],
            [
                $entity,
                '<EntityType Name="Catalog_Номенклатура"><Property Name="Parent_Key" Type="Edm.Guid"/></EntityType>'
                .'<EntityContainer Name="Container"><EntitySet Name="Catalog_Номенклатура" EntityType="StandardODATA.Catalog_Номенклатура"/>',
                '<Property Name="СуммаДокумента" Type="Edm.Decimal"/><Property Name="СуммаВключаетНДС" Type="Edm.Boolean"/>'
                .'<Property Name="'.$part.'" Type="Collection(StandardODATA.Sale_RowType)"/>',
            ],
            FakeOneCBase::METADATA,
        );
        Http::fake(function (Request $request) use ($entity, $part, $product, $group, $metadata, $current, $previous) {
            $url = urldecode($request->url());
            if (str_contains($url, '$metadata')) {
                return Http::response($metadata);
            }
            $rows = match (true) {
                str_contains($url, 'Catalog_Номенклатура') && str_contains($url, $product) => [['Ref_Key' => $product, 'Parent_Key' => $group, 'Description' => 'Дрель']],
                str_contains($url, 'Catalog_Номенклатура') => [['Ref_Key' => $group, 'Description' => 'Инструменты']],
                str_contains($url, $entity) && str_contains($url, '2026-08-02') => [
                    $this->sale('new', '2026-08-02', 'buyer', 120) + ['СуммаВключаетНДС' => false, $part => [$current + ['Номенклатура_Key' => $product]]],
                ],
                str_contains($url, $entity) => [
                    $this->sale('old', '2026-08-01', 'buyer', 60) + ['СуммаВключаетНДС' => false, $part => [$previous + ['Номенклатура_Key' => $product]]],
                ],
                default => [],
            };

            return Http::response(['value' => $rows]);
        });

        $url = '/cabinet/finance/sales/comparison?'.http_build_query([
            'integration_id' => $integration->id, 'from' => '2026-08-02', 'to' => '2026-08-02', 'currency_key' => 'rub',
            'section' => 'products',
        ]);

        $this->getJson($url)->assertOk()->assertJsonPath('product_groups.up.0.name', 'Инструменты')
            ->assertJsonPath('product_groups.up.0.current_amount', '120.00')
            ->assertJsonPath('product_groups.up.0.change_amount', '60.00');
        $this->getJson($url.'&group_by=product')->assertOk()
            ->assertJsonPath('products.up.0.name', 'Дрель')
            ->assertJsonPath('products.up.0.change_amount', '60.00');
        Http::assertSent(fn (Request $request) => str_contains(urldecode($request->url()), "DeletionMark,{$part},СуммаВключаетНДС"));
    }

    public static function profiles(): array
    {
        return [
            'accounting' => ['Document_РеализацияТоваровУслуг', 'Товары', ['Сумма' => 100, 'СуммаНДС' => 20], ['Сумма' => 50, 'СуммаНДС' => 10]],
            'unf' => ['Document_РасходнаяНакладная', 'Запасы', ['Всего' => 120], ['Всего' => 60]],
        ];
    }

    #[DataProvider('reportMonths')]
    public function test_the_sales_report_accepts_one_month_and_one_year(int $months, string $from): void
    {
        $company = Company::factory()->create();
        $integration = Integration::factory()->for($company)->create();
        $this->actingAs($company, 'company');
        Http::fake(fn (Request $request) => Http::response([
            'value' => str_contains(urldecode($request->url()), 'Document_РеализацияТоваровУслуг')
                ? [$this->sale('sale', '2026-11-12', 'buyer', 100)] : [],
        ]));

        $this->getJson("/cabinet/finance/sales?integration_id={$integration->id}&months={$months}")
            ->assertOk()->assertJsonPath('period.from', $from)
            ->assertJsonPath('period.to', '2026-11-30')
            ->assertJsonCount($months, 'monthly');
    }

    public static function reportMonths(): array
    {
        return [[1, '2026-11-01'], [12, '2025-12-01']];
    }
}
