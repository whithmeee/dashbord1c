<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FakeAccountingBase;
use Tests\TestCase;

class UnfTaxInvoiceTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('invoices')]
    public function test_unf_invoice_is_written_unposted_with_its_matched_basis(string $kind, string $invoice, string $basis, array $link): void
    {
        $id = $this->upload($kind, [
            $basis => [['Ref_Key' => 'basis-1', 'Number' => '77', 'Date' => '2026-11-09T00:00:00', 'Posted' => true]],
        ])->assertAccepted()
            ->assertJsonPath('kind.requires_basis', true)
            ->assertJsonPath('kind.correction', false)
            ->assertJsonPath('ready', true)
            ->assertJsonPath('data.base_document.ref_key', 'basis-1')
            ->json('id');

        $this->postJson("/api/documents/{$id}/write")->assertOk()->assertJsonPath('status', 'written');
        [$request] = Http::recorded(fn (Request $request): bool => $request->method() === 'POST'
            && str_contains(urldecode($request->url()), $invoice.'?'))->sole();
        $payload = $request->data();
        $this->assertFalse($payload['Posted']);
        $this->assertSame($link, array_intersect_key($payload, $link));
    }

    public function test_an_invoice_without_a_matching_basis_cannot_be_written(): void
    {
        $id = $this->upload('factura_in', [])->assertAccepted()
            ->assertJsonPath('ready', false)
            ->assertJsonPath('data.base_document.match', 'missing')
            ->json('id');

        $this->postJson("/api/documents/{$id}/write")->assertUnprocessable();
        Http::assertNotSent(fn (Request $request): bool => $request->method() === 'POST'
            && str_contains(urldecode($request->url()), 'Document_СчетФактураПолученный?'));
    }

    private function upload(string $kind, array $bases): TestResponse
    {
        $company = Company::factory()->create();
        $integration = Integration::factory()->for($company)->create();
        $this->actingAs($company, 'company');
        FakeAccountingBase::fake([
            'type' => $kind,
            'items' => [],
            'vat_total' => 200,
            'base_document' => ['number' => '77', 'date' => '2026-11-09'],
        ] + FakeAccountingBase::DOCUMENT, [
            'Catalog_Контрагенты' => [['Ref_Key' => 'supplier-1', 'Description' => 'Ромашка']],
            'Catalog_Организации' => [['Ref_Key' => 'org-1', 'Description' => 'Наш']],
        ] + $bases, $this->metadata());

        return $this->post('/api/documents', [
            'integration_id' => $integration->id,
            'file' => FakeAccountingBase::file(),
        ], ['Accept' => 'application/json']);
    }

    public static function invoices(): array
    {
        return [
            'received' => ['factura_in', 'Document_СчетФактураПолученный', 'Document_ПриходнаяНакладная', [
                'ВидОперации' => 'Поступление',
                'НомерВходящегоДокумента' => '418',
                'ДатаВходящегоДокумента' => '2026-11-10T00:00:00',
                'ДокументОснование' => 'basis-1',
                'ДокументОснование_Type' => 'StandardODATA.Document_ПриходнаяНакладная',
                'ДокументыОснования' => [[
                    'LineNumber' => '1',
                    'ДокументОснование' => 'basis-1',
                    'ДокументОснование_Type' => 'StandardODATA.Document_ПриходнаяНакладная',
                ]],
            ]],
            'issued for services' => ['factura_out', 'Document_СчетФактура', 'Document_АктВыполненныхРабот', [
                'ВидОперации' => 'Продажа',
                'ДокументОснование' => 'basis-1',
                'ДокументОснование_Type' => 'StandardODATA.Document_АктВыполненныхРабот',
                'ДокументыОснования' => [[
                    'LineNumber' => '1',
                    'ДокументОснование' => 'basis-1',
                    'ДокументОснование_Type' => 'StandardODATA.Document_АктВыполненныхРабот',
                ]],
            ]],
        ];
    }

    private function metadata(): string
    {
        $metadata = preg_replace('~<EntityType Name="Document_ПоступлениеТоваровУслуг">.*?</EntityType>~s', '', FakeAccountingBase::METADATA);
        $metadata = str_replace('<EntitySet Name="Document_ПоступлениеТоваровУслуг" EntityType="StandardODATA.Document_ПоступлениеТоваровУслуг"/>', '', $metadata);
        $document = [
            'Ref_Key' => 'Edm.Guid', 'Number' => 'Edm.String', 'Date' => 'Edm.DateTime',
            'Posted' => 'Edm.Boolean', 'DeletionMark' => 'Edm.Boolean',
            'Организация_Key' => 'Edm.Guid', 'Контрагент_Key' => 'Edm.Guid',
        ];
        $invoice = $document + ['ВидОперации' => 'Edm.String', 'ДокументОснование' => 'Edm.String'];
        $entities = [
            'Catalog_СтавкиНДС' => ['Ref_Key' => 'Edm.Guid'],
            'Document_ПриходнаяНакладная' => $document + ['ВидОперации' => 'Edm.String'],
            'Document_АктВыполненныхРабот' => $document,
            'Document_СчетФактура' => $invoice + [
                'ДокументыОснования' => 'Collection(StandardODATA.Document_СчетФактура_ДокументыОснования_RowType)',
            ],
            'Document_СчетФактураПолученный' => $invoice + [
                'ДокументыОснования' => 'Collection(StandardODATA.Document_СчетФактураПолученный_ДокументыОснования_RowType)',
                'НомерВходящегоДокумента' => 'Edm.String', 'ДатаВходящегоДокумента' => 'Edm.DateTime',
            ],
        ];
        $types = '';
        $sets = '';
        foreach ($entities as $entity => $fields) {
            $properties = '';
            foreach ($fields as $name => $type) {
                $properties .= "<Property Name=\"{$name}\" Type=\"{$type}\"/>";
            }
            $types .= "<EntityType Name=\"{$entity}\">{$properties}</EntityType>";
            $sets .= "<EntitySet Name=\"{$entity}\" EntityType=\"StandardODATA.{$entity}\"/>";
        }

        return str_replace(
            ['<EntityContainer Name="Container">', '</EntityContainer>'],
            [$types.'<EntityContainer Name="Container">', $sets.'</EntityContainer>'],
            $metadata,
        );
    }
}
