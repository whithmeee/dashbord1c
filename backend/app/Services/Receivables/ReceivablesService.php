<?php

namespace App\Services\Receivables;

use App\Models\Integration;
use App\Services\OneCDocumentLink;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

class ReceivablesService
{
    private const CACHE_SECONDS = 600;

    private const DETAILS_LIMIT = 200;

    public function __construct(
        private readonly ReceivablesInspector $inspector,
        private readonly ReceivablesSpreadsheet $spreadsheet,
        private readonly OneCDocumentLink $links,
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
        $items = $this->checkItems($this->snapshot($integration, $month, false), $check);

        return [
            'check' => $check,
            'total' => count($items),
            'items' => array_map(fn (array $item): array => $item + [
                'open_url' => $this->links->counterparty($integration, $item['counterparty_key']),
            ], array_slice($items, 0, self::DETAILS_LIMIT)),
        ];
    }

    public function exportCheck(Integration $integration, string $month, string $check): string
    {
        $snapshot = $this->snapshot($integration, $month, false);

        return $this->spreadsheet->renderCheck($check, $this->checkItems($snapshot, $check), ($snapshot['basis'] ?? null) === 'settlements');
    }

    private function checkItems(array $snapshot, string $check): array
    {
        return array_values(array_filter($snapshot['issues'], fn (array $issue): bool => $issue['check'] === $check));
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
