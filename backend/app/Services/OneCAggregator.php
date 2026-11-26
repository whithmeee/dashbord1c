<?php

namespace App\Services;

class OneCAggregator
{
    private const SCALE = 10000;

    /**
     * Group rows and compute metrics in PHP with integer arithmetic scaled by 10^4.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public function run(OneCQueryPlan $plan, array $rows): array
    {
        $groups = [];

        foreach ($rows as $row) {
            $values = array_map(fn (string $key): mixed => $this->groupValue($row, $key), $plan->groupBy);
            $key = (string) json_encode($values);
            $groups[$key] ??= ['values' => $values, 'rows' => []];
            $groups[$key]['rows'][] = $row;
        }

        return array_values(array_map(fn (array $group): array => $this->result($plan, $group), $groups));
    }

    /**
     * @param  array{values: list<mixed>, rows: list<array<string, mixed>>}  $group
     * @return array<string, mixed>
     */
    private function result(OneCQueryPlan $plan, array $group): array
    {
        $result = array_combine($plan->groupBy, $group['values']) ?: [];

        foreach ($plan->metrics as $metric) {
            $result[$metric['alias']] = $this->metric($metric, $group['rows']);
        }

        return $result;
    }

    /**
     * @param  array{field: ?string, operation: string, alias: string}  $metric
     * @param  list<array<string, mixed>>  $rows
     */
    private function metric(array $metric, array $rows): int|float
    {
        $values = $metric['field'] === null
            ? array_fill(0, count($rows), 0)
            : array_values(array_filter(
                array_map(fn (array $row): ?int => $this->scaled($row[$metric['field']] ?? null), $rows),
                fn (?int $value): bool => $value !== null,
            ));

        if ($metric['operation'] === 'count') {
            return count($values);
        }

        if ($values === []) {
            return 0;
        }

        $result = match ($metric['operation']) {
            'sum' => array_sum($values),
            'avg' => array_sum($values) / count($values),
            'min' => min($values),
            default => max($values),
        };

        return round($result / self::SCALE, 4);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function groupValue(array $row, string $key): mixed
    {
        [$field, $part] = OneCQueryPlan::splitGroupKey($key);
        $value = $row[$field] ?? null;

        if ($part === null) {
            return $value;
        }

        if (! is_string($value) || preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $value, $date) !== 1) {
            return null;
        }

        return match ($part) {
            'year' => $date[1],
            'quarter' => $date[1].'-Q'.(intdiv((int) $date[2] - 1, 3) + 1),
            'month' => $date[1].'-'.$date[2],
            default => "{$date[1]}-{$date[2]}-{$date[3]}",
        };
    }

    private function scaled(mixed $value): ?int
    {
        return is_numeric($value) ? (int) round((float) $value * self::SCALE) : null;
    }
}
