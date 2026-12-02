<?php

namespace App\Services;

use App\Exceptions\OneCException;
use App\Models\Integration;
use App\Services\Receivables\ReceivablesCounterpartyNames;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

final class ChatSupplierDocuments
{
    private const LIMIT = 50;

    private const TITLES = [
        'Document_ПриходнаяНакладная' => 'Приходная накладная',
        'Document_ПоступлениеТоваровУслуг' => 'Поступление товаров и услуг',
        'Document_АктВыполненныхРабот' => 'Акт выполненных работ',
        'Document_КорректировкаПоступления' => 'Корректировка поступления',
        'Document_СчетНаОплатуПоставщика' => 'Счёт поставщика',
        'Document_СчетНаОплатуВходящий' => 'Счёт поставщика',
    ];

    public function __construct(private readonly ReceivablesCounterpartyNames $names, private readonly OneCDocumentLink $links) {}

    public function widget(Integration $integration, OneCClient $client, array $schema, CarbonImmutable $date, array $totals, array $balances): ?array
    {
        $bySupplier = [];
        foreach ($balances as $row) {
            $type = $row['document_type'] ?? '';
            $ref = $row['document'] ?? '';
            $key = $row['counterparty'];
            if ($row['debt'] <= 0 || ! isset($totals[$key]) || ! Str::isUuid($ref)
                || ! is_string($type) || ! preg_match('/^StandardODATA\.(Document_[\p{L}\d_]+)$/u', $type, $match)) {
                continue;
            }

            $entity = $match[1];
            $rowKey = $entity.':'.$ref;
            $bySupplier[$key][$rowKey] ??= ['supplier' => $key, 'entity' => $entity, 'reference' => $ref, 'cents' => 0];
            $bySupplier[$key][$rowKey]['cents'] += (int) round($row['debt'] * 100);
        }

        $confirmed = [];
        foreach ($bySupplier as $key => $documents) {
            if (array_sum(array_column($documents, 'cents')) === $totals[$key]['debt']) {
                array_push($confirmed, ...array_values($documents));
            }
        }
        if ($confirmed === []) {
            return null;
        }
        usort($confirmed, fn (array $a, array $b): int => $b['cents'] <=> $a['cents']);
        $shown = array_slice($confirmed, 0, self::LIMIT);
        $refs = array_values(array_filter(array_column($shown, 'supplier'), fn (string $key): bool => Str::isUuid($key)));
        try {
            $names = $this->names->load($client, $schema, $refs);
        } catch (OneCException) {
            $names = [];
        }
        $labels = $this->documentNames($client, $schema, $shown);
        $rows = array_map(fn (array $row): array => [
            'supplier' => $names[$row['supplier']] ?? 'Поставщик без названия в публикации 1С',
            'document' => $labels[$row['entity']][$row['reference']] ?? (self::TITLES[$row['entity']] ?? 'Документ 1С').' · номер недоступен',
            'debt' => number_format($row['cents'] / 100, 2, '.', ''),
            'open_url' => $this->links->document($integration, $row['entity'], $row['reference']),
        ], $shown);
        $columns = [
            ['key' => 'supplier', 'label' => 'Поставщик', 'type' => 'string'],
            ['key' => 'document', 'label' => 'Документ расчётов', 'type' => 'string'],
            ['key' => 'debt', 'label' => 'Непогашенный остаток', 'type' => 'money'],
            ['key' => 'open_url', 'label' => 'Источник', 'type' => 'link'],
        ];
        $note = 'В таблице остатки в валюте учёта 1С до возможного зачёта авансов. Общая сумма к оплате указана в ответе выше.';
        if (array_sum(array_column($confirmed, 'cents')) < array_sum(array_column($totals, 'debt'))) {
            $note .= ' Часть долга в 1С ведётся без подтверждённой разбивки по документам. Она входит в общий итог.';
        }

        return OneCWidget::make('Непогашенные документы на '.$date->format('d.m.Y'), $columns, $rows, []) + [
            'rows_total' => count($confirmed), 'note' => $note,
        ];
    }

    private function documentNames(OneCClient $client, array $schema, array $rows): array
    {
        $keys = [];
        foreach ($rows as $row) {
            $keys[$row['entity']][$row['reference']] = true;
        }

        $names = [];
        foreach ($keys as $entity => $references) {
            if (! isset($schema[$entity]['Number'], $schema[$entity]['Date'])) {
                continue;
            }
            foreach (array_chunk(array_keys($references), 15) as $chunk) {
                try {
                    $filter = implode(' or ', array_map(fn (string $ref): string => "Ref_Key eq guid'{$ref}'", $chunk));
                    $documents = $client->fetchTop($entity, ['$select' => 'Ref_Key,Number,Date', '$filter' => $filter], count($chunk));
                    foreach ($documents as $doc) {
                        $number = trim((string) ($doc['Number'] ?? ''));
                        $date = substr((string) ($doc['Date'] ?? ''), 0, 10);
                        $title = self::TITLES[$entity] ?? 'Документ 1С';
                        $names[$entity][$doc['Ref_Key']] = $title.($number === '' ? '' : ' № '.$number).($date === '' ? '' : ' от '.implode('.', array_reverse(explode('-', $date))));
                    }
                } catch (OneCException) {
                    continue;
                }
            }
        }

        return $names;
    }
}
