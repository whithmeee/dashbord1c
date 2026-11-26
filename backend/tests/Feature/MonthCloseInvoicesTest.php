<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class MonthCloseInvoicesTest extends TestCase
{
    use RefreshDatabase;

    private Integration $integration;

    protected function setUp(): void
    {
        parent::setUp();
        $company = Company::factory()->create();
        $this->integration = Integration::factory()->for($company)->create(['odata_url' => 'https://invoices.test/odata']);
        $this->actingAs($company, 'company');
    }

    public function test_accounting_sale_without_an_outgoing_invoice_is_reported(): void
    {
        $this->base('Document_РеализацияТоваровУслуг', 'Document_СчетФактураВыданный', [
            'Document_РеализацияТоваровУслуг' => [
                $this->sale('invoiced'),
                $this->sale('bare'),
                $this->sale('draft', ['Posted' => false]),
            ],
            'Document_СчетФактураВыданный' => [$this->invoice('inv-1', ['INVOICED'])],
        ]);

        $this->fetch()->assertOk()
            ->assertJsonFragment(['key' => 'no_invoice', 'count' => 1, 'status' => 'warning']);
        $this->fetch('/checks/no_invoice')->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('items.0.ref_key', 'bare')
            ->assertJsonPath('items.0.entity_label', 'Реализация товаров и услуг')
            ->assertJsonPath('items.0.message', 'Для проведённого документа нет счёта-фактуры.');
        Http::assertNotSent(fn (Request $request): bool => $request->method() !== 'GET');
    }

    public function test_unf_checks_sales_and_acts_but_not_supplier_returns(): void
    {
        $this->base('Document_РасходнаяНакладная', 'Document_СчетФактура', [
            'Document_РасходнаяНакладная' => [
                $this->sale('sale-ok', ['ВидОперации' => 'ПродажаПокупателю']),
                $this->sale('sale-bare', ['ВидОперации' => 'ПродажаПокупателю']),
                $this->sale('return', ['ВидОперации' => 'ВозвратПоставщику']),
            ],
            'Document_АктВыполненныхРабот' => [$this->sale('act-bare')],
            'Document_СчетФактура' => [$this->invoice('inv-1', ['sale-ok'])],
        ], ['Document_АктВыполненныхРабот']);

        $this->fetch('/checks/no_invoice')->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('items.0.ref_key', 'sale-bare')
            ->assertJsonPath('items.1.ref_key', 'act-bare');
    }

    public function test_check_is_skipped_when_the_month_has_no_invoices_at_all(): void
    {
        $this->base('Document_РеализацияТоваровУслуг', 'Document_СчетФактураВыданный', [
            'Document_РеализацияТоваровУслуг' => [$this->sale('bare')],
        ]);

        $this->fetch()->assertOk()->assertJsonMissing(['key' => 'no_invoice']);
        $this->fetch('/checks/no_invoice')->assertNotFound();
    }

    public function test_check_is_skipped_when_the_base_does_not_publish_invoices(): void
    {
        $this->base('Document_РеализацияТоваровУслуг', null, [
            'Document_РеализацияТоваровУслуг' => [$this->sale('bare')],
        ]);

        $this->fetch()->assertOk()->assertJsonMissing(['key' => 'no_invoice']);
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $documents
     * @param  list<string>  $extraEntities
     */
    private function base(string $sale, ?string $invoice, array $documents, array $extraEntities = []): void
    {
        $standard = ['Ref_Key', 'Number', 'Date', 'Posted', 'DeletionMark', 'Контрагент_Key', 'СуммаДокумента', 'ВидОперации'];
        $entities = [$sale => $standard];
        foreach ($extraEntities as $entity) {
            $entities[$entity] = $standard;
        }
        if ($invoice !== null) {
            $entities[$invoice] = ['Ref_Key', 'Date', 'Posted', 'DeletionMark', 'ДокументыОснования'];
        }
        $types = '';
        $sets = '';
        foreach ($entities as $entity => $fields) {
            $properties = array_map(fn ($field) => "<Property Name=\"{$field}\" Type=\"Edm.String\"/>", $fields);
            $types .= "<EntityType Name=\"{$entity}\">".implode('', $properties).'</EntityType>';
            $sets .= "<EntitySet Name=\"{$entity}\" EntityType=\"StandardODATA.{$entity}\"/>";
        }
        $xml = "<Schema Namespace=\"StandardODATA\">{$types}<EntityContainer Name=\"Container\">{$sets}</EntityContainer></Schema>";

        Http::fake(fn (Request $request) => str_contains($request->url(), '$metadata')
            ? Http::response($xml)
            : Http::response(['value' => $documents[basename(urldecode(parse_url($request->url(), PHP_URL_PATH)))] ?? []]));
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function sale(string $key, array $extra = []): array
    {
        return $extra + [
            'Ref_Key' => $key,
            'Number' => $key,
            'Date' => '2026-09-10T00:00:00',
            'Posted' => true,
            'СуммаДокумента' => 100,
        ];
    }

    /**
     * @param  list<string>  $basis
     * @return array<string, mixed>
     */
    private function invoice(string $key, array $basis): array
    {
        return [
            'Ref_Key' => $key,
            'Date' => '2026-09-11T00:00:00',
            'Posted' => true,
            'ДокументыОснования' => array_map(fn (string $document) => ['ДокументОснование' => $document], $basis),
        ];
    }

    private function fetch(string $suffix = ''): TestResponse
    {
        return $this->getJson('/api/month-close'.$suffix.'?'.http_build_query(['integration_id' => $this->integration->id, 'month' => '2026-09']));
    }
}
