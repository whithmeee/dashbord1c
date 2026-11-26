<?php

namespace App\Services;

use Carbon\CarbonImmutable;

final class OneCQueryPlan
{
    /**
     * @param  list<array{field: string, op: string, value: mixed}>  $filters
     * @param  list<string>  $fields
     * @param  list<string>  $groupBy
     * @param  list<array{field: ?string, operation: string, alias: string}>  $metrics
     * @param  array{key: string, direction: string}|null  $orderBy
     * @param  array<string, string>  $references
     */
    public function __construct(
        public readonly string $entity,
        public readonly bool $isDocument,
        public readonly ?string $dateField,
        public readonly ?CarbonImmutable $from,
        public readonly ?CarbonImmutable $to,
        public readonly array $filters,
        public readonly array $fields,
        public readonly array $groupBy,
        public readonly array $metrics,
        public readonly ?array $orderBy,
        public readonly int $limit,
        public readonly array $references,
        public readonly ?string $currencyField,
    ) {}

    public function withPeriod(CarbonImmutable $from, CarbonImmutable $to): self
    {
        return new self(
            entity: $this->entity,
            isDocument: $this->isDocument,
            dateField: $this->dateField,
            from: $from,
            to: $to,
            filters: $this->filters,
            fields: $this->fields,
            groupBy: $this->groupBy,
            metrics: $this->metrics,
            orderBy: $this->orderBy,
            limit: $this->limit,
            references: $this->references,
            currencyField: $this->currencyField,
        );
    }

    /**
     * A long period is read month by month: 1C answers deep pages of one big selection ever slower.
     *
     * @return list<self>
     */
    public function monthWindows(): array
    {
        if ($this->from === null || $this->to === null || $this->from->diffInDays($this->to) < 31) {
            return [$this];
        }

        $windows = [];
        for ($start = $this->from; $start->lessThanOrEqualTo($this->to); $start = $end->addDay()) {
            $end = min($start->endOfMonth()->startOfDay(), $this->to);
            $windows[] = $this->withPeriod($start, $end);
        }

        return $windows;
    }

    public function isAggregate(): bool
    {
        return $this->metrics !== [];
    }

    /**
     * @return list<string>
     */
    public function selectedFields(): array
    {
        if (! $this->isAggregate()) {
            return $this->fields;
        }

        $metricFields = array_filter(array_column($this->metrics, 'field'));

        $groupFields = array_map(fn (string $key): string => self::splitGroupKey($key)[0], $this->groupBy);

        return array_values(array_unique([...$groupFields, ...$metricFields]));
    }

    /**
     * @return array{0: string, 1: ?string} the field and the date part of a group key
     */
    public static function splitGroupKey(string $key): array
    {
        [$field, $part] = array_pad(explode(':', $key, 2), 2, null);

        return [$field, $part];
    }
}
