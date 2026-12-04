<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeSupplierSettlements as Fake;
use Tests\Support\ReadsPayables;
use Tests\TestCase;

class PayablesCalendarTermsTest extends TestCase
{
    use ReadsPayables;
    use RefreshDatabase;

    private const RECEIPT_A = 'eeeeeeee-eeee-eeee-eeee-00000000000a';

    private const RECEIPT_B = 'eeeeeeee-eeee-eeee-eeee-00000000000b';

    private const ORDER_A = 'ffffffff-ffff-ffff-ffff-00000000000a';

    private const ORDER_B = 'ffffffff-ffff-ffff-ffff-00000000000b';

    private const INVOICE_A = '11111111-1111-1111-1111-00000000000a';

    private const INVOICE_B = '11111111-1111-1111-1111-00000000000b';

    protected function setUp(): void
    {
        parent::setUp();

        $this->preparePayables();
    }

    public function test_a_payment_calendar_that_matches_the_receipt_dates_the_amount_to_pay(): void
    {
        Fake::fake($this->scenario());

        $this->payables()
            ->assertOk()
            ->assertJsonPath('terms_available', true)
            ->assertJsonPath('summary.due', '200.00')
            ->assertJsonPath('summary.overdue', '100.00')
            ->assertJsonPath('summary.future', '100.00')
            ->assertJsonPath('summary.unconfirmed', '0.00')
            ->assertJsonPath('notices', []);
    }

    public function test_a_receipt_created_from_the_supplier_invoice_takes_the_invoice_calendar(): void
    {
        $scenario = $this->scenario();
        $scenario['headers'][0] = Fake::header(self::RECEIPT_A, '000001', '2026-11-01', null, 100, null, null, self::INVOICE_A);
        Fake::fake($scenario);

        $this->payables()->assertJsonPath('summary.overdue', '100.00')->assertJsonPath('summary.future', '100.00');
    }

    public function test_a_calendar_total_that_differs_from_the_receipt_is_not_a_term(): void
    {
        $scenario = $this->scenario();
        $scenario['lines'][0]['СуммаОплаты'] = 60;
        Fake::fake($scenario);

        $this->payables()->assertJsonPath('summary.overdue', '0.00')->assertJsonPath('summary.future', '100.00')->assertJsonPath('summary.unconfirmed', '100.00');
    }

    public function test_a_calendar_that_does_not_cover_its_invoice_is_not_a_term(): void
    {
        $scenario = $this->scenario();
        $scenario['invoices'][0]['СуммаДокумента'] = 150;
        Fake::fake($scenario);

        $this->payables()->assertJsonPath('summary.overdue', '0.00')->assertJsonPath('summary.unconfirmed', '100.00');
    }

    public function test_installments_with_different_dates_are_not_assigned_to_one_receipt(): void
    {
        $scenario = $this->scenario();
        $scenario['lines'][0]['СуммаОплаты'] = 40;
        $scenario['lines'][] = ['Ref_Key' => self::INVOICE_A, 'ДатаОплаты' => '2026-12-20T00:00:00', 'СуммаОплаты' => 60];
        Fake::fake($scenario);

        $this->payables()->assertJsonPath('summary.overdue', '0.00')->assertJsonPath('summary.unconfirmed', '100.00');
    }

    public function test_two_receipts_on_one_order_share_no_calendar_term(): void
    {
        $scenario = $this->scenario();
        $scenario['headers'][1] = Fake::header(self::RECEIPT_B, '000002', '2026-11-05', null, 100, null, self::ORDER_A);
        Fake::fake($scenario);

        $this->payables()->assertJsonPath('summary.future', '0.00')->assertJsonPath('summary.overdue', '0.00')->assertJsonPath('summary.unconfirmed', '200.00');
    }

    public function test_a_receipt_without_an_order_stays_without_a_term(): void
    {
        $scenario = $this->scenario();
        $scenario['headers'][1] = Fake::header(self::RECEIPT_B, '000002', '2026-11-05', null, 100);
        Fake::fake($scenario);

        $this->payables()->assertJsonPath('summary.overdue', '100.00')->assertJsonPath('summary.unconfirmed', '100.00');
    }

    public function test_orders_without_a_supplier_invoice_stay_without_a_term(): void
    {
        $scenario = $this->scenario();
        $scenario['invoices'] = [];
        Fake::fake($scenario);

        $this->payables()
            ->assertJsonPath('summary.unconfirmed', '200.00')
            ->assertJsonPath('notices', []);
    }

    private function scenario(): array
    {
        return [
            'metadata' => Fake::metadata(dueDates: false, calendar: true),
            'balances' => [Fake::balance('Долг', 200)],
            'documents' => [Fake::document(self::RECEIPT_A, 100), Fake::document(self::RECEIPT_B, 100)],
            'headers' => [
                Fake::header(self::RECEIPT_A, '000001', '2026-11-01', null, 100, null, self::ORDER_A),
                Fake::header(self::RECEIPT_B, '000002', '2026-11-05', null, 100, null, self::ORDER_B),
            ],
            'invoices' => [
                ['Ref_Key' => self::INVOICE_A, 'ДокументОснование_Key' => self::ORDER_A, 'СуммаДокумента' => 100],
                ['Ref_Key' => self::INVOICE_B, 'ДокументОснование_Key' => self::ORDER_B, 'СуммаДокумента' => 100],
            ],
            'lines' => [
                ['Ref_Key' => self::INVOICE_A, 'ДатаОплаты' => '2026-11-20T00:00:00', 'СуммаОплаты' => 100],
                ['Ref_Key' => self::INVOICE_B, 'ДатаОплаты' => '2026-12-15T00:00:00', 'СуммаОплаты' => 100],
            ],
        ];
    }
}
