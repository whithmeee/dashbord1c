<?php

namespace Tests\Feature;

use App\Exceptions\OneCRejectedException;
use App\Models\Integration;
use App\Services\OneCToolsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\Support\FakeOneCBase;
use Tests\TestCase;

class OneCQueryDatePartTest extends TestCase
{
    use RefreshDatabase;

    private Integration $integration;

    private OneCToolsService $tools;

    protected function setUp(): void
    {
        parent::setUp();

        $this->integration = Integration::factory()->create(['odata_url' => 'https://base.test/odata']);
        $this->tools = app(OneCToolsService::class);
    }

    public function test_a_whole_year_is_grouped_by_month_in_one_query_in_chronological_order(): void
    {
        $this->fakeSales();

        $widget = $this->aggregate(['group_by' => ['Date:month'], 'period' => ['from' => '2026-01-01', 'to' => '2026-12-31']])['widget'];

        $this->assertSame([
            ['Date:month' => '2026-01', 'ВалютаДокумента_Key' => 'руб.', 'sum_СуммаДокумента' => 300.0],
            ['Date:month' => '2026-02', 'ВалютаДокумента_Key' => 'руб.', 'sum_СуммаДокумента' => 50.5],
            ['Date:month' => '2026-11', 'ВалютаДокумента_Key' => 'руб.', 'sum_СуммаДокумента' => 1000.0],
        ], $widget['rows']);
        $this->assertSame('Date (месяц)', $widget['columns'][0]['label']);
        $this->assertSame('Date:month', $widget['columns'][0]['key']);
        $this->assertSame(1350.5, $widget['totals']->{'sum_СуммаДокумента'});
        Http::assertSent(fn (Request $request): bool => str_contains(urldecode($request->url()), 'Document_РеализацияТоваровУслуг')
            && preg_match('/\$select=Date,/u', urldecode($request->url())) === 1);
        Http::assertNotSent(fn (Request $request): bool => str_contains(urldecode($request->url()), 'Date:month'));
    }

    public function test_quarters_years_and_days_use_stable_labels(): void
    {
        $this->fakeSales();

        $quarters = $this->aggregate(['group_by' => ['Date:quarter']])['widget']['rows'];
        $years = $this->aggregate(['group_by' => ['Date:year']])['widget']['rows'];
        $days = $this->aggregate(['group_by' => ['Date:day']])['widget']['rows'];

        $this->assertSame(['2026-Q1', '2026-Q4'], array_column($quarters, 'Date:quarter'));
        $this->assertSame([1350.5], array_column($years, 'sum_СуммаДокумента'));
        $this->assertSame('2026', $years[0]['Date:year']);
        $this->assertSame(['2026-01-05', '2026-01-20', '2026-02-10', '2026-11-03'], array_column($days, 'Date:day'));
    }

    public function test_date_part_can_be_combined_with_another_field_and_ordered_explicitly(): void
    {
        $this->fakeSales();

        $rows = $this->aggregate([
            'group_by' => ['Date:month', 'Контрагент_Key'],
            'order_by' => ['field' => 'sum_СуммаДокумента', 'direction' => 'desc'],
        ])['widget']['rows'];

        $this->assertSame('2026-11', $rows[0]['Date:month']);
        $this->assertSame('Бета', $rows[0]['Контрагент_Key']);
    }

