<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Support\FakeAccountingBase;
use Tests\TestCase;

#[TestDox('Duplicate nomenclature and contracts in the customer base')]
class DuplicateCatalogRecordsTest extends TestCase
{
    use RefreshDatabase;

    private const ITEMS = [
        ['Ref_Key' => 'item-1', 'Description' => 'Болт М8', 'Code' => '00001', 'Артикул' => 'B8'],
        ['Ref_Key' => 'item-2', 'Description' => 'Болт М8', 'Code' => '00002', 'Артикул' => ''],
    ];

    private const CONTRACTS = [
        ['Ref_Key' => 'contract-1', 'Description' => 'Основной', 'Номер' => '12', 'Дата' => '2026-01-15T00:00:00'],
        ['Ref_Key' => 'contract-2', 'Description' => 'Основной', 'Номер' => '13', 'Дата' => '2026-03-01T00:00:00'],
    ];

    private Integration $integration;

    protected function setUp(): void
    {
        parent::setUp();

        $company = Company::factory()->create();
        $this->integration = Integration::factory()->for($company)->create(['odata_url' => 'https://base.test/odata']);
        $this->actingAs($company, 'company');
    }

    public function test_several_items_with_the_same_name_are_offered_instead_of_taking_the_first(): void
    {
        $response = $this->upload(self::ITEMS, [])->assertAccepted();

        $response
            ->assertJsonPath('data.items.0.match', 'ambiguous')
            ->assertJsonPath('data.items.0.ref_key', null)
            ->assertJsonPath('data.items.0.candidates', [
                ['key' => 'item-1', 'name' => 'Болт М8', 'details' => 'арт. B8, код 00001'],
                ['key' => 'item-2', 'name' => 'Болт М8', 'details' => 'код 00002'],
            ])
            ->assertJsonPath('ready', false);
        $this->assertContains('items.0', $this->errorFields($response));
    }

    public function test_multiple_substring_matches_are_offered_and_the_chosen_card_is_linked(): void
    {
        $matches = [
            ['Ref_Key' => 'item-barcode', 'Description' => 'ШТРИХ-КОД Болт М8', 'Code' => '00001'],
            ['Ref_Key' => 'item-package', 'Description' => 'УПАКОВКА Болт М8', 'Code' => '00002'],
            ['Ref_Key' => 'item-stock', 'Description' => 'Болт М8 оцинкованный', 'Code' => '00003'],
        ];
        $created = $this->upload($matches, [])->assertAccepted()
            ->assertJsonPath('data.items.0.match', 'ambiguous')
            ->assertJsonPath('data.items.0.ref_key', null)
            ->assertJsonPath('data.items.0.candidates.2', ['key' => 'item-stock', 'name' => 'Болт М8 оцинкованный', 'details' => 'код 00003'])
            ->json();

        $data = $created['data'];
        $data['items'][0]['chosen_key'] = 'item-stock';

        $this->patchJson("/api/documents/{$created['id']}", ['data' => $data])
            ->assertOk()
            ->assertJsonPath('data.items.0.ref_key', 'item-stock')
            ->assertJsonMissingPath('data.items.0.candidates');
    }

