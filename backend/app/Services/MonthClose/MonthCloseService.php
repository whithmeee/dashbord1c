<?php

namespace App\Services\MonthClose;

use App\Models\Integration;
use App\Services\OneCClient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

class MonthCloseService
{
    private const CACHE_SECONDS = 600;

    private const DETAILS_LIMIT = 200;

    public function __construct(
        private readonly MonthCloseInspector $inspector,
        private readonly MonthCloseTurnoverLabels $turnoverLabels,
        private readonly MonthCloseSpreadsheet $spreadsheet,
    ) {}

    public function summary(Integration $integration, string $month, bool $refresh): array
    {
        $snapshot = $this->snapshot($integration, $month, $refresh);
        unset($snapshot['issues']);

        return $snapshot;
    }

    public function details(Integration $integration, string $month, string $check): array
    {
        $items = $this->issues($integration, $month, $check);

        return [
            'check' => $check,
            'total' => count($items),
            'items' => $this->labelled($integration, $check, array_slice($items, 0, self::DETAILS_LIMIT)),
        ];
    }

    public function export(Integration $integration, string $month, string $check): string
    {
        return $this->spreadsheet->render($check, $this->labelled($integration, $check, $this->issues($integration, $month, $check)));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function issues(Integration $integration, string $month, string $check): array
    {
        $snapshot = $this->snapshot($integration, $month, false);
        abort_unless(in_array($check, array_column($snapshot['checks'], 'key'), true), 404);

        return array_values(array_filter(
            $snapshot['issues'],
            fn (array $issue): bool => $issue['check'] === $check,
        ));
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function labelled(Integration $integration, string $check, array $items): array
    {
        return $check === MonthCloseTurnover::CHECK ? $this->turnoverLabels->describe(new OneCClient($integration), $items) : $items;
    }

    private function snapshot(Integration $integration, string $month, bool $refresh): array
    {
        $key = $integration->onecCacheKey("month-close:v3:{$month}");

        if ($refresh) {
            Cache::forget($key);
        }

        return Cache::remember($key, self::CACHE_SECONDS, fn (): array => $this->inspector->inspect(
            $integration,
            CarbonImmutable::createFromFormat('!Y-m', $month),
        ));
    }
}
