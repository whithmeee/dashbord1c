<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MonthCloseTurnoverTest extends TestCase
{
    use RefreshDatabase;

    private const RUB = 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa';

    private const USD = 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb';

    private const COMPANY = 'cccccccc-cccc-cccc-cccc-cccccccccccc';

    private const OTHER_COMPANY = 'dddddddd-dddd-dddd-dddd-dddddddddddd';

    private const CUSTOMER = 'eeeeeeee-eeee-eeee-eeee-eeeeeeeeeeee';

    private Integration $integration;

    protected function setUp(): void
    {
        parent::setUp();
        $company = Company::factory()->create();
        $this->integration = Integration::factory()->for($company)->create(['odata_url' => 'https://month.test/odata']);
        $this->actingAs($company, 'company');
        config(['services.onec.month_close_payment_threshold' => 100]);
    }

    #[DataProvider('profiles')]
    public function test_matches_bank_and_cash_payments_in_the_same_currency_and_group(
        string $sale, string $bank, string $cash, string $currency, string $operation, bool $unf,
    ): void {
        $red = $unf ? ['ВидОперации' => 'ПродажаПокупателю'] : [];
        $this->base([
            $sale => [
                $this->row('rub-sale', 500, $red),
                $this->row('usd-zero', 0, ['ВалютаДокумента_Key' => self::USD] + $red),
                $this->row('usd-sale', 800, ['ВалютаДокумента_Key' => self::USD] + $red),
                $this->row('draft', 1000, ['Posted' => false] + $red),
            ],
            $bank => [
                $this->row('bank', 200, [$currency => self::RUB, 'ВидОперации' => $operation]),
                $this->row('different-org', 900, [$currency => self::USD, 'Организация_Key' => self::OTHER_COMPANY, 'ВидОперации' => $operation]),
                $this->row('other-op', 900, [$currency => self::USD, 'ВидОперации' => 'Прочее']),
            ],
            $cash => [
                $this->row('cash', 200, [$currency => self::RUB, 'ВидОперации' => $operation]),
                $this->row('usd-cash', 100, [$currency => self::USD, 'ВидОперации' => $operation]),
                $this->row('draft-payment', 900, [$currency => self::USD, 'ВидОперации' => $operation, 'Posted' => false]),
            ],
        ], [$sale => ['ВалютаДокумента_Key', ...array_keys($red)], $bank => [$currency, 'ВидОперации'], $cash => [$currency, 'ВидОперации']]);

        $this->fetch()->assertOk()
            ->assertJsonFragment(['key' => 'unpaid_sales', 'count' => 1, 'status' => 'warning'])
            ->assertJsonPath('documents_total', 10)
            ->assertJsonPath('documents_flagged', 4)
            ->assertJsonPath('readiness', 60);
        $this->fetch('/checks/unpaid_sales')->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('items.0.counterparty', 'Покупатель')
            ->assertJsonPath('items.0.organization', 'Организация')
            ->assertJsonPath('items.0.currency', 'USD')
            ->assertJsonPath('items.0.shipped', 800)
            ->assertJsonPath('items.0.paid', 100)
            ->assertJsonPath('items.0.difference', 700);
        Http::assertNotSent(fn (Request $request): bool => $request->method() !== 'GET');

        config(['services.onec.month_close_payment_threshold' => 700]);
        $this->fetch()->assertJsonFragment(['key' => 'unpaid_sales', 'count' => 1, 'status' => 'warning']);
        $this->fetch(query: ['refresh' => 1])->assertJsonFragment(['key' => 'unpaid_sales', 'count' => 0, 'status' => 'ok']);
    }

    public function test_disables_reconciliation_when_a_required_payment_source_is_missing(): void
    {
        $this->base([], ['Document_РасходнаяНакладная' => ['ВалютаДокумента_Key', 'ВидОперации'], 'Document_ПоступлениеНаСчет' => ['ВалютаДенежныхСредств_Key', 'ВидОперации']]);
        $this->fetch()->assertOk()->assertJsonCount(4, 'checks');
        $this->fetch('/checks/unpaid_sales')->assertNotFound();
    }

    public function test_unpaid_sales_include_bank_and_cash_payments_with_typed_counterparties(): void
    {
        $sale = 'Document_РеализацияТоваровУслуг';
        $bank = 'Document_ПоступлениеНаРасчетныйСчет';
        $cash = 'Document_ПриходныйКассовыйОрдер';
        $payment = [
            'Контрагент_Key' => null,
            'Контрагент' => self::CUSTOMER,
            'Контрагент_Type' => 'StandardODATA.Catalog_Контрагенты',
            'ВидОперации' => 'ОплатаПокупателя',
        ];
        $paymentFields = ['Контрагент', 'Контрагент_Type', 'ВалютаДокумента_Key', 'ВидОперации'];
        $this->base([
            $sale => [$this->row('sale', 800)],
            $bank => [$this->row('bank', 200, $payment)],
            $cash => [$this->row('cash', 100, $payment)],
        ], [$sale => ['ВалютаДокумента_Key'], $bank => $paymentFields, $cash => $paymentFields]);

        $this->fetch('/checks/unpaid_sales')->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('items.0.paid', 300)
            ->assertJsonPath('items.0.difference', 500);
        Http::assertSent(fn (Request $request): bool => str_contains(urldecode($request->url()), $bank)
            && str_contains(urldecode($request->url()), 'Контрагент,Контрагент_Type'));
        Http::assertSent(fn (Request $request): bool => str_contains(urldecode($request->url()), $cash)
            && str_contains(urldecode($request->url()), 'Контрагент,Контрагент_Type'));
    }

    public function test_unf_includes_service_acts_and_excludes_supplier_returns(): void
    {
        $currency = 'ВалютаДенежныхСредств_Key';
        $this->base([
            'Document_РасходнаяНакладная' => [$this->row('return', 500, ['ВидОперации' => 'ВозвратПоставщику'])],
            'Document_АктВыполненныхРабот' => [$this->row('act', 600)],
        ], [
            'Document_РасходнаяНакладная' => ['ВалютаДокумента_Key', 'ВидОперации'],
            'Document_АктВыполненныхРабот' => ['ВалютаДокумента_Key'],
            'Document_ПоступлениеНаСчет' => [$currency, 'ВидОперации'],
            'Document_ПоступлениеВКассу' => [$currency, 'ВидОперации'],
        ]);
        $this->fetch()->assertOk()->assertJsonPath('documents_flagged', 1);
        $this->fetch('/checks/unpaid_sales')->assertJsonPath('items.0.shipped', 600);
    }

    public static function profiles(): array
    {
        return [
            'unf' => ['Document_РасходнаяНакладная', 'Document_ПоступлениеНаСчет', 'Document_ПоступлениеВКассу', 'ВалютаДенежныхСредств_Key', 'ОтПокупателя', true],
            'accounting' => ['Document_РеализацияТоваровУслуг', 'Document_ПоступлениеНаРасчетныйСчет', 'Document_ПриходныйКассовыйОрдер', 'ВалютаДокумента_Key', 'ОплатаПокупателя', false],
        ];
    }

    private function base(array $documents, array $fields): void
    {
        $standard = ['Ref_Key', 'Number', 'Date', 'Posted', 'DeletionMark', 'Контрагент_Key', 'Организация_Key', 'СуммаДокумента'];
        $entities = $fields + ['Catalog_Контрагенты' => ['Description'], 'Catalog_Организации' => ['Description'], 'Catalog_Валюты' => ['Description']];
        $types = '';
        $sets = '';
        foreach ($entities as $entity => $extra) {
            $common = in_array('Контрагент_Type', $extra, true) ? array_diff($standard, ['Контрагент_Key']) : $standard;
            $properties = array_map(fn ($field) => "<Property Name=\"{$field}\" Type=\"Edm.String\"/>", [...$common, ...$extra]);
            $types .= "<EntityType Name=\"{$entity}\">".implode('', $properties).'</EntityType>';
            $sets .= "<EntitySet Name=\"{$entity}\" EntityType=\"StandardODATA.{$entity}\"/>";
        }
        $xml = "<Schema Namespace=\"StandardODATA\">{$types}<EntityContainer Name=\"Container\">{$sets}</EntityContainer></Schema>";
        $directories = [
            'Catalog_Контрагенты' => [['Ref_Key' => self::CUSTOMER, 'Description' => 'Покупатель']],
            'Catalog_Организации' => [['Ref_Key' => self::COMPANY, 'Description' => 'Организация']],
            'Catalog_Валюты' => [['Ref_Key' => self::USD, 'Description' => 'USD']],
        ];
        Http::fake(fn (Request $request) => str_contains($request->url(), '$metadata')
            ? Http::response($xml)
            : Http::response(['value' => ($documents + $directories)[basename(urldecode(parse_url($request->url(), PHP_URL_PATH)))] ?? []]));
    }

    private function row(string $key, int $amount, array $extra = []): array
    {
        return $extra + [
            'Ref_Key' => $key,
            'Date' => '2026-09-01T00:00:00',
            'Posted' => true,
            'Контрагент_Key' => self::CUSTOMER,
            'Организация_Key' => self::COMPANY,
            'ВалютаДокумента_Key' => self::RUB,
            'СуммаДокумента' => $amount,
        ];
    }

    private function fetch(string $suffix = '', array $query = []): TestResponse
    {
        return $this->getJson('/api/month-close'.$suffix.'?'.http_build_query($query + ['integration_id' => $this->integration->id, 'month' => '2026-09']));
    }
}
