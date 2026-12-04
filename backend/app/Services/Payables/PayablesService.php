<?php

namespace App\Services\Payables;

use App\Models\Integration;
use App\Services\OneCDocumentLink;
use Carbon\CarbonImmutable;

final class PayablesService
{
    public const PAGE_SIZE = 50;

    private const SUMMARY_FIELDS = ['debt', 'advance', 'due', 'overdue', 'today', 'future', 'unconfirmed'];

    public function __construct(
        private readonly PayablesSnapshots $snapshots,
        private readonly PayablesSupplierDetails $details,
        private readonly PayablesSpreadsheet $spreadsheet,
        private readonly OneCDocumentLink $links,
    ) {}

    public function list(Integration $integration, array $query): array
    {
        $report = $this->report($integration, $query);
        $table = $report->table($query['search'] ?? '', $query['sort'] ?? 'due', $query['direction'] ?? 'desc');
        $page = $query['page'] ?? 1;
        $size = self::PAGE_SIZE;

        return [
            'as_of' => $report->asOf(),
            'generated_at' => $report->snapshot()['generated_at'],
            'configuration' => $report->snapshot()['configuration'],
            'organization' => $query['organization'] ?? null,
            'organizations' => $report->organizations(),
            'notices' => $report->notices(),
            'terms_available' => $report->termsAvailable(),
            'summary' => $this->money($report->summary()),
            'selection' => $this->money($report->summary($table)),
            'total' => count($table),
            'page' => $page,
            'page_size' => $size,
            'items' => array_map(fn (array $row): array => $this->item($integration, $row), array_slice($table, ($page - 1) * $size, $size)),
        ];
    }

    public function supplier(Integration $integration, array $query, string $supplier): ?array
    {
        return $this->details->build($integration, $this->report($integration, $query), $supplier);
    }

    public function export(Integration $integration, array $query): string
    {
        $report = $this->report($integration, $query);
        $table = $report->table($query['search'] ?? '', $query['sort'] ?? 'due', $query['direction'] ?? 'desc');

        return $this->spreadsheet->render($report->asOf(), $table, $report->summary($table));
    }

    private function report(Integration $integration, array $query): PayablesReport
    {
        $snapshot = $this->snapshots->get($integration, CarbonImmutable::parse($query['date']), (bool) ($query['refresh'] ?? false));
        $organization = $query['organization'] ?? null;
        abort_if($organization !== null && ! isset($snapshot['organizations'][$organization]), 422, 'Организация не найдена в выбранной базе 1С.');

        return new PayablesReport($snapshot, $organization);
    }

    private function item(Integration $integration, array $row): array
    {
        return ['key' => $row['key'], 'name' => $row['name'], 'open_url' => $this->links->counterparty($integration, $row['key'])]
            + $this->money(array_intersect_key($row, array_flip(self::SUMMARY_FIELDS)));
    }

    private function money(array $values): array
    {
        $formatted = [];
        foreach ($values as $field => $value) {
            $formatted[$field] = $field === 'suppliers' ? $value : Cents::format($value);
        }

        return $formatted;
    }
}
