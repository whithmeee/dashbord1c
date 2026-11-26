<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Support\FakeAccountingBase;
use Tests\TestCase;

#[TestDox('Choosing warehouses for receipt items')]
class DocumentWarehousesTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Integration $integration;

    private string $rowTypeName = 'Document_ПоступлениеТоваровУслуг_Товары';

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::factory()->create();
        $this->integration = Integration::factory()->for($this->company)->create([
            'odata_url' => 'https://base.test/odata',
        ]);
        $this->actingAs($this->company, 'company');
    }

    public function test_selected_warehouses_are_written_to_their_receipt_rows(): void
    {
        $items = [
            ['name' => 'Болт М8', 'quantity' => 10, 'price' => 100, 'amount' => 1000, 'vat_rate' => '20%'],
            ['name' => 'Гайка М8', 'quantity' => 5, 'price' => 100, 'amount' => 500, 'vat_rate' => '20%'],
        ];
        $documentId = $this->upload('items', $items);
        $data = $this->getJson("/api/documents/{$documentId}")->json('data');

        $this->assertSame('items', $data['warehouse_mode']);
        $this->assertSame([
            ['key' => 'warehouse-1', 'name' => 'Основной склад'],
            ['key' => 'warehouse-2', 'name' => 'Розничный склад'],
        ], $data['warehouses']);

        $data['items'][0]['warehouse_key'] = 'warehouse-1';
        $data['items'][1]['warehouse_key'] = 'warehouse-2';

        $this->patchJson("/api/documents/{$documentId}", ['data' => $data])
            ->assertOk()
            ->assertJsonPath('data.items.0.warehouse_key', 'warehouse-1')
            ->assertJsonPath('data.items.1.warehouse_key', 'warehouse-2');

        $this->postJson("/api/documents/{$documentId}/write")->assertOk();

        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && ($request->data()['Товары'][0]['Склад_Key'] ?? null) === 'warehouse-1'
            && ($request->data()['Товары'][1]['Склад_Key'] ?? null) === 'warehouse-2'
            && ($request->data()['СкладВСписке'] ?? null) === true);
    }

    public function test_the_older_name_of_the_goods_table_type_is_understood_too(): void
    {
        $this->rowTypeName = 'Document_ПоступлениеТоваровУслуг_Товары_RowType';

        $documentId = $this->upload('items');

        $this->getJson("/api/documents/{$documentId}")->assertJsonPath('data.warehouse_mode', 'items');
    }

    public function test_header_only_schemas_use_one_warehouse_for_the_receipt(): void
    {
        $documentId = $this->upload('header');
        $data = $this->getJson("/api/documents/{$documentId}")->json('data');

        $this->assertSame('header', $data['warehouse_mode']);
        $data['warehouse_key'] = 'warehouse-2';

        $this->patchJson("/api/documents/{$documentId}", ['data' => $data])
            ->assertOk()
            ->assertJsonPath('data.warehouse_key', 'warehouse-2');

        $this->postJson("/api/documents/{$documentId}/write")->assertOk();

        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && ($request->data()['Склад_Key'] ?? null) === 'warehouse-2');
    }

    private function upload(string $mode, ?array $items = null): int
    {
        $document = FakeAccountingBase::DOCUMENT;
        if ($items !== null) {
            $document['items'] = $items;
            $document['total'] = array_sum(array_column($items, 'amount'));
        }

        FakeAccountingBase::fake($document, [
            'Catalog_Контрагенты' => [['Ref_Key' => 'supplier-1', 'Description' => 'Ромашка']],
            'Catalog_Организации' => [['Ref_Key' => 'buyer-1', 'Description' => 'Наш']],
            'Catalog_Номенклатура' => [
                ['Ref_Key' => 'item-1', 'Description' => 'Болт М8'],
                ['Ref_Key' => 'item-2', 'Description' => 'Гайка М8'],
            ],
            'Catalog_Склады' => [
                ['Ref_Key' => 'warehouse-1', 'Description' => 'Основной склад', 'DeletionMark' => 'false'],
                ['Ref_Key' => 'warehouse-2', 'Description' => 'Розничный склад', 'DeletionMark' => 'false'],
            ],
        ], $this->metadata($mode));

        return $this->post('/api/documents', [
            'integration_id' => $this->integration->id,
            'file' => FakeAccountingBase::file(),
        ], ['Accept' => 'application/json'])->assertAccepted()->json('id');
    }

    private function metadata(string $mode): string
    {
        $warehouse = '<EntityType Name="Catalog_Склады"><Property Name="Ref_Key" Type="Edm.Guid"/>'
            .'<Property Name="Description" Type="Edm.String"/><Property Name="DeletionMark" Type="Edm.Boolean"/></EntityType>';
        $metadata = str_replace('<EntityContainer Name="Container">', $warehouse.'<EntityContainer Name="Container">', FakeAccountingBase::METADATA);
        $metadata = str_replace(
            '<EntitySet Name="Catalog_Номенклатура" EntityType="StandardODATA.Catalog_Номенклатура"/>',
            '<EntitySet Name="Catalog_Номенклатура" EntityType="StandardODATA.Catalog_Номенклатура"/>'
                .'<EntitySet Name="Catalog_Склады" EntityType="StandardODATA.Catalog_Склады"/>',
            $metadata,
        );

        if ($mode === 'items') {
            $metadata = str_replace(
                '<EntityType Name="Document_ПоступлениеТоваровУслуг">',
                '<EntityType Name="Document_ПоступлениеТоваровУслуг"><Property Name="СкладВСписке" Type="Edm.Boolean"/>',
                $metadata,
            );
            $owner = $this->rowTypeName;
            $metadata = str_replace(
                '<EntityContainer Name="Container">',
                "<EntityType Name=\"{$owner}\"><Property Name=\"Склад_Key\" Type=\"Edm.Guid\"/>"
                    ."<NavigationProperty Name=\"Склад\" Relationship=\"StandardODATA.{$owner}_Склад\" FromRole=\"{$owner}\" ToRole=\"Склад\"/></EntityType>"
                    .'<EntityContainer Name="Container">',
                $metadata,
            );
        } else {
            $owner = 'Document_ПоступлениеТоваровУслуг';
            $metadata = str_replace(
                '<EntityType Name="Document_ПоступлениеТоваровУслуг">',
                '<EntityType Name="Document_ПоступлениеТоваровУслуг">'
                    .'<Property Name="Склад_Key" Type="Edm.Guid"/>'
                    ."<NavigationProperty Name=\"Склад\" Relationship=\"StandardODATA.{$owner}_Склад\" FromRole=\"{$owner}\" ToRole=\"Склад\"/>",
                $metadata,
            );
        }

        return str_replace(
            '</Schema>',
            "<Association Name=\"{$owner}_Склад\">"
                ."<End Role=\"{$owner}\" Type=\"StandardODATA.{$owner}\" Multiplicity=\"*\"/>"
                .'<End Role="Склад" Type="StandardODATA.Catalog_Склады" Multiplicity="0..1"/></Association></Schema>',
            $metadata,
        );
    }
}
