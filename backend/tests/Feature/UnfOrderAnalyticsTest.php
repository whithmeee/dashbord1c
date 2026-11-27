<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class UnfOrderAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private const ORDER = 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa';

    private const SALE = 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb';

    private const PRODUCT = 'cccccccc-cccc-cccc-cccc-cccccccccccc';

    private const BRAND = 'dddddddd-dddd-dddd-dddd-dddddddddddd';

    private const RUB = 'eeeeeeee-eeee-eeee-eeee-eeeeeeeeeeee';

    public function test_reads_sales_and_manufacturer_quantity_for_the_owners_unf_order(): void
    {
        $company = Company::factory()->create();
        $integration = Integration::factory()->for($company)->create();
        $other = Integration::factory()->create();
        $this->actingAs($company, 'company');
        Http::fake(fn (Request $request) => $this->oneC($request));

        $this->getJson($this->url($other))->assertNotFound();
        Http::assertNothingSent();
        $this->getJson($this->url($integration))->assertOk()
            ->assertJsonPath('manufacturer_available', true)
            ->assertJsonPath('orders.0.department', 'Опт')
            ->assertJsonPath('orders.0.manager', 'Анна')
            ->assertJsonPath('orders.0.sales_amount', '1000.00')
            ->assertJsonPath('orders.0.expected_profit', null)
            ->assertJsonPath('orders.0.realized_profit', '1000.00')
            ->assertJsonPath('orders.0.manufacturer_quantity', '3.00')
            ->assertJsonPath('next_offset', null);
        Http::assertSent(fn (Request $request) => str_contains(
            rawurldecode($request->url()), "Заказ eq cast(guid'".self::ORDER."', 'Document_ЗаказПокупателя')",
        ));
    }

    private function url(Integration $integration): string
    {
        return '/cabinet/finance/sales/orders?'.http_build_query([
            'integration_id' => $integration->id,
            'from' => '2026-10-01',
            'to' => '2026-10-31',
            'currency_key' => self::RUB,
            'brand' => 'Merida',
        ]);
    }

    private function oneC(Request $request)
    {
        $entity = rawurldecode(basename(parse_url($request->url(), PHP_URL_PATH)));
        if ($entity === '$metadata') {
            return Http::response($this->metadata());
        }

        return Http::response(['value' => match ($entity) {
            'Document_ЗаказПокупателя' => [[
                'Ref_Key' => self::ORDER, 'Date' => '2026-10-01T09:00:00', 'Number' => '1',
                'СуммаДокумента' => '1000', 'СостояниеЗаказа' => 'done',
                'СтруктурнаяЕдиницаПродажи_Key' => 'department', 'Ответственный_Key' => 'manager',
            ]],
            'Catalog_СостоянияЗаказовПокупателей' => [['Ref_Key' => 'done', 'Description' => 'Завершён']],
            'Catalog_СтруктурныеЕдиницы' => [['Ref_Key' => 'department', 'Description' => 'Опт']],
            'Catalog_Сотрудники' => [['Ref_Key' => 'manager', 'Description' => 'Анна']],
            'Catalog_Контрагенты' => [['Ref_Key' => self::BRAND]],
            'Catalog_Номенклатура' => [['Ref_Key' => self::PRODUCT]],
            'Document_РасходнаяНакладная' => [[
                'Ref_Key' => self::SALE, 'Заказ' => self::ORDER, 'Заказ_Type' => 'StandardODATA.Document_ЗаказПокупателя',
                'ВалютаДокумента_Key' => self::RUB, 'СуммаДокумента' => '1000', 'Posted' => true,
            ]],
            'Document_РасходнаяНакладная_Запасы' => [[
                'Ref_Key' => self::SALE, 'LineNumber' => 1, 'ЗаказПокупателя_Key' => self::ORDER,
                'Всего' => '1000', 'Номенклатура_Key' => self::PRODUCT, 'Количество' => '3',
            ]],
            default => [],
        }]);
    }

    private function metadata(): string
    {
        $entities = [
            'Document_ЗаказПокупателя' => ['СтруктурнаяЕдиницаПродажи_Key', 'Ответственный_Key', 'СостояниеЗаказа'],
            'Catalog_СтруктурныеЕдиницы' => [],
            'Catalog_Сотрудники' => [],
            'Catalog_СостоянияЗаказовПокупателей' => [],
            'Document_РасходнаяНакладная_Запасы' => ['ЗаказПокупателя_Key'],
            'Catalog_Контрагенты' => [],
            'Catalog_Номенклатура' => ['Производитель_Key'],
        ];
        $types = '';
        $sets = '';
        foreach ($entities as $entity => $fields) {
            $properties = implode('', array_map(fn (string $field): string => "<Property Name=\"{$field}\" Type=\"Edm.String\"/>", $fields));
            $types .= "<EntityType Name=\"{$entity}\">{$properties}</EntityType>";
            $sets .= "<EntitySet Name=\"{$entity}\" EntityType=\"StandardODATA.{$entity}\"/>";
        }

        return "<Schema>{$types}<EntityContainer>{$sets}</EntityContainer></Schema>";
    }
}
