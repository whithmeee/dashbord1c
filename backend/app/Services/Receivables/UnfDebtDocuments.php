<?php

namespace App\Services\Receivables;

use App\Models\Integration;
use App\Services\OneCClient;
use App\Services\OneCSchemaIndex;
use Carbon\CarbonImmutable;

final class UnfDebtDocuments
{
    private const RECORDS = 'AccumulationRegister_РасчетыСПокупателями_RecordType';

    public function __construct(private readonly OneCSchemaIndex $index) {}

    public function forMonth(Integration $integration, string $month, array $position): array
    {
        $client = new OneCClient($integration);
        $fields = $this->index->load($client)[self::RECORDS] ?? [];
        if (! isset($fields['Period'], $fields['RecordType'], $fields['ТипРасчетов'], $fields['Контрагент_Key'], $fields['СуммаРег'])) {
            return ['state' => 'unavailable', 'items' => []];
        }

        $start = CarbonImmutable::createFromFormat('!Y-m', $month);
        $from = $start->format('Y-m-d\T00:00:00');
        $to = $start->addMonth()->format('Y-m-d\T00:00:00');
        $key = $position['counterparty_key'];
        $filter = "Period ge datetime'{$from}' and Period lt datetime'{$to}' and Контрагент_Key eq guid'{$key}' and ТипРасчетов eq 'Долг'";
        if (isset($fields['Active'])) {
            $filter .= ' and Active eq true';
        }

        $rows = $client->fetchAll(self::RECORDS, [
            '$select' => implode(',', ['Period', 'RecordType', 'СуммаРег', ...(isset($fields['Recorder']) ? ['Recorder', 'Recorder_Type'] : [])]),
            '$filter' => $filter,
        ], (int) config('services.onec.query_max_pages'), pageSize: 250);

        return $this->group($rows, $position);
    }

    private function group(array $rows, array $position): array
    {
        $totals = ['shipped' => 0, 'paid' => 0];
        $items = [];
        foreach ($rows as $index => $row) {
            if (! isset($row['Period'], $row['RecordType']) || ! is_numeric($row['СуммаРег'] ?? null)
                || ! in_array($row['RecordType'], ['Receipt', 'Expense'], true)) {
                return ['state' => 'unavailable', 'items' => []];
            }

            $direction = $row['RecordType'] === 'Receipt' ? 'shipped' : 'paid';
            $amount = (int) round(abs((float) $row['СуммаРег']) * 100);
            $totals[$direction] += $amount;
            $date = substr((string) $row['Period'], 0, 10);
            $type = (string) ($row['Recorder_Type'] ?? '');
            $entity = str_starts_with($type, 'StandardODATA.Document_') ? substr($type, strlen('StandardODATA.')) : '';
            $ref = (string) ($row['Recorder'] ?? '');
            $id = $ref === '' || $entity === '' ? (string) $index : "{$entity}:{$ref}:{$direction}:{$date}";
            $items[$id] ??= ['direction' => $direction, 'date' => $date, 'number' => '', 'entity' => $entity, 'ref' => $ref, 'amount' => 0.0];
            $items[$id]['amount'] += $amount / 100;
        }

        if ($totals['shipped'] !== (int) round($position['shipped'] * 100) || $totals['paid'] !== (int) round($position['paid'] * 100)) {
            return ['state' => 'changed', 'items' => []];
        }

        return ['state' => 'available', 'items' => array_values($items)];
    }
}
