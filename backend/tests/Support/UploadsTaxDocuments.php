<?php

namespace Tests\Support;

use App\Models\Company;
use App\Models\Integration;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;

trait UploadsTaxDocuments
{
    private Integration $integration;

    protected function setUp(): void
    {
        parent::setUp();

        $company = Company::factory()->create();
        $this->integration = Integration::factory()->for($company)->create(['odata_url' => 'https://base.test/odata']);
        $this->actingAs($company, 'company');
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function document(string $type, array $changes = []): array
    {
        return ['type' => $type] + $changes + FakeAccountingBase::DOCUMENT;
    }

    /**
     * @param  array<string, mixed>  $reply
     * @param  list<array<string, mixed>>  $originals
     */
    private function upload(array $reply, array $originals = [], string $text = 'Документ'): TestResponse
    {
        FakeAccountingBase::fake($reply, [
            'Catalog_Контрагенты' => [['Ref_Key' => 'supplier-1', 'Description' => 'Ромашка', 'ИНН' => '7701234567', 'КПП' => '']],
            'Catalog_Организации' => [['Ref_Key' => 'buyer-1', 'Description' => 'Наш', 'ИНН' => '7799999999', 'КПП' => '']],
            'Catalog_Номенклатура' => [['Ref_Key' => 'item-1', 'Description' => 'Болт М8']],
            'Document_ПоступлениеТоваровУслуг' => $originals,
        ], $this->metadata());

        return $this->post('/api/documents', [
            'integration_id' => $this->integration->id,
            'file' => UploadedFile::fake()->createWithContent('doc.txt', $text),
        ], ['Accept' => 'application/json']);
    }

    private function metadata(): string
    {
        $header = '<Property Name="Ref_Key" Type="Edm.Guid"/><Property Name="Date" Type="Edm.DateTime"/><Property Name="Posted" Type="Edm.Boolean"/>'
            .'<Property Name="Организация_Key" Type="Edm.Guid"/><Property Name="Контрагент_Key" Type="Edm.Guid"/>'
            .'<Property Name="НомерВходящегоДокумента" Type="Edm.String"/><Property Name="СуммаДокумента" Type="Edm.Decimal"/>'
            .'<Property Name="СуммаНДСДокумента" Type="Edm.Decimal"/><Property Name="Комментарий" Type="Edm.String"/>';
        $correction = '<Property Name="ДокументПоступления" Type="Edm.String"/><Property Name="ДокументПоступления_Type" Type="Edm.String"/>';
        $types = '<EntityType Name="Document_СчетФактураПолученный">'.$header.'</EntityType>'
            .'<EntityType Name="Document_СчетФактураВыданный">'.$header.'</EntityType>'
            .'<EntityType Name="Document_КорректировкаПоступления">'.$header.$correction.'</EntityType>';
        $sets = '<EntitySet Name="Document_СчетФактураПолученный" EntityType="StandardODATA.Document_СчетФактураПолученный"/>'
            .'<EntitySet Name="Document_СчетФактураВыданный" EntityType="StandardODATA.Document_СчетФактураВыданный"/>'
            .'<EntitySet Name="Document_КорректировкаПоступления" EntityType="StandardODATA.Document_КорректировкаПоступления"/></EntityContainer>';

        return str_replace(['</EntityContainer>', '<EntityContainer'], [$sets, $types.'<EntityContainer'], FakeAccountingBase::METADATA);
    }

    /**
     * @return list<string>
     */
    private function errorFields(TestResponse $response): array
    {
        return array_column(array_filter($response->json('issues'), fn (array $issue): bool => $issue['level'] === 'error'), 'field');
    }
}
