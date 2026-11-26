<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeAccountingBase;
use Tests\TestCase;

class UnfDocumentDraftTest extends TestCase
{
    use RefreshDatabase;

    public function test_purchase_is_written_unposted_with_unf_stock_rows_and_vat(): void
    {
        $company = Company::factory()->create();
        $integration = Integration::factory()->for($company)->create();
        $this->actingAs($company, 'company');
        $this->fakeUnf();

        $id = $this->post('/api/documents', [
            'integration_id' => $integration->id,
            'file' => FakeAccountingBase::file(),
        ], ['Accept' => 'application/json'])->assertAccepted()->assertJsonPath('ready', true)->json('id');

        $this->postJson("/api/documents/{$id}/write")
            ->assertOk()
            ->assertJsonPath('status', 'written');

        [$request] = Http::recorded(function (Request $request): bool {
            return $request->method() === 'POST'
                && str_contains(urldecode($request->url()), 'Document_ПриходнаяНакладная');
        })->sole();

        $this->assertFalse($request['Posted']);
        $this->assertSame('ПоступлениеОтПоставщика', $request['ВидОперации']);
        $this->assertSame('contract-1', $request['Договор_Key']);
        $this->assertSame('rub', $request['ВалютаДокумента_Key']);
        $this->assertFalse($request['СуммаВключаетНДС']);
        $row = $request['Запасы'][0];
        $this->assertSame('item-1', $row['Номенклатура_Key']);
        $this->assertSame('vat-20', $row['СтавкаНДС_Key']);
        $this->assertSame(1000.0, (float) $row['Сумма']);
        $this->assertSame(200.0, (float) $row['СуммаНДС']);
        $this->assertSame(1200.0, (float) $row['Всего']);
        Http::assertSent(fn (Request $request): bool => str_contains(urldecode($request->url()), "Owner eq 'supplier-1'"));
    }

    private function fakeUnf(): void
    {
        $metadata = str_replace('ПоступлениеТоваровУслуг', 'ПриходнаяНакладная', FakeAccountingBase::METADATA);
        $metadata = str_replace(
            '<EntityContainer Name="Container">',
            '<EntityType Name="Catalog_СтавкиНДС"><Property Name="Ref_Key" Type="Edm.Guid"/></EntityType>'
            .'<EntityType Name="Catalog_ДоговорыКонтрагентов"><Property Name="Owner" Type="Edm.String"/></EntityType>'
            .'<EntityContainer Name="Container"><EntitySet Name="Catalog_СтавкиНДС" EntityType="StandardODATA.Catalog_СтавкиНДС"/>'
            .'<EntitySet Name="Catalog_ДоговорыКонтрагентов" EntityType="StandardODATA.Catalog_ДоговорыКонтрагентов"/>',
            $metadata,
        );
        $metadata = str_replace(
            '<Property Name="СуммаДокумента" Type="Edm.Decimal"/>',
            <<<'XML'
            <Property Name="СуммаДокумента" Type="Edm.Double"/>
            <Property Name="Запасы" Type="Collection(StandardODATA.Document_ПриходнаяНакладная_Запасы_RowType)"/>
            <Property Name="ВидОперации" Type="Edm.String"/>
            <Property Name="Договор_Key" Type="Edm.Guid"/>
            <Property Name="ВалютаДокумента_Key" Type="Edm.Guid"/>
            <Property Name="СуммаВключаетНДС" Type="Edm.Boolean"/>
            <Property Name="НалогообложениеНДС" Type="Edm.String"/>
            XML,
            $metadata,
        );
        $document = array_replace(FakeAccountingBase::DOCUMENT, [
            'items' => [['name' => 'Болт М8', 'quantity' => 10, 'price' => 120, 'amount' => 1200, 'vat_rate' => '20%']],
            'total' => 1200,
            'vat_total' => 200,
        ]);
        FakeAccountingBase::fake($document, [
            'Catalog_Контрагенты' => [['Ref_Key' => 'supplier-1', 'Description' => 'Ромашка']],
            'Catalog_Организации' => [['Ref_Key' => 'org-1', 'Description' => 'Наш']],
            'Catalog_Номенклатура' => [['Ref_Key' => 'item-1', 'Description' => 'Болт М8']],
            'Catalog_ДоговорыКонтрагентов' => [['Ref_Key' => 'contract-1', 'Description' => 'Договор', 'ВалютаРасчетов_Key' => 'rub']],
            'Catalog_СтавкиНДС' => [['Ref_Key' => 'vat-20', 'Ставка' => 20, 'НеОблагается' => false]],
        ], $metadata);
    }
}
