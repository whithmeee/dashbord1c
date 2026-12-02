<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FakeAccountingBase;
use Tests\TestCase;

class UnfPaymentInvoiceTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('directions')]
    public function test_a_pdf_payment_invoice_survives_an_organization_read_failure_and_writes_stock_rows(
        bool $outgoing,
        string $type,
        string $entity,
    ): void {
        $company = Company::factory()->create();
        $integration = Integration::factory()->for($company)->create();
        $this->actingAs($company, 'company');
        $this->fakeUnf($outgoing);

        $id = $this->post('/api/documents', [
            'integration_id' => $integration->id,
            'file' => FakeAccountingBase::textPdf('Invoice for payment No. 418 of 10.11.2026. Supplier and customer. Total 1200.'),
        ], ['Accept' => 'application/json'])
            ->assertAccepted()
            ->assertJsonPath('data.type', $type)
            ->assertJsonPath('kind.has_items', true)
            ->assertJsonPath('data.buyer.ref_key', 'our-org')
            ->assertJsonPath('ready', true)
            ->json('id');

        $this->postJson("/api/documents/{$id}/write")->assertOk()->assertJsonPath('status', 'written');

        [$request] = Http::recorded(fn (Request $request): bool => $request->method() === 'POST'
            && str_contains(urldecode($request->url()), $entity.'?'))->sole();
        $this->assertFalse($request['Posted']);
        $this->assertSame('our-org', $request['Организация_Key']);
        $this->assertSame('item-1', $request['Запасы'][0]['Номенклатура_Key']);
        $this->assertSame(1200.0, (float) $request['Запасы'][0]['Всего']);
        $this->assertSame($outgoing ? null : '418', $request->data()['НомерВходящегоДокумента'] ?? null);
    }

    public static function directions(): array
    {
        return [
            'supplier invoice' => [false, 'invoice', 'Document_СчетНаОплатуПоставщика'],
            'customer invoice' => [true, 'invoice_out', 'Document_СчетНаОплату'],
        ];
    }

    private function fakeUnf(bool $outgoing): void
    {
        $metadata = $this->metadata();
        $own = ['name' => 'Наша организация', 'inn' => '7700000001'];
        $other = ['name' => 'Контрагент', 'inn' => '7700000002'];
        $document = [
            'form' => 'invoice',
            'number' => '418',
            'date' => '2026-11-10',
            'seller' => $outgoing ? $own : $other,
            'buyer' => $outgoing ? $other : $own,
            'items' => [['name' => 'Болт М8', 'quantity' => 10, 'price' => 120, 'amount' => 1200, 'vat_rate' => '20%']],
            'total' => 1200,
            'vat_total' => 200,
        ];
        $failed = false;
        Http::fake(function (Request $request) use ($metadata, $document, &$failed) {
            $url = urldecode($request->url());
            if (str_contains($url, 'Catalog_Организации?') && ! $failed) {
                $failed = true;

                return Http::response('', 500);
            }

            return match (true) {
                str_contains($url, '$metadata') => Http::response($metadata),
                str_contains($url, 'deepseek') => Http::response(['choices' => [['message' => ['content' => json_encode($document)]]]]),
                $request->method() === 'POST' => Http::response(['Ref_Key' => '474940d0-eee7-47dd-a437-f01964766d2f', 'Number' => '001'], 201),
                str_contains($url, 'Catalog_Организации?') => Http::response(['value' => str_contains($url, '7700000001')
                    ? [['Ref_Key' => 'our-org', 'Description' => 'Наша организация']]
                    : []]),
                str_contains($url, 'Catalog_Контрагенты?') => Http::response(['value' => [['Ref_Key' => 'other-party']]]),
                str_contains($url, 'Catalog_Номенклатура?') => Http::response(['value' => [['Ref_Key' => 'item-1', 'Description' => 'Болт М8']]]),
                str_contains($url, 'Catalog_СтавкиНДС?') => Http::response(['value' => [['Ref_Key' => 'vat-20', 'Ставка' => 20, 'НеОблагается' => false]]]),
                default => Http::response(['value' => []]),
            };
        });
    }

    private function metadata(): string
    {
        $metadata = str_replace('ПоступлениеТоваровУслуг', 'ПриходнаяНакладная', FakeAccountingBase::METADATA);
        $metadata = str_replace(
            '<Property Name="СуммаДокумента" Type="Edm.Decimal"/>',
            <<<'XML'
            <Property Name="СуммаДокумента" Type="Edm.Decimal"/>
            <Property Name="Запасы" Type="Collection(StandardODATA.InventoryRow)"/>
            <Property Name="ВидОперации" Type="Edm.String"/>
            <Property Name="СуммаВключаетНДС" Type="Edm.Boolean"/>
            <Property Name="НалогообложениеНДС" Type="Edm.String"/>
            XML,
            $metadata,
        );
        preg_match('/<EntityType Name="Document_ПриходнаяНакладная">.*?<\/EntityType>/s', $metadata, $matches);
        $type = $matches[0];
        $types = '<EntityType Name="Catalog_СтавкиНДС"><Property Name="Ref_Key" Type="Edm.Guid"/></EntityType>';
        $sets = '<EntitySet Name="Catalog_СтавкиНДС" EntityType="StandardODATA.Catalog_СтавкиНДС"/>';
        foreach (['Document_СчетНаОплатуПоставщика', 'Document_СчетНаОплату'] as $entity) {
            $types .= str_replace('Document_ПриходнаяНакладная', $entity, $type);
            $sets .= "<EntitySet Name=\"{$entity}\" EntityType=\"StandardODATA.{$entity}\"/>";
        }

        return str_replace('<EntityContainer Name="Container">', $types.'<EntityContainer Name="Container">'.$sets, $metadata);
    }
}
