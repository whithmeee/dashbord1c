<?php

namespace App\Services;

use InvalidArgumentException;

class OneCPlanFieldRules
{
    private const NUMERIC = ['Decimal', 'Double', 'Single', 'Int16', 'Int32', 'Int64', 'Byte'];

    private const OPERATIONS = ['sum', 'avg', 'min', 'max', 'count'];

    private const RAW_FIELDS = 8;

    public const DATE_PARTS = ['year' => 'год', 'quarter' => 'квартал', 'month' => 'месяц', 'day' => 'день'];

    /**
     * @param  array<string, string>  $types
     */
    public function require(string $field, array $types, string $where): void
    {
        if (! isset($types[$field])) {
            throw new InvalidArgumentException("Поле «{$field}» ({$where}) не найдено в объекте или недоступно.");
        }
    }

    /**
     * @param  array<string, string>  $types
     * @return list<string>
     */
    public function list(mixed $fields, array $types, int $max, string $name): array
    {
        if (! is_array($fields) || count($fields) > $max) {
            throw new InvalidArgumentException("{$name} должен быть списком не длиннее {$max}.");
        }

        $result = [];
        foreach ($fields as $field) {
            $this->require((string) $field, $types, $name);
            $result[] = (string) $field;
        }

        return array_values(array_unique($result));
    }

    /**
     * Group keys are plain fields or a date field with a part, for example Period:month.
     *
     * @param  array<string, string>  $types
     * @return list<string>
     */
    public function groupBy(mixed $fields, array $types, int $max): array
    {
        if (! is_array($fields) || count($fields) > $max) {
            throw new InvalidArgumentException("group_by должен быть списком не длиннее {$max}.");
        }

        $result = [];
        foreach ($fields as $field) {
            $key = (string) $field;
            [$base, $part] = OneCQueryPlan::splitGroupKey($key);
            $this->require($base, $types, 'group_by');

            if ($part !== null && (! isset(self::DATE_PARTS[$part]) || $types[$base] !== 'DateTime')) {
                throw new InvalidArgumentException('Часть даты в group_by: поле даты и один из вариантов '.implode(', ', array_keys(self::DATE_PARTS)).', например Period:month.');
            }
            $result[] = $key;
        }

        return array_values(array_unique($result));
    }

    /**
     * Periods come out in chronological order; everything else, by the first metric from the biggest.
     *
     * @param  list<string>  $groupBy
     * @param  list<array{field: ?string, operation: string, alias: string}>  $metrics
     * @return array{key: string, direction: string}
     */
    public function defaultOrder(array $groupBy, array $metrics): array
    {
        $period = collect($groupBy)->first(fn (string $key): bool => OneCQueryPlan::splitGroupKey($key)[1] !== null);

        return $period === null
            ? ['key' => $metrics[0]['alias'], 'direction' => 'desc']
            : ['key' => $period, 'direction' => 'asc'];
    }

    /**
     * @param  array<string, string>  $types
     * @return list<string>
     */
    public function raw(mixed $fields, array $types): array
    {
        $selected = $this->list($fields, $types, 12, 'fields');

        return $selected !== [] ? $selected : array_slice(array_keys($types), 0, self::RAW_FIELDS);
    }

    /**
     * @param  array<string, string>  $types
     * @return list<array{field: ?string, operation: string, alias: string}>
     */
    public function metrics(mixed $metrics, array $types): array
    {
        if (! is_array($metrics) || count($metrics) > 5) {
            throw new InvalidArgumentException('metrics должен быть списком не длиннее 5.');
        }

        $result = [];
        foreach ($metrics as $metric) {
            $operation = is_array($metric) ? (string) ($metric['operation'] ?? '') : '';
            $field = is_array($metric) && isset($metric['field']) ? (string) $metric['field'] : null;

            if (! in_array($operation, self::OPERATIONS, true)) {
                throw new InvalidArgumentException('operation метрики: '.implode(', ', self::OPERATIONS).'.');
            }
            if ($field !== null) {
                $this->require($field, $types, 'metrics');
            }
            if ($operation !== 'count' && ($field === null || ! in_array($types[$field], self::NUMERIC, true))) {
                throw new InvalidArgumentException("Для {$operation} нужно числовое поле.");
            }
            $result[] = ['field' => $field, 'operation' => $operation, 'alias' => $field === null ? $operation : "{$operation}_{$field}"];
        }

        return $result;
    }

    /**
     * @param  list<array{field: ?string, operation: string, alias: string}>  $metrics
     * @param  array<string, string>  $types
     */
    public function currency(array $metrics, array $types): ?string
    {
        $summed = array_filter($metrics, fn (array $metric): bool => $metric['operation'] !== 'count');
        if ($summed === []) {
            return null;
        }

        foreach (array_keys($types) as $field) {
            if (preg_match('/^Валюта.*_Key$/u', $field) === 1) {
                return $field;
            }
        }

        return null;
    }
}
