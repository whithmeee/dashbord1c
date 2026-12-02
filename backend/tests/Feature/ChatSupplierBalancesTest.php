<?php

namespace Tests\Feature;

use App\Models\Chat;
use App\Models\Company;
use App\Models\Integration;
use App\Services\SupplierPaymentQuestion;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\DocumentMetadata;
use Tests\Support\FakeOneCBase;
use Tests\TestCase;

class ChatSupplierBalancesTest extends TestCase
{
    use RefreshDatabase;

    private const SUPPLIER = 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa';

    private const CONTRACT = 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb';

    private const DOCUMENT = 'eeeeeeee-eeee-eeee-eeee-eeeeeeeeeeee';

    public function test_chat_answers_a_monthly_supplier_question_from_closing_balances(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 2));
        $company = Company::factory()->create();
        $integration = Integration::factory()->for($company)->create(['odata_url' => 'https://onec.test/odata/standard.odata']);
        $chat = Chat::factory()->for($integration)->for($company, 'author')->create();
        $register = 'AccumulationRegister_РасчетыСПоставщиками';
        $metadata = DocumentMetadata::append(str_replace('РеализацияТоваровУслуг', 'РасходнаяНакладная', FakeOneCBase::METADATA), [
            $register => ['Recorder' => 'Edm.String'],
            'Catalog_Контрагенты' => ['Description' => 'Edm.String'],
            'Document_ПриходнаяНакладная' => ['Date' => 'Edm.DateTime', 'Number' => 'Edm.String'],
        ]);
        Http::fake(function (Request $request) use ($metadata, $register) {
            $url = urldecode($request->url());

            return match (true) {
                str_contains($url, '$metadata') => Http::response($metadata),
                str_contains($url, "ТипРасчетов,Документ'") => Http::response(['value' => [
                    $this->balance(self::CONTRACT, 'Долг', 150) + ['Документ' => self::DOCUMENT, 'Документ_Type' => 'StandardODATA.Document_ПриходнаяНакладная'],
                ]]),
                str_contains($url, 'Document_ПриходнаяНакладная') => Http::response(['value' => [
                    ['Ref_Key' => self::DOCUMENT, 'Date' => '2026-11-12T10:00:00', 'Number' => '000023'],
                ]]),
                str_contains($url, $register.'/Balance(') => Http::response(['value' => [
                    $this->balance(self::CONTRACT, 'Долг', 150),
                    $this->balance(self::CONTRACT, 'Аванс', -25),
                    $this->balance('cccccccc-cccc-cccc-cccc-cccccccccccc', 'Аванс', -200),
                ]]),
                str_contains($url, 'Catalog_Контрагенты') => Http::response(['value' => [['Ref_Key' => self::SUPPLIER, 'Description' => 'ООО Поставщик']]]),
                default => Http::response(['choices' => [['message' => ['content' => 'Общий ответ']]]]),
            };
        });

        $this->actingAs($company, 'company')->postJson("/api/chats/{$chat->id}/messages", [
            'content' => 'Сколько нам необходимо оплатить поставщикам за ноябрь месяц?',
        ])->assertCreated()
            ->assertJsonPath('widget.rows.0.supplier', 'ООО Поставщик')
            ->assertJsonPath('widget.rows.0.debt', '150.00')
            ->assertJsonPath('widget.rows.0.advance', '225.00')
            ->assertJsonPath('widget.rows.0.due', '125.00')
            ->assertJsonPath('widget.totals.due', '125.00');
        Http::assertSent(fn (Request $request) => str_contains(urldecode($request->url()), "Balance(Period=datetime'2026-12-01T00:00:00'"));
        $this->postJson("/api/chats/{$chat->id}/messages", [
            'content' => 'Какие накладные поставщиков не оплачены на 30.11.2026?',
        ])->assertCreated()
            ->assertJsonPath('widget.rows.0.document', 'Приходная накладная № 000023 от 12.11.2026')
            ->assertJsonPath('widget.rows.0.debt', '150.00');

        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'api.deepseek.com'));
    }

    public function test_chat_reads_the_correct_sides_of_accounts_payable_in_accounting(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 2));
        $company = Company::factory()->create();
        $integration = Integration::factory()->for($company)->create();
        $chat = Chat::factory()->for($integration)->for($company, 'author')->create();
        $debt = '22222222-2222-2222-2222-222222222222';
        $advance = '33333333-3333-3333-3333-333333333333';
        $dimensions = [
            'Организация_Key' => 'org', 'Валюта_Key' => 'currency',
            'ExtDimension1' => self::SUPPLIER, 'ExtDimension1_Type' => 'StandardODATA.Catalog_Контрагенты',
            'ExtDimension2' => self::CONTRACT, 'ExtDimension2_Type' => 'StandardODATA.Catalog_ДоговорыКонтрагентов',
        ];
        Http::fake(function (Request $request) use ($debt, $advance, $dimensions) {
            $url = urldecode($request->url());

            return match (true) {
                str_contains($url, '$metadata') => Http::response(FakeOneCBase::METADATA),
                str_contains($url, 'ChartOfAccounts_') => Http::response(['value' => [
                    ['Ref_Key' => $debt, 'Code' => '60.01'], ['Ref_Key' => $advance, 'Code' => '60.02'],
                ]]),
                str_contains($url, 'AccountingRegister_') => Http::response(['value' => [
                    ['Account_Key' => $debt, 'СуммаBalanceDr' => 0, 'СуммаBalanceCr' => 200.01] + $dimensions,
                    ['Account_Key' => $advance, 'СуммаBalanceDr' => 100, 'СуммаBalanceCr' => 0] + $dimensions,
                ]]),
                default => Http::response(['value' => []]),
            };
        });

        $this->actingAs($company, 'company')->postJson("/api/chats/{$chat->id}/messages", [
            'content' => 'Сколько мы должны поставщикам на конец прошлого месяца?',
        ])->assertCreated()
            ->assertJsonPath('widget.totals.debt', '200.01')
            ->assertJsonPath('widget.totals.advance', '100.00')
            ->assertJsonPath('widget.totals.due', '100.01');
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'api.deepseek.com'));
    }

    public function test_a_spelled_out_day_does_not_become_a_month_end(): void
    {
        $question = new SupplierPaymentQuestion;
        $today = CarbonImmutable::parse('2026-12-02');

        $this->assertSame('2026-11-15', $question->date('Кому мы должны на 15 ноября?', $today)?->toDateString());
        $this->assertNull($question->date('Что мы должны поставщику ООО Мартен?', $today));
        $this->assertFalse($question->matches('Сколько мы заплатили поставщикам за ноябрь?'));
        $this->assertFalse($question->matches('Сколько нам должны поставщики?'));
    }

    private function balance(string $contract, string $type, int $amount): array
    {
        return [
            'Контрагент_Key' => self::SUPPLIER,
            'Организация_Key' => 'dddddddd-dddd-dddd-dddd-dddddddddddd',
            'Договор_Key' => $contract,
            'ТипРасчетов' => $type,
            'СуммаРегBalance' => $amount,
        ];
    }
}
