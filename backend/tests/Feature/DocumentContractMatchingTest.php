<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\DocumentDraft;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeAccountingBase;
use Tests\TestCase;

class DocumentContractMatchingTest extends TestCase
{
    use RefreshDatabase;

    private const AGREEMENT = '21621/02-12-2025/ЭДО';

    private DocumentDraft $draft;

    protected function setUp(): void
    {
        parent::setUp();

        $company = Company::factory()->create();
        $integration = Integration::factory()->for($company)->create(['odata_url' => 'https://base.test/odata']);
        $this->actingAs($company, 'company');
        $this->draft = DocumentDraft::factory()->create([
            'integration_id' => $integration->id,
            'author_id' => $company->id,
            'source_text' => 'Счёт № УО-01977564 от 20.11.2026 по Договору поставки №'.self::AGREEMENT.' от 02.12.2025 / доп. соглашение №1 от 23.12.2025',
        ]);
    }

    public function test_recheck_reads_the_original_contract_number_and_date_and_selects_the_matching_card(): void
    {
        $this->base([
            $this->row('wrong-number', 'other'),
            $this->row('wrong-date', self::AGREEMENT, '2024-12-02'),
            $this->row('right-contract', self::AGREEMENT),
        ]);

        $this->recheck()->assertOk()
            ->assertJsonPath('data.contract.number', self::AGREEMENT)
            ->assertJsonPath('data.contract.date', '2025-12-02')
            ->assertJsonPath('data.contract.ref_key', 'right-contract')
            ->assertJsonPath('data.contract.match', 'found');
    }

    public function test_a_contract_on_an_equivalent_counterparty_requires_explicit_selection(): void
    {
        $this->base([], [
            $this->row('duplicate-contract', self::AGREEMENT, '2025-12-02', 'supplier-old'),
            $this->row('branch-contract', self::AGREEMENT, '2025-12-02', 'supplier-branch'),
        ]);

        $this->recheck()->assertOk()
            ->assertJsonPath('data.counterparty.ref_key', 'supplier-current')
            ->assertJsonPath('data.contract.ref_key', null)
            ->assertJsonPath('data.contract.match', 'ambiguous')
            ->assertJsonCount(1, 'data.contract.candidates')
            ->assertJsonPath('data.contract.candidates.0.key', 'duplicate-contract')
            ->assertJsonPath('ready', false);

        $this->recheck('forged-key')->assertOk()
            ->assertJsonPath('data.counterparty.ref_key', 'supplier-current')
            ->assertJsonPath('data.contract.ref_key', null);

        $this->recheck('duplicate-contract')->assertOk()
            ->assertJsonPath('data.counterparty.ref_key', 'supplier-old')
            ->assertJsonPath('data.counterparty.chosen_key', 'supplier-old')
            ->assertJsonPath('data.contract.ref_key', 'duplicate-contract');
    }

    public function test_a_different_contract_requires_explicit_selection_even_when_it_is_the_only_card(): void
    {
        $this->base([$this->row('wrong-number', 'other')]);

        $this->recheck()->assertOk()
            ->assertJsonPath('data.contract.match', 'ambiguous')
            ->assertJsonPath('data.contract.candidates.0.key', 'wrong-number')
            ->assertJsonPath('data.contract.ref_key', null);

        $this->recheck('wrong-number')->assertOk()->assertJsonPath('data.contract.ref_key', 'wrong-number');
    }

    public function test_an_odata_rejection_does_not_offer_creation_as_if_no_contracts_existed(): void
    {
        $this->base([], reject: true);

        $this->recheck()->assertOk()->assertJsonPath('data.contract.match', 'unavailable');

        $this->postJson("/api/documents/{$this->draft->id}/contract")->assertUnprocessable();
        Http::assertNotSent(fn (Request $request): bool => $request->method() === 'POST');
    }

    private function recheck(?string $chosen = null): TestResponse
    {
        $data = FakeAccountingBase::DOCUMENT;
        $data['counterparty']['kpp'] = '770101001';
        $data['counterparty']['chosen_key'] = 'supplier-current';
        $data['contract'] = ['chosen_key' => $chosen];

        return $this->patchJson("/api/documents/{$this->draft->id}", ['data' => $data]);
    }

    private function row(string $key, string $number, string $date = '2025-12-02', string $owner = 'supplier-current'): array
    {
        return ['Ref_Key' => $key, 'Description' => 'Договор поставки', 'Owner_Key' => $owner, 'Номер' => $number, 'Дата' => $date];
    }

    private function base(array $direct, array $other = [], bool $reject = false): void
    {
        $parties = [
            ['Ref_Key' => 'supplier-current', 'Description' => 'Поставщик новый', 'ИНН' => '7701234567', 'КПП' => '770101001'],
            ['Ref_Key' => 'supplier-old', 'Description' => 'Поставщик', 'ИНН' => '7701234567', 'КПП' => '770101001'],
            ['Ref_Key' => 'supplier-branch', 'Description' => 'Филиал', 'ИНН' => '7701234567', 'КПП' => '770101002'],
        ];

        Http::fake(function (Request $request) use ($direct, $other, $reject, $parties) {
            $url = urldecode($request->url());

            return match (true) {
                str_contains($url, '$metadata') => Http::response(FakeAccountingBase::METADATA),
                str_contains($url, 'Catalog_ДоговорыКонтрагентов') && $reject => Http::response([], 400),
                str_contains($url, 'Catalog_ДоговорыКонтрагентов') => Http::response(['value' => str_contains($url, 'supplier-old') ? $other : $direct]),
                str_contains($url, 'Catalog_Контрагенты') => Http::response(['value' => $parties]),
                str_contains($url, 'Catalog_Организации') => Http::response(['value' => [['Ref_Key' => 'org-1', 'Description' => 'Наш']]]),
                str_contains($url, 'Catalog_Номенклатура') => Http::response(['value' => [['Ref_Key' => 'item-1', 'Description' => 'Болт М8']]]),
                default => Http::response(['value' => []]),
            };
        });
    }
}
