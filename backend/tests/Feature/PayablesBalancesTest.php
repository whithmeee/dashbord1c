<?php

namespace Tests\Feature;

use App\Models\Chat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeSupplierSettlements as Fake;
use Tests\Support\ReadsPayables;
use Tests\TestCase;

class PayablesBalancesTest extends TestCase
{
    use ReadsPayables;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->preparePayables();
    }

    public function test_balances_on_the_report_date_include_debts_of_previous_periods(): void
    {
        Fake::fake([
            'balances' => [Fake::balance('Долг', 300)],
            'documents' => [Fake::document('eeeeeeee-eeee-eeee-eeee-eeeeeeeeeeee', 300)],
            'headers' => [Fake::header('eeeeeeee-eeee-eeee-eeee-eeeeeeeeeeee', '000001', '2025-02-10')],
            'suppliers' => [Fake::SUPPLIER => 'ООО Поставщик'],
        ]);

        $this->payables()
            ->assertOk()
            ->assertJsonPath('items.0.name', 'ООО Поставщик')
            ->assertJsonPath('items.0.debt', '300.00')
            ->assertJsonPath('items.0.due', '300.00');
        Http::assertSent(fn (Request $request) => str_contains(urldecode($request->url()), "Balance(Period=datetime'2026-12-01T00:00:00'"));
    }

    public function test_an_advance_offsets_debt_only_under_the_same_contract(): void
    {
        Fake::fake(['balances' => [
            Fake::balance('Долг', 150),
            Fake::balance('Аванс', 25),
            Fake::balance('Аванс', 200, Fake::OTHER_CONTRACT),
        ], 'documents' => []]);

        $this->payables()
            ->assertOk()
            ->assertJsonPath('items.0.debt', '150.00')
            ->assertJsonPath('items.0.advance', '225.00')
            ->assertJsonPath('items.0.due', '125.00');
    }

    public function test_an_advance_of_another_organization_is_not_offset(): void
    {
        Fake::fake([
            'balances' => [Fake::balance('Долг', 100), Fake::balance('Аванс', 100, Fake::CONTRACT, Fake::SECOND_ORGANIZATION)],
            'documents' => [],
            'organizations' => [Fake::ORGANIZATION => 'ООО Первая', Fake::SECOND_ORGANIZATION => 'ООО Вторая'],
        ]);

        $this->payables()
            ->assertOk()
            ->assertJsonPath('summary.due', '100.00')
            ->assertJsonPath('summary.advance', '100.00')
            ->assertJsonCount(1, 'organizations');
    }

    public function test_the_organization_filter_limits_every_total(): void
    {
        Fake::fake([
            'balances' => [Fake::balance('Долг', 100), Fake::balance('Долг', 70, Fake::CONTRACT, Fake::SECOND_ORGANIZATION)],
            'documents' => [],
            'organizations' => [Fake::ORGANIZATION => 'ООО Первая', Fake::SECOND_ORGANIZATION => 'ООО Вторая'],
        ]);

        $this->payables()->assertOk()->assertJsonPath('summary.debt', '170.00')->assertJsonCount(2, 'organizations');
        $this->payables(['organization' => Fake::SECOND_ORGANIZATION])
            ->assertOk()
            ->assertJsonPath('summary.debt', '70.00')
            ->assertJsonPath('items.0.debt', '70.00');
        $this->payables(['organization' => 'ffffffff-ffff-ffff-ffff-ffffffffffff'])->assertUnprocessable();
    }

    public function test_a_timeout_on_balances_is_an_error_and_never_a_zero_debt(): void
    {
        Http::fake(fn (Request $request) => str_contains($request->url(), '$metadata')
            ? Http::response(Fake::metadata())
            : Http::response('timeout', 504));

        $this->payables()->assertStatus(502)->assertJsonPath('code', 'onec_unavailable')->assertJsonMissingPath('summary');
    }

    public function test_missing_documents_are_reported_while_balances_stay_visible(): void
    {
        Fake::fake(['balances' => [Fake::balance('Долг', 80)], 'documents' => null]);

        $this->payables()
            ->assertOk()
            ->assertJsonPath('summary.due', '80.00')
            ->assertJsonPath('summary.unconfirmed', '80.00')
            ->assertJsonPath('terms_available', false)
            ->assertJsonPath('notices.0.code', 'documents_unavailable');
    }

    public function test_the_chat_and_the_section_report_the_same_totals(): void
    {
        $balances = [Fake::balance('Долг', 150), Fake::balance('Аванс', 25), Fake::balance('Аванс', 200, Fake::OTHER_CONTRACT)];
        Fake::fake(['balances' => $balances, 'documents' => [], 'suppliers' => [Fake::SUPPLIER => 'ООО Поставщик']]);
        $chat = Chat::factory()->for($this->integration)->for($this->company, 'author')->create();

        $this->postJson("/api/chats/{$chat->id}/messages", ['content' => 'Кому и сколько мы должны поставщикам на 30.11.2026?'])
            ->assertCreated()
            ->assertJsonPath('widget.rows.0.supplier', 'ООО Поставщик')
            ->assertJsonPath('widget.totals.debt', '150.00')
            ->assertJsonPath('widget.totals.advance', '225.00')
            ->assertJsonPath('widget.totals.due', '125.00');
        $this->payables()
            ->assertJsonPath('summary.debt', '150.00')
            ->assertJsonPath('summary.advance', '225.00')
            ->assertJsonPath('summary.due', '125.00');
    }
}
