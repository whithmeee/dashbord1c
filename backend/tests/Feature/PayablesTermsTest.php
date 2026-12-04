<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeSupplierSettlements as Fake;
use Tests\Support\ReadsPayables;
use Tests\TestCase;

class PayablesTermsTest extends TestCase
{
    use ReadsPayables;
    use RefreshDatabase;

    private const REFERENCES = [
        'a' => 'eeeeeeee-eeee-eeee-eeee-00000000000a',
        'b' => 'eeeeeeee-eeee-eeee-eeee-00000000000b',
        'c' => 'eeeeeeee-eeee-eeee-eeee-00000000000c',
        'd' => 'eeeeeeee-eeee-eeee-eeee-00000000000d',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->preparePayables();
    }

    public function test_confirmed_terms_split_the_amount_to_pay_by_the_report_date(): void
    {
        Fake::fake($this->scenario());

        $this->payables()
            ->assertOk()
            ->assertJsonPath('terms_available', true)
            ->assertJsonPath('summary.due', '200.00')
            ->assertJsonPath('summary.overdue', '100.00')
            ->assertJsonPath('summary.today', '50.00')
            ->assertJsonPath('summary.future', '30.00')
            ->assertJsonPath('summary.unconfirmed', '20.00')
            ->assertJsonPath('notices', []);
    }

    public function test_a_document_without_a_term_is_never_dated_by_its_own_date(): void
    {
        $scenario = $this->scenario();
        $scenario['headers'][3] = Fake::header(self::REFERENCES['d'], '000004', '2020-01-01');
        Fake::fake($scenario);

        $this->payables()->assertJsonPath('summary.unconfirmed', '20.00')->assertJsonPath('summary.overdue', '100.00');
    }

    public function test_a_database_without_term_fields_reports_everything_as_unconfirmed(): void
    {
        Fake::fake(['metadata' => Fake::metadata(dueDates: false)] + $this->scenario());

        $this->payables()
            ->assertOk()
            ->assertJsonPath('terms_available', false)
            ->assertJsonPath('summary.due', '200.00')
            ->assertJsonPath('summary.unconfirmed', '200.00')
            ->assertJsonPath('summary.overdue', '0.00')
            ->assertJsonPath('notices.0.code', 'terms_unsupported');
    }

    public function test_an_unattributed_advance_keeps_the_whole_scope_without_a_term(): void
    {
        $scenario = $this->scenario();
        $scenario['balances'][] = Fake::balance('Аванс', 50);
        Fake::fake($scenario);

        $this->payables()
            ->assertOk()
            ->assertJsonPath('summary.debt', '200.00')
            ->assertJsonPath('summary.advance', '50.00')
            ->assertJsonPath('summary.due', '150.00')
            ->assertJsonPath('summary.unconfirmed', '150.00')
            ->assertJsonPath('summary.overdue', '0.00');
    }

    public function test_documents_that_do_not_add_up_to_the_balance_are_not_dated(): void
    {
        $scenario = $this->scenario();
        array_pop($scenario['documents']);
        Fake::fake($scenario);

        $this->payables()->assertJsonPath('summary.due', '200.00')->assertJsonPath('summary.unconfirmed', '200.00');
    }

    public function test_unreadable_document_headers_leave_the_terms_unconfirmed_and_say_so(): void
    {
        Fake::fake(['headers' => null] + $this->scenario());

        $this->payables()
            ->assertOk()
            ->assertJsonPath('summary.due', '200.00')
            ->assertJsonPath('summary.unconfirmed', '200.00')
            ->assertJsonPath('notices.0.code', 'terms_partial');
    }

    public function test_terms_and_unconfirmed_amount_always_add_up_to_the_amount_to_pay(): void
    {
        $scenario = $this->scenario();
        $scenario['balances'][] = Fake::balance('Долг', 40, Fake::OTHER_CONTRACT, Fake::SECOND_ORGANIZATION);
        Fake::fake($scenario);

        foreach ([[], ['organization' => Fake::ORGANIZATION], ['organization' => Fake::SECOND_ORGANIZATION]] as $query) {
            $summary = $this->payables($query)->assertOk()->json('summary');
            $parts = array_sum(array_map('floatval', array_intersect_key($summary, array_flip(['overdue', 'today', 'future', 'unconfirmed']))));

            $this->assertEqualsWithDelta((float) $summary['due'], $parts, 0.001);
        }
    }

    private function scenario(): array
    {
        return [
            'balances' => [Fake::balance('Долг', 200)],
            'documents' => [
                Fake::document(self::REFERENCES['a'], 100),
                Fake::document(self::REFERENCES['b'], 50),
                Fake::document(self::REFERENCES['c'], 30),
                Fake::document(self::REFERENCES['d'], 20),
            ],
            'headers' => [
                Fake::header(self::REFERENCES['a'], '000001', '2026-10-01', '2026-11-20'),
                Fake::header(self::REFERENCES['b'], '000002', '2026-11-01', '2026-11-30'),
                Fake::header(self::REFERENCES['c'], '000003', '2026-11-10', '2026-12-15'),
                Fake::header(self::REFERENCES['d'], '000004', '2026-11-15'),
            ],
        ];
    }
}
