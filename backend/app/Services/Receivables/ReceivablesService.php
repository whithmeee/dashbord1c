<?php

namespace App\Services\Receivables;

use App\Models\Integration;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

class ReceivablesService
{
    private const CACHE_SECONDS = 600;

    private const DETAILS_LIMIT = 200;

    public function __construct(
        private readonly ReceivablesInspector $inspector,
        private readonly ReceivablesSpreadsheet $spreadsheet,
    ) {}

    public function summary(Integration $integration, string $month, bool $refresh): array
    {
        $snapshot = $this->snapshot($integration, $month, $refresh);
        unset($snapshot['issues'], $snapshot['debtors']);

        return $snapshot;
    }

    public function export(Integration $integration, string $month): string
    {
        return $this->spreadsheet->render($this->snapshot($integration, $month, false)['debtors']);
    }

    public function details(Integration $integration, string $month, string $check): array
    {
        $items = array_values(array_filter(
            $this->snapshot($integration, $month, false)['issues'],
            fn (array $issue): bool => $issue['check'] === $check,
        ));

        return [
            'check' => $check,
            'total' => count($items),
            'items' => array_slice($items, 0, self::DETAILS_LIMIT),
        ];
    }

    private function snapshot(Integration $integration, string $month, bool $refresh): array
    {
        $key = $integration->onecCacheKey("receivables:v2:{$month}");

        if ($refresh) {
            Cache::forget($key);
        }

        return Cache::remember($key, self::CACHE_SECONDS, fn (): array => $this->inspector->inspect(
            $integration,
            CarbonImmutable::createFromFormat('!Y-m', $month),
        ));
    }
}