    public function test_the_chosen_item_is_linked_and_written(): void
    {
        $created = $this->upload(self::ITEMS, [])->json();
        $data = $created['data'];
        $data['items'][0]['chosen_key'] = 'item-2';

        $this->patchJson("/api/documents/{$created['id']}", ['data' => $data])
            ->assertOk()
            ->assertJsonPath('data.items.0.match', 'found')
            ->assertJsonPath('data.items.0.ref_key', 'item-2')
            ->assertJsonMissingPath('data.items.0.candidates');

        $this->postJson("/api/documents/{$created['id']}/write")->assertOk();

        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && ($request->data()['Товары'][0]['Номенклатура_Key'] ?? null) === 'item-2');
    }

    public function test_a_key_of_another_record_does_not_choose_an_item(): void
    {
        $created = $this->upload(self::ITEMS, [])->json();
        $data = $created['data'];
        $data['items'][0]['chosen_key'] = 'item-from-elsewhere';

        $this->patchJson("/api/documents/{$created['id']}", ['data' => $data])
            ->assertOk()
            ->assertJsonPath('data.items.0.match', 'ambiguous');
    }

    public function test_several_contracts_of_the_pair_are_offered_instead_of_taking_the_first(): void
    {
        $response = $this->upload([self::ITEMS[0]], self::CONTRACTS)->assertAccepted();

        $response
            ->assertJsonPath('data.contract.match', 'ambiguous')
            ->assertJsonPath('data.contract.ref_key', null)
            ->assertJsonPath('data.contract.candidates', [
                ['key' => 'contract-1', 'name' => 'Основной', 'details' => '№ 12 от 15.01.2026'],
                ['key' => 'contract-2', 'name' => 'Основной', 'details' => '№ 13 от 01.03.2026'],
            ])
            ->assertJsonPath('ready', false);
        $this->assertContains('contract', $this->errorFields($response));
    }

    public function test_the_chosen_contract_is_linked_and_written(): void
    {
        $created = $this->upload([self::ITEMS[0]], self::CONTRACTS)->json();
        $data = $created['data'];
        $data['contract']['chosen_key'] = 'contract-2';

        $this->patchJson("/api/documents/{$created['id']}", ['data' => $data])
            ->assertOk()
            ->assertJsonPath('data.contract.match', 'found')
            ->assertJsonPath('data.contract.ref_key', 'contract-2')
            ->assertJsonMissingPath('data.contract.candidates');

        $this->postJson("/api/documents/{$created['id']}/write")->assertOk();

        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && ($request->data()['ДоговорКонтрагента_Key'] ?? null) === 'contract-2');
    }

    public function test_a_missing_contract_is_explained_with_the_parties_and_what_to_do(): void
    {
        $issues = $this->upload([self::ITEMS[0]], [])->assertAccepted()->json('issues');
        $warning = collect($issues)->firstWhere('field', 'contract');

        $this->assertSame('warning', $warning['level']);
        $this->assertStringContainsString('Договор контрагента не найден', $warning['message']);
        $this->assertStringContainsString('«Ромашка»', $warning['message']);
        $this->assertStringContainsString('«Наш»', $warning['message']);
        $this->assertStringContainsString('Документ запишется без договора', $warning['message']);
    }

    public function test_a_single_contract_is_linked_without_a_question(): void
    {
        $this->upload([self::ITEMS[0]], [self::CONTRACTS[0]])->assertAccepted()
            ->assertJsonPath('data.contract.match', 'found')
            ->assertJsonPath('data.contract.ref_key', 'contract-1');
    }

    /**
     * @param  list<array<string, string>>  $items
     * @param  list<array<string, string>>  $contracts
     */
    private function upload(array $items, array $contracts): TestResponse
    {
        FakeAccountingBase::fake(FakeAccountingBase::DOCUMENT, [
            'Catalog_Контрагенты' => [['Ref_Key' => 'supplier-1', 'Description' => 'Ромашка', 'ИНН' => '7701234567', 'КПП' => '']],
            'Catalog_Организации' => [['Ref_Key' => 'buyer-1', 'Description' => 'Наш', 'ИНН' => '7799999999', 'КПП' => '']],
            'Catalog_Номенклатура' => $items,
            'Catalog_ДоговорыКонтрагентов' => $contracts,
        ], str_replace(
            '<Property Name="Контрагент_Key" Type="Edm.Guid"/>',
            '<Property Name="Контрагент_Key" Type="Edm.Guid"/><Property Name="ДоговорКонтрагента_Key" Type="Edm.Guid"/>',
            FakeAccountingBase::METADATA,
        ));

        return $this->post('/api/documents', [
            'integration_id' => $this->integration->id,
            'file' => FakeAccountingBase::file(),
        ], ['Accept' => 'application/json']);
    }

    /**
     * @return list<string>
     */
    private function errorFields(TestResponse $response): array
    {
        return array_column(array_filter($response->json('issues'), fn (array $issue): bool => $issue['level'] === 'error'), 'field');
    }
}
