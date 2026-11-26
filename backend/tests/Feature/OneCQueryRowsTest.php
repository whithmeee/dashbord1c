<?php

namespace Tests\Feature;

use App\Exceptions\OneCException;
use App\Models\Integration;
use App\Services\OneCToolsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeOneCBase;
use Tests\TestCase;

class OneCQueryRowsTest extends TestCase
{
    use RefreshDatabase;

    private Integration $integration;

    private OneCToolsService $tools;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config(['services.onec.page_size' => 2, 'services.onec.query_cache_ttl' => 600]);
        $this->integration = Integration::factory()->create(['odata_url' => 'https://base.test/odata']);
        $this->tools = app(OneCToolsService::class);
    }

    public function test_pages_of_every_month_are_read_and_summed(): void
    {
        $this->fakeDocuments($this->documents());

        $rows = $this->months('2026-01-01', '2026-03-31');

        $this->assertSame([['2026-01', 150.0], ['2026-02', 20.0], ['2026-03', 5.0]], $rows);
        $this->assertSame(['2026-01-01' => 3, '2026-02-01' => 2, '2026-03-01' => 1], $this->pagesPerMonth());
    }

    public function test_the_same_data_is_not_read_from_1c_twice(): void
    {
        $this->fakeDocuments($this->documents());
        $this->months('2026-01-01', '2026-03-31');
        $requests = count($this->documentRequests());

        $again = $this->months('2026-01-01', '2026-03-31', ['limit' => 2, 'order_by' => ['field' => 'sum_СуммаДокумента', 'direction' => 'asc']]);

        $this->assertCount($requests, $this->documentRequests());
        $this->assertSame([['2026-03', 5.0], ['2026-02', 20.0]], $again);
    }

    public function test_only_months_that_were_not_read_before_are_requested(): void
    {
        $this->fakeDocuments($this->documents());
        $this->months('2026-01-01', '2026-02-28');
        $before = count($this->documentRequests());

        $rows = $this->months('2026-02-01', '2026-03-31');

        $this->assertSame([['2026-02', 20.0], ['2026-03', 5.0]], $rows);
        $this->assertCount($before + 1, $this->documentRequests());
    }

    public function test_a_different_selection_is_read_again_and_a_disabled_cache_never_stores(): void
    {
        $this->fakeDocuments($this->documents());
        $this->months('2026-01-01', '2026-01-31');
        $before = count($this->documentRequests());

        $this->months('2026-01-01', '2026-01-31', ['group_by' => ['Date:month', 'Контрагент_Key']]);
        $this->assertGreaterThan($before, count($this->documentRequests()));

        Cache::flush();
        config(['services.onec.query_cache_ttl' => 0]);
        $this->months('2026-02-01', '2026-02-28');
        $afterFirst = count($this->documentRequests());
        $this->months('2026-02-01', '2026-02-28');

        $this->assertGreaterThan($afterFirst, count($this->documentRequests()));
    }

    public function test_a_month_with_too_many_rows_is_not_cached(): void
    {
        config(['services.onec.query_cache_max_rows' => 4]);
        $this->fakeDocuments($this->documents());
        $this->months('2026-01-01', '2026-02-28');
        $before = count($this->documentRequests());

        $this->months('2026-01-01', '2026-02-28');

        $this->assertCount($before + 3, $this->documentRequests());
    }

    public function test_a_failing_month_is_reported_as_a_1c_error(): void
    {
        Http::fake([
            ...FakeOneCBase::responses(),
            '*Document_*' => fn (Request $request) => str_contains(urldecode($request->url()), '2026-02-01') ? Http::response('boom', 500) : Http::response(['value' => []]),
        ]);

        $this->expectException(OneCException::class);
        $this->expectExceptionMessage('1С ответила ошибкой 500');

        $this->months('2026-01-01', '2026-03-31');
    }

    public function test_a_lost_connection_is_reported_as_a_1c_error(): void
    {
        Http::fake([
            ...FakeOneCBase::responses(),
            '*Document_*' => fn () => throw new ConnectionException('timed out'),
        ]);

        $this->expectException(OneCException::class);
        $this->expectExceptionMessage('Не удалось подключиться к 1С');

        $this->months('2026-01-01', '2026-03-31');
    }

    /**
     * @param  array<string, mixed>  $override
     * @return list<array{0: string, 1: float}>
     */
    private function months(string $from, string $to, array $override = []): array
    {
        $widget = $this->tools->execute($this->integration, 'query_1c', $override + [
            'entity' => 'Document_РеализацияТоваровУслуг',
            'period' => ['from' => $from, 'to' => $to],
            'group_by' => ['Date:month'],
            'metrics' => [['field' => 'СуммаДокумента', 'operation' => 'sum']],
            'limit' => 50,
        ])['widget'];

        return array_map(fn (array $row): array => [$row['Date:month'], $row['sum_СуммаДокумента']], array_values(array_filter(
            $widget['rows'],
            fn (array $row): bool => isset($row['Date:month']),
        )));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function documents(): array
    {
        $row = fn (string $date, int $amount): array => ['Date' => $date, 'Контрагент_Key' => 'buyer-1', 'ВалютаДокумента_Key' => 'cur-rub', 'СуммаДокумента' => $amount];

        return [
            $row('2026-01-03T10:00:00', 10), $row('2026-01-09T10:00:00', 20), $row('2026-01-15T10:00:00', 30),
            $row('2026-01-20T10:00:00', 40), $row('2026-01-28T10:00:00', 50),
            $row('2026-02-05T10:00:00', 5), $row('2026-02-14T10:00:00', 15),
            $row('2026-03-02T10:00:00', 5),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $documents
     */
    private function fakeDocuments(array $documents): void
    {
        Http::fake([
            ...FakeOneCBase::responses(),
            '*Document_*' => function (Request $request) use ($documents) {
                $url = urldecode($request->url());
                preg_match("/Date ge datetime'([^']+)' and Date le datetime'([^']+)'/u", $url, $period);
                preg_match('/\$skip=(\d+)/', $url, $skip);
                preg_match('/\$top=(\d+)/', $url, $top);
                $inside = array_values(array_filter($documents, fn (array $row): bool => $row['Date'] >= $period[1] && $row['Date'] <= $period[2]));

                return Http::response(['value' => array_slice($inside, (int) $skip[1], (int) $top[1])]);
            },
        ]);
    }

    /**
     * @return list<Request>
     */
    private function documentRequests(): array
    {
        return collect(Http::recorded())
            ->map(fn (array $pair): Request => $pair[0])
            ->filter(fn (Request $request): bool => str_contains(urldecode($request->url()), 'Document_РеализацияТоваровУслуг'))
            ->values()
            ->all();
    }

    /**
     * @return array<string, int>
     */
    private function pagesPerMonth(): array
    {
        $pages = [];
        foreach ($this->documentRequests() as $request) {
            preg_match("/Date ge datetime'(\d{4}-\d{2}-\d{2})/", urldecode($request->url()), $start);
            $pages[$start[1]] = ($pages[$start[1]] ?? 0) + 1;
        }

        return $pages;
    }
}
