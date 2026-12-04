<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeSupplierSettlements as Fake;
use Tests\Support\ReadsPayables;
use Tests\TestCase;

class PayablesDetailsTest extends TestCase
{
    use ReadsPayables;
    use RefreshDatabase;

    private const FIRST = 'eeeeeeee-eeee-eeee-eeee-00000000000a';

    private const SECOND = 'eeeeeeee-eeee-eeee-eeee-00000000000b';

    private const RUBLE = 'cccccccc-cccc-cccc-cccc-000000000643';

    private const DOLLAR = 'cccccccc-cccc-cccc-cccc-000000000840';

    protected function setUp(): void
    {
        parent::setUp();

        $this->preparePayables();
    }

    public function test_the_supplier_card_lists_contracts_documents_and_links_into_onec(): void
    {
        Fake::fake($this->scenario());

        $this->payables([], '/api/payables/suppliers/'.Fake::SUPPLIER)
            ->assertOk()
            ->assertJsonPath('supplier.name', 'ООО Поставщик')
            ->assertJsonPath('supplier.due', '120.00')
            ->assertJsonPath('supplier.open_url', 'https://onec.test/#e1cib/data/Catalog.Контрагенты?ref=aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa')
            ->assertJsonPath('contracts.0.contract', 'Договор поставки № 7')
            ->assertJsonPath('contracts.0.documents.0.document', 'Приходная накладная № 000001 от 10.11.2026')
            ->assertJsonPath('contracts.0.documents.0.open_url', fn (string $url): bool => str_starts_with($url, 'https://onec.test/#e1cib/data/Document.ПриходнаяНакладная?ref='))
            ->assertJsonPath('contracts.0.documents.0.remaining', '120.00')
            ->assertJsonPath('contracts.0.documents.0.status', 'overdue')
            ->assertJsonPath('contracts.0.missing', null);
    }

    public function test_a_confirmed_partial_payment_is_shown_for_a_ruble_document(): void
    {
        Fake::fake($this->scenario());

        $this->payables([], '/api/payables/suppliers/'.Fake::SUPPLIER)
            ->assertJsonPath('contracts.0.documents.0.document_amount', '200.00')
            ->assertJsonPath('contracts.0.documents.0.paid', '80.00');
    }

    public function test_a_payment_is_not_confirmed_for_a_document_in_a_foreign_currency(): void
    {
        $scenario = $this->scenario();
        $scenario['headers'][0] = Fake::header(self::FIRST, '000001', '2026-11-10', '2026-11-20', 200, self::DOLLAR);
        Fake::fake($scenario);

        $this->payables([], '/api/payables/suppliers/'.Fake::SUPPLIER)
            ->assertJsonPath('contracts.0.documents.0.paid', null)
            ->assertJsonPath('contracts.0.documents.0.document_amount', null);
    }

    public function test_an_advance_is_shown_apart_and_not_assigned_to_a_document(): void
    {
        $scenario = $this->scenario();
        $scenario['balances'][] = Fake::balance('Аванс', 20);
        Fake::fake($scenario);

        $this->payables([], '/api/payables/suppliers/'.Fake::SUPPLIER)
            ->assertJsonPath('contracts.0.debt', '120.00')
            ->assertJsonPath('contracts.0.advance', '20.00')
            ->assertJsonPath('contracts.0.due', '100.00')
            ->assertJsonPath('contracts.0.documents.0.remaining', '120.00')
            ->assertJsonPath('contracts.0.documents.0.status', null)
            ->assertJsonPath('contracts.0.advance_note', fn (string $note): bool => str_contains($note, 'не привязан к документам'));
    }

    public function test_the_total_stays_visible_with_a_reason_when_documents_cannot_be_confirmed(): void
    {
        $scenario = $this->scenario();
        $scenario['documents'] = [Fake::document(self::SECOND, 20)];
        Fake::fake($scenario);

        $this->payables([], '/api/payables/suppliers/'.Fake::SUPPLIER)
            ->assertOk()
            ->assertJsonPath('supplier.due', '120.00')
            ->assertJsonPath('contracts.0.documents', [])
            ->assertJsonPath('contracts.0.missing', 'По документам подтверждено 20.00 из 120.00. Остальные документы 1С не отдала.');
    }

    public function test_documents_exceeding_the_contract_balance_are_named_as_an_unattributed_overpayment(): void
    {
        $scenario = $this->scenario();
        $scenario['documents'] = [Fake::document(self::FIRST, 120), Fake::document(self::SECOND, 30)];
        Fake::fake($scenario);

        $this->payables([], '/api/payables/suppliers/'.Fake::SUPPLIER)
            ->assertJsonPath('contracts.0.documents', [])
            ->assertJsonPath('contracts.0.missing', fn (string $text): bool => str_contains($text, 'закрыта переплатой'));
    }

    public function test_an_unavailable_document_read_is_named_in_the_card(): void
    {
        Fake::fake(['documents' => null] + $this->scenario());

        $this->payables([], '/api/payables/suppliers/'.Fake::SUPPLIER)
            ->assertJsonPath('supplier.due', '120.00')
            ->assertJsonPath('contracts.0.missing', fn (string $text): bool => str_contains($text, 'не отдала остатки в разрезе документов'));
    }

    public function test_an_unknown_supplier_is_not_found(): void
    {
        Fake::fake($this->scenario());

        $this->payables([], '/api/payables/suppliers/ffffffff-ffff-ffff-ffff-ffffffffffff')->assertNotFound();
    }

    private function scenario(): array
    {
        return [
            'balances' => [Fake::balance('Долг', 120)],
            'documents' => [Fake::document(self::FIRST, 120)],
            'headers' => [Fake::header(self::FIRST, '000001', '2026-11-10', '2026-11-20', 200, self::RUBLE)],
            'suppliers' => [Fake::SUPPLIER => 'ООО Поставщик'],
            'contracts' => [Fake::CONTRACT => 'Договор поставки № 7'],
            'organizations' => [Fake::ORGANIZATION => 'ООО Первая'],
            'currencies' => [['Ref_Key' => self::RUBLE, 'Code' => '643']],
        ];
    }
}
