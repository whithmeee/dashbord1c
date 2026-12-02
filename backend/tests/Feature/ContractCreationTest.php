<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeAccountingBase;
use Tests\TestCase;

class ContractCreationTest extends TestCase
{
    use RefreshDatabase;

    private bool $supplierExists = true;

    private bool $contractExists = false;

    private bool $smallBusiness = false;

    private int $documentId;

    protected function setUp(): void
    {
        parent::setUp();

        $company = Company::factory()->create();
        Integration::factory()->for($company)->create(['odata_url' => 'https://base.test/odata']);
        $this->actingAs($company, 'company');
    }

    private function metadata(): string
    {
        if ($this->smallBusiness) {
            return $this->smallBusinessMetadata();
        }

        $contracts = '<EnumType Name="ВидыДоговоровКонтрагентов" UnderlyingType="Edm.Int32"><Member Name="СПокупателем"/><Member Name="СПоставщиком"/></EnumType>'
            .'<EntityType Name="Catalog_ДоговорыКонтрагентов"><Property Name="Ref_Key" Type="Edm.Guid"/><Property Name="Owner_Key" Type="Edm.Guid"/>'
            .'<Property Name="Организация_Key" Type="Edm.Guid"/><Property Name="ВидДоговора" Type="Edm.String"/><Property Name="Дата" Type="Edm.DateTime"/>'
            .'<Property Name="ВалютаВзаиморасчетов_Key" Type="Edm.Guid"/><Property Name="Недействителен" Type="Edm.Boolean"/></EntityType>'
            .'<EntityType Name="Catalog_Валюты"><Property Name="Ref_Key" Type="Edm.Guid"/><Property Name="Code" Type="Edm.String"/></EntityType>'
            .'<EntityContainer Name="Container"><EntitySet Name="Catalog_ДоговорыКонтрагентов" EntityType="StandardODATA.Catalog_ДоговорыКонтрагентов"/>'
            .'<EntitySet Name="Catalog_Валюты" EntityType="StandardODATA.Catalog_Валюты"/>';

        return str_replace('<EntityContainer Name="Container">', $contracts, FakeAccountingBase::METADATA);
    }

    private function smallBusinessMetadata(): string
    {
        $contracts = '<EnumType Name="ВидыДоговоров" UnderlyingType="Edm.Int32"><Member Name="Прочее"/><Member Name="СПокупателем"/><Member Name="СПоставщиком"/></EnumType>'
            .'<EntityType Name="Catalog_ДоговорыКонтрагентов"><Property Name="Ref_Key" Type="Edm.Guid"/><Property Name="Owner" Type="Edm.String"/>'
            .'<Property Name="Owner_Type" Type="Edm.String"/><Property Name="Организация_Key" Type="Edm.Guid"/><Property Name="ВидДоговора" Type="Edm.String"/>'
            .'<Property Name="ДатаДоговора" Type="Edm.DateTime"/><Property Name="ВалютаРасчетов_Key" Type="Edm.Guid"/><Property Name="Недействителен" Type="Edm.Boolean"/></EntityType>'
            .'<EntityType Name="Catalog_Валюты"><Property Name="Ref_Key" Type="Edm.Guid"/><Property Name="Code" Type="Edm.String"/></EntityType>'
            .'<EntityContainer Name="Container"><EntitySet Name="Catalog_ДоговорыКонтрагентов" EntityType="StandardODATA.Catalog_ДоговорыКонтрагентов"/>'
            .'<EntitySet Name="Catalog_Валюты" EntityType="StandardODATA.Catalog_Валюты"/>';

        return str_replace('<EntityContainer Name="Container">', $contracts, FakeAccountingBase::METADATA);
    }

