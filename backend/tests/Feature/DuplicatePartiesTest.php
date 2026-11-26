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

#[TestDox('Duplicate parties in the customer base')]
class DuplicatePartiesTest extends TestCase
{
    use RefreshDatabase;

    private const SUPPLIERS = [
        ['Ref_Key' => 'supplier-1', 'Description' => 'Ромашка', 'ИНН' => '7701234567', 'КПП' => '770101001'],
        ['Ref_Key' => 'supplier-2', 'Description' => 'Ромашка (старая)', 'ИНН' => '7701234567', 'КПП' => '770101002'],
    ];

    private const ORGANIZATIONS = [
        ['Ref_Key' => 'buyer-1', 'Description' => 'Наш', 'ИНН' => '7799999999', 'КПП' => ''],
        ['Ref_Key' => 'buyer-2', 'Description' => 'Наш дубль', 'ИНН' => '7799999999', 'КПП' => ''],
    ];

    private Integration $integration;

    protected function setUp(): void
    {
        parent::setUp();

        $company = Company::factory()->create();
        $this->integration = Integration::factory()->for($company)->create(['odata_url' => 'https://base.test/odata']);
        $this->actingAs($company, 'company');
    }

    public function test_several_suppliers_with_the_same_tax_number_are_offered_instead_of_taking_the_first(): void
    {
        $response = $this->upload(self::SUPPLIERS, [self::ORGANIZATIONS[0]])->assertAccepted();

        $response
            ->assertJsonPath('data.counterparty.match', 'ambiguous')
            ->assertJsonPath('data.counterparty.ref_key', null)
            ->assertJsonPath('data.counterparty.candidates', [
                ['key' => 'supplier-1', 'name' => 'Ромашка', 'inn' => '7701234567', 'kpp' => '770101001'],
                ['key' => 'supplier-2', 'name' => 'Ромашка (старая)', 'inn' => '7701234567', 'kpp' => '770101002'],
            ])
            ->assertJsonPath('ready', false);
        $this->assertContains('counterparty', array_column(array_filter($response->json('issues'), fn (array $issue): bool => $issue['level'] === 'error'), 'field'));
    }

    public function test_a_document_with_an_unresolved_duplicate_cannot_be_written(): void
    {
        $id = $this->upload(self::SUPPLIERS, [self::ORGANIZATIONS[0]])->json('id');

        $this->postJson("/api/documents/{$id}/write")->assertUnprocessable();

        Http::assertNotSent(fn (Request $request): bool => $request->method() === 'POST' && str_contains(urldecode($request->url()), 'Document_'));
    }

    public function test_the_chosen_supplier_is_linked_and_written(): void
    {
        $created = $this->upload(self::SUPPLIERS, [self::ORGANIZATIONS[0]])->json();
        $data = $created['data'];
        $data['counterparty']['chosen_key'] = 'supplier-2';

        $this->patchJson("/api/documents/{$created['id']}", ['data' => $data])
            ->assertOk()
            ->assertJsonPath('data.counterparty.match', 'found')
            ->assertJsonPath('data.counterparty.ref_key', 'supplier-2')
            ->assertJsonPath('data.counterparty.catalog_name', 'Ромашка (старая)')
            ->assertJsonMissingPath('data.counterparty.candidates');

        $this->postJson("/api/documents/{$created['id']}/write")->assertOk();

        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && ($request->data()['Контрагент_Key'] ?? null) === 'supplier-2');
    }

    public function test_a_key_from_another_search_does_not_choose_anything(): void
    {
        $created = $this->upload(self::SUPPLIERS, [self::ORGANIZATIONS[0]])->json();
        $data = $created['data'];
        $data['counterparty']['chosen_key'] = 'supplier-from-elsewhere';

        $this->patchJson("/api/documents/{$created['id']}", ['data' => $data])
            ->assertOk()
            ->assertJsonPath('data.counterparty.match', 'ambiguous')
            ->assertJsonPath('data.counterparty.ref_key', null);
    }

    public function test_several_own_organizations_with_the_same_tax_number_are_offered_too(): void
    {
        $this->upload([self::SUPPLIERS[0]], self::ORGANIZATIONS)->assertAccepted()
            ->assertJsonPath('data.buyer.match', 'ambiguous')
            ->assertJsonPath('data.buyer.candidates.1.key', 'buyer-2')
            ->assertJsonPath('ready', false);
    }

    /**
     * @param  list<array<string, string>>  $suppliers
     * @param  list<array<string, string>>  $organizations
     */
    private function upload(array $suppliers, array $organizations): TestResponse
    {
        FakeAccountingBase::fake(FakeAccountingBase::DOCUMENT, [
            'Catalog_Контрагенты' => $suppliers,
            'Catalog_Организации' => $organizations,
            'Catalog_Номенклатура' => [['Ref_Key' => 'item-1', 'Description' => 'Болт М8']],
        ]);

        return $this->post('/api/documents', [
            'integration_id' => $this->integration->id,
            'file' => FakeAccountingBase::file(),
        ], ['Accept' => 'application/json']);
    }
}
