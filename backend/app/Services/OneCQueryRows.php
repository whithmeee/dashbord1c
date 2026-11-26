<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

class OneCQueryRows
{
    public function __construct(private readonly OneCFilterBuilder $filterBuilder) {}

    /**
     * @param  array<string, string>  $types
     * @return array<string, string>
     */
    public function options(OneCQueryPlan $plan, array $types): array
    {
        $options = [];
        $select = $plan->selectedFields() ?: [(string) array_key_first($types)];
        $options['$select'] = implode(',', $select);

        $filter = $this->filterBuilder->build($plan, $types);
        if ($filter !== '') {
            $options['$filter'] = $filter;
        }

        return $options;
    }

    /**
     * Every row an aggregate needs. A long period is read month by month, a few months at a time, and a month
     * that was read lately is taken from the cache, so a follow-up question about the same data does not read 1C again.
     *
     * @param  array<string, string>  $types
     * @return list<array<string, mixed>>
     */
    public function aggregate(OneCClient $client, OneCQueryPlan $plan, array $types): array
    {
        $ttl = (int) config('services.onec.query_cache_ttl');
        $queries = [];
        $keys = [];
        $rows = [];

        foreach ($plan->monthWindows() as $index => $window) {
            $queries[$index] = $this->options($window, $types);
            $keys[$index] = $client->cacheKey('query-rows:'.hash('sha256', $plan->entity.'|'.json_encode($queries[$index], JSON_UNESCAPED_UNICODE)));
            $cached = $ttl > 0 ? Cache::get($keys[$index]) : null;

            if (is_array($cached)) {
                $rows[$index] = $cached;
            }
        }

        $missing = array_diff_key($queries, $rows);
        $fetched = $missing === [] ? [] : $client->fetchWindows(
            $plan->entity,
            $missing,
            (int) config('services.onec.query_aggregate_max_pages'),
            (int) config('services.onec.query_concurrency'),
        );

        foreach ($fetched as $index => $windowRows) {
            $rows[$index] = $windowRows;

            if ($ttl > 0 && count($windowRows) <= (int) config('services.onec.query_cache_max_rows')) {
                Cache::put($keys[$index], $windowRows, $ttl);
            }
        }

        ksort($rows);

        return array_merge([], ...array_values($rows));
    }
}