    private function fakeBase(): void
    {
        Http::fake(function (Request $request) {
            $url = urldecode($request->url());

            return match (true) {
                str_contains($url, 'deepseek') => Http::response(['choices' => [['message' => ['content' => json_encode(FakeAccountingBase::DOCUMENT, JSON_UNESCAPED_UNICODE)]]]]),
                str_contains($url, '$metadata') => Http::response($this->metadata()),
                $request->method() === 'POST' && str_contains($url, 'Catalog_ДоговорыКонтрагентов') => $this->contractCreated(),
                $request->method() === 'POST' => Http::response(['Ref_Key' => '474940d0-eee7-47dd-a437-f01964766d2f'], 201),
                str_contains($url, 'Catalog_Контрагенты?') => Http::response(['value' => $this->supplierExists ? [['Ref_Key' => 'supplier-1', 'Description' => 'ООО Ромашка']] : []]),
                str_contains($url, 'Catalog_Организации?') => Http::response(['value' => [['Ref_Key' => 'org-1', 'Description' => 'ООО Наш']]]),
                str_contains($url, 'Catalog_Номенклатура?') => Http::response(['value' => [['Ref_Key' => 'item-1', 'Description' => 'Болт М8']]]),
                str_contains($url, 'Catalog_Валюты?') => Http::response(['value' => [['Ref_Key' => 'rub-1']]]),
                str_contains($url, 'Catalog_ДоговорыКонтрагентов?') => Http::response(['value' => $this->contractExists ? [['Ref_Key' => '1bc56dea-4db4-4f34-9b00-f79e23fd5983', 'Description' => 'Основной договор']] : []]),
                default => Http::response(['value' => []]),
            };
        });
    }

    private function contractCreated()
    {
        $this->contractExists = true;

        return Http::response(['Ref_Key' => '1bc56dea-4db4-4f34-9b00-f79e23fd5983'], 201);
    }

    private function upload(): void
    {
        $this->fakeBase();
        $this->documentId = $this->post('/api/documents', [
            'integration_id' => Integration::query()->value('id'),
            'file' => FakeAccountingBase::file(),
        ], ['Accept' => 'application/json'])->assertAccepted()->json('id');
    }

    public function test_missing_contract_is_created_with_the_parties_and_the_ruble(): void
    {
        $this->upload();

        $this->postJson("/api/documents/{$this->documentId}/contract")
            ->assertOk()
            ->assertJsonPath('data.contract.match', 'found')
            ->assertJsonPath('data.contract.ref_key', '1bc56dea-4db4-4f34-9b00-f79e23fd5983');

        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && str_contains(urldecode($request->url()), 'Catalog_ДоговорыКонтрагентов')
            && $request->data() === [
                'Description' => 'Основной договор',
                'Организация_Key' => 'org-1',
                'ВидДоговора' => 'СПоставщиком',
                'Дата' => '2026-11-10T00:00:00',
                'ВалютаВзаиморасчетов_Key' => 'rub-1',
                'Owner_Key' => 'supplier-1',
            ]);
    }

    public function test_contract_follows_the_fields_of_the_small_business_schema(): void
    {
        $this->smallBusiness = true;
        $this->upload();

        $this->postJson("/api/documents/{$this->documentId}/contract")->assertOk();

        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && str_contains(urldecode($request->url()), 'Catalog_ДоговорыКонтрагентов')
            && $request->data() === [
                'Description' => 'Основной договор',
                'Организация_Key' => 'org-1',
                'ВидДоговора' => 'СПоставщиком',
                'ДатаДоговора' => '2026-11-10T00:00:00',
                'ВалютаРасчетов_Key' => 'rub-1',
                'Owner' => 'supplier-1',
                'Owner_Type' => 'StandardODATA.Catalog_Контрагенты',
            ]);
    }

    public function test_existing_contract_is_not_duplicated(): void
    {
        $this->contractExists = true;
        $this->upload();

        $this->postJson("/api/documents/{$this->documentId}/contract")->assertOk();

        Http::assertNotSent(fn (Request $request): bool => $request->method() === 'POST'
            && str_contains(urldecode($request->url()), 'Catalog_ДоговорыКонтрагентов'));
    }

    public function test_contract_needs_the_counterparty_to_exist_in_the_base(): void
    {
        $this->supplierExists = false;
        $this->upload();

        $this->postJson("/api/documents/{$this->documentId}/contract")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Чтобы создать договор, контрагент и организация должны быть найдены в базе 1С.');
    }
}