    public function test_unsupported_parts_and_non_date_fields_are_rejected(): void
    {
        $this->fakeSales();

        foreach (['Date:week', 'Контрагент_Key:month', 'Выдуманное:month'] as $key) {
            try {
                $this->aggregate(['group_by' => [$key]]);
                $this->fail("{$key} was accepted");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_aggregates_are_limited_by_their_own_page_cap(): void
    {
        config(['services.onec.query_max_pages' => 1, 'services.onec.query_aggregate_max_pages' => 3, 'services.onec.page_size' => 2]);
        $this->fakeSales();

        try {
            $this->aggregate(['group_by' => ['Date:month']]);
            $this->fail('Endless paging was not stopped');
        } catch (OneCRejectedException) {
            $january = collect(Http::recorded())->filter(fn (array $pair): bool => str_contains(urldecode($pair[0]->url()), "Date ge datetime'2026-01-01T00:00:00'"));
            $this->assertCount(3, $january);
        }
    }

    public function test_a_long_period_is_read_month_by_month(): void
    {
        $this->fakeSales();

        $this->aggregate(['group_by' => ['Date:month'], 'period' => ['from' => '2026-01-15', 'to' => '2026-03-10']]);

        $this->assertSame([
            ['2026-01-15', '2026-01-31'],
            ['2026-02-01', '2026-02-28'],
            ['2026-03-01', '2026-03-10'],
        ], $this->requestedWindows());
    }

    public function test_a_whole_year_is_twelve_windows_and_a_short_period_stays_one(): void
    {
        $this->fakeSales();
        $this->aggregate(['group_by' => ['Date:month']]);

        $windows = $this->requestedWindows();
        $this->assertCount(12, $windows);
        $this->assertSame(['2026-01-01', '2026-01-31'], $windows[0]);
        $this->assertSame(['2026-12-01', '2026-12-31'], $windows[11]);

        Cache::flush();
        $this->fakeSales();
        $this->aggregate(['group_by' => ['Date:day'], 'period' => ['from' => '2026-02-01', 'to' => '2026-02-28']]);

        $this->assertSame([['2026-02-01', '2026-02-28']], $this->requestedWindows());
    }

    public function test_rows_of_different_windows_are_not_counted_twice(): void
    {
        $this->fakeSales();

        $rows = $this->aggregate(['group_by' => ['Контрагент_Key']])['widget']['rows'];

        $this->assertSame(['Бета' => 1000.0, 'Альфа' => 350.5], array_column($rows, 'sum_СуммаДокумента', 'Контрагент_Key'));
    }

    /**
     * @return list<array{0: string, 1: string}> the dates every document request selected
     */
    private function requestedWindows(): array
    {
        $windows = [];
        foreach (Http::recorded() as [$request]) {
            $url = urldecode($request->url());
            if (str_contains($url, 'Document_РеализацияТоваровУслуг')
                && preg_match("/Date ge datetime'(\d{4}-\d{2}-\d{2})T00:00:00' and Date le datetime'(\d{4}-\d{2}-\d{2})T23:59:59'/u", $url, $period) === 1) {
                $windows[] = [$period[1], $period[2]];
            }
        }

        return $windows;
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function aggregate(array $override): array
    {
        return $this->tools->execute($this->integration, 'query_1c', $override + [
            'entity' => 'Document_РеализацияТоваровУслуг',
            'period' => ['from' => '2026-01-01', 'to' => '2026-12-31'],
            'metrics' => [['field' => 'СуммаДокумента', 'operation' => 'sum']],
            'limit' => 50,
        ]);
    }

    private function fakeSales(): void
    {
        Http::fake(FakeOneCBase::responses([
            ['Date' => '2026-01-05T10:00:00', 'Контрагент_Key' => 'buyer-1', 'ВалютаДокумента_Key' => 'cur-rub', 'СуммаДокумента' => 100],
            ['Date' => '2026-01-20T12:30:00', 'Контрагент_Key' => 'buyer-1', 'ВалютаДокумента_Key' => 'cur-rub', 'СуммаДокумента' => 200],
            ['Date' => '2026-02-10T09:00:00', 'Контрагент_Key' => 'buyer-1', 'ВалютаДокумента_Key' => 'cur-rub', 'СуммаДокумента' => 50.5],
            ['Date' => '2026-11-03T15:45:00', 'Контрагент_Key' => 'buyer-2', 'ВалютаДокумента_Key' => 'cur-rub', 'СуммаДокумента' => 1000],
        ]));
    }
}
