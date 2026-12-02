<?php

namespace App\Services\Receivables;

use App\Models\Integration;
use App\Services\OneCDocumentLink;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class ReceivablesService
{
    private const CACHE_SECONDS = 600;

    private const DETAILS_LIMIT = 200;

    private const DEBT_PAGE_SIZE = 25;

    public function __construct(
        private readonly ReceivablesInspector $inspector,
        private readonly ReceivablesSpreadsheet $spreadsheet,
        private readonly OneCDocumentLink $links,
        private readonly UnfDebtDocuments $unfDocuments,
        private readonly ReceivablesSettlements $settlements,
    ) {}

    public function summary(Integration $integration, string $month, bool $refresh): array
    {
        $snapshot = $this->snapshot($integration, $month, $refresh);
        unset($snapshot['issues'], $snapshot['debtors'], $snapshot['debt']);

        return $snapshot;
    }

    public function debtReport(Integration $integration, string $month): array
    {
        $report = $this->snapshot($integration, $month, false);

        return array_intersect_key($report, array_fill_keys(['debt', 'basis', 'snapshot_id'], true));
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

    public function debt(Integration $integration, string $month, string $id, int $page): array
    {
        $snapshot = $this->existingSnapshot($integration, $month, $id);
        $items = array_values($snapshot['debt']['positions']);

        return [
            'outstanding' => $snapshot['outstanding'],
            'generated_at' => $snapshot['generated_at'],
            ...$this->paginated($items, $page, fn (array $item): array => $item + [
                'open_url' => $this->links->counterparty($integration, $item['counterparty_key']),
            ]),
        ];
    }

    public function debtDocuments(Integration $integration, string $month, string $id, string $counterparty, int $page): array
    {
        $snapshot = $this->existingSnapshot($integration, $month, $id);
        $position = $snapshot['debt']['positions'][$counterparty] ?? null;
        abort_if($position === null, 404);

        $data = ['state' => 'available', 'items' => $snapshot['debt']['documents'][$counterparty] ?? []];
        if (($snapshot['basis'] ?? null) === 'settlements' && ($position['shipped'] != 0 || $position['paid'] != 0)) {
            $data = Cache::remember(
                $integration->onecCacheKey("receivables-debt-documents:{$id}:{$counterparty}"),
                self::CACHE_SECONDS,
                fn (): array => $this->unfDocuments->forMonth($integration, $month, $position),
            );
        }
        usort($data['items'], fn (array $a, array $b): int => [$b['date'], $b['number']] <=> [$a['date'], $a['number']]);

        return [
            'state' => $data['state'],
            ...$this->paginated($data['items'], $page, function (array $document) use ($integration): array {
                $presented = array_diff_key($document, ['ref' => true, 'entity' => true]);

                return $presented + ['open_url' => $this->links->document($integration, $document['entity'], $document['ref'])];
            }),
        ];
    }

    private function paginated(array $items, int $page, callable $present): array
    {
        return [
            'total' => count($items),
            'page' => $page,
            'page_size' => self::DEBT_PAGE_SIZE,
            'items' => array_map($present, array_slice($items, ($page - 1) * self::DEBT_PAGE_SIZE, self::DEBT_PAGE_SIZE)),
        ];
    }

    private function existingSnapshot(Integration $integration, string $month, string $id): array
    {
        $snapshot = Cache::get($this->cacheKey($integration, $month));
        abort_unless(($snapshot['snapshot_id'] ?? null) === $id, 409, 'Отчёт обновился или устарел. Повторите сканирование и откройте расшифровку.');

        return $snapshot;
    }

    private function cacheKey(Integration $integration, string $month): string
    {
        return $integration->onecCacheKey("receivables:v4:{$month}");
    }

    private function checkItems(array $snapshot, string $check): array
    {
        return array_values(array_filter($snapshot['issues'], fn (array $issue): bool => $issue['check'] === $check));
    }

    private function snapshot(Integration $integration, string $month, bool $refresh): array
    {
        $key = $this->cacheKey($integration, $month);

        if ($refresh) {
            Cache::forget($key);
        }

        return Cache::remember($key, self::CACHE_SECONDS, function () use ($integration, $month): array {
            $snapshot = $this->inspector->inspect($integration, CarbonImmutable::createFromFormat('!Y-m', $month));

            return $this->settlements->enrich($integration, $month, $snapshot) + ['snapshot_id' => (string) Str::uuid()];
        });
    }
}
