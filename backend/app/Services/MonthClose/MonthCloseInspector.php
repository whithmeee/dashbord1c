<?php

namespace App\Services\MonthClose;

use App\Exceptions\OneCRejectedException;
use App\Models\Integration;
use App\Services\OneCClient;
use App\Services\OneCConfiguration;
use App\Services\OneCDocumentLink;
use App\Services\OneCSchemaIndex;
use Carbon\CarbonImmutable;

class MonthCloseInspector
{
    private const ACCOUNTING_DOCUMENTS = [
        OneCConfiguration::ACCOUNTING_SALE => 'Реализация товаров и услуг',
        OneCConfiguration::ACCOUNTING_RECEIPT => 'Поступление товаров и услуг',
        'Document_СчетФактураВыданный' => 'Счёт-фактура выданный',
        'Document_СчетФактураПолученный' => 'Счёт-фактура полученный',
        'Document_ПоступлениеНаРасчетныйСчет' => 'Поступление на расчётный счёт',
        'Document_СписаниеСРасчетногоСчета' => 'Списание с расчётного счёта',
        'Document_ПриходныйКассовыйОрдер' => 'Приходный кассовый ордер',
        'Document_РасходныйКассовыйОрдер' => 'Расходный кассовый ордер',
        'Document_АвансовыйОтчет' => 'Авансовый отчёт',
    ];

    private const UNF_DOCUMENTS = [
        OneCConfiguration::UNF_SALE => 'Расходная накладная',
        OneCConfiguration::UNF_RECEIPT => 'Приходная накладная',
        'Document_АктВыполненныхРабот' => 'Акт выполненных работ',
        'Document_ПоступлениеНаСчет' => 'Поступление на счёт',
        'Document_РасходСоСчета' => 'Расход со счёта',
        'Document_ПоступлениеВКассу' => 'Поступление в кассу',
        'Document_РасходИзКассы' => 'Расход из кассы',
        'Document_АвансовыйОтчет' => 'Авансовый отчёт',
    ];

    private const FIELDS = ['Ref_Key', 'Number', 'Date', 'Posted', 'Контрагент_Key', 'СуммаДокумента'];

    public function __construct(
        private readonly OneCSchemaIndex $schemaIndex,
        private readonly MonthCloseRules $rules,
        private readonly MonthCloseTurnover $turnover,
        private readonly MonthCloseInvoices $invoices,
        private readonly OneCDocumentLink $links,
        private readonly MonthCloseBalances $balances,
    ) {}

    public function inspect(Integration $integration, CarbonImmutable $month): array
    {
        $client = new OneCClient($integration);
        $schema = $this->schemaIndex->load($client, includeAccounting: true);
        $entities = $this->publishedDocuments($schema);
        if ($entities === []) {
            throw new OneCRejectedException('В публикации OData нет документов, необходимых для проверки закрытия месяца.');
        }

        $sources = $this->turnover->sources($schema, $entities);
        $invoiceSource = $this->invoices->source($schema, $entities);
        $turnoverRows = [];
        $documents = [];
        $total = 0;
        $issues = [];
        $flagged = [];

        foreach ($entities as $entity => $label) {
            $available = array_keys($schema[$entity]);
            $invoiceFields = $invoiceSource === null ? [] : $this->invoices->extraFields($invoiceSource, $entity);
            $extra = array_values(array_unique([
                ...($sources[$entity]['fields'] ?? []),
                ...array_intersect($invoiceFields, $available),
            ]));
            $rows = $this->documents($client, $entity, $available, $month, $extra);
            if ($extra !== []) {
                $turnoverRows[$entity] = $rows;
            }
            $documents[$entity] = $rows;
            $total += count($rows);

            foreach ($this->rules->analyze($rows) as $found) {
                $flagged[$entity][$found['row']['Ref_Key']] = true;
                $issues[] = $this->describe($integration, $found, $entity, $label);
            }
        }

        $definitions = MonthCloseRules::CHECKS;
        if ($sources !== []) {
            $turnover = $this->turnover->analyze($sources, $turnoverRows);
            $definitions[MonthCloseTurnover::CHECK] = MonthCloseTurnover::DEFINITION;
            $issues = [...$issues, ...$turnover['issues']];
            foreach ($turnover['flagged'] as $entity => $keys) {
                $flagged[$entity] = ($flagged[$entity] ?? []) + $keys;
            }
        }
        if ($invoiceSource !== null) {
            $missing = $this->invoices->missing($client, $invoiceSource, $documents, $month);
            if ($missing !== null) {
                $definitions[MonthCloseInvoices::CHECK] = MonthCloseInvoices::DEFINITION;
            }
            foreach ($missing ?? [] as $entity => $rows) {
                foreach ($rows as $row) {
                    $flagged[$entity][$row['Ref_Key']] = true;
                    $issues[] = $this->describe($integration, ['check' => MonthCloseInvoices::CHECK, 'row' => $row, 'message' => 'Для проведённого документа нет счёта-фактуры.'], $entity, $entities[$entity]);
                }
            }
        }
        $flaggedTotal = array_sum(array_map('count', $flagged));

        [$balanceChecks, $balanceIssues] = $this->balances->inspect($client, $schema, $month);
        $definitions += $balanceChecks;
        $issues = [...$issues, ...$balanceIssues];

        return [
            'integration_id' => $integration->id,
            'month' => $month->format('Y-m'),
            'generated_at' => now()->toIso8601String(),
            'documents_total' => $total,
            'documents_flagged' => $flaggedTotal,
            'readiness' => $total === 0 ? 100 : (int) round(100 * ($total - $flaggedTotal) / $total),
            'checks' => $this->checks($issues, $definitions),
            'issues' => $issues,
        ];
    }

    private function publishedDocuments(array $schema): array
    {
        $documents = OneCConfiguration::detect($schema) === OneCConfiguration::Unf
            ? self::UNF_DOCUMENTS
            : self::ACCOUNTING_DOCUMENTS;

        return array_filter(
            $documents,
            fn (string $entity): bool => isset($schema[$entity]['Date'], $schema[$entity]['Ref_Key'], $schema[$entity]['Posted']),
            ARRAY_FILTER_USE_KEY,
        );
    }

    private function documents(OneCClient $client, string $entity, array $available, CarbonImmutable $month, array $extra): array
    {
        $from = $month->startOfMonth()->format('Y-m-d\T00:00:00');
        $to = $month->startOfMonth()->addMonth()->format('Y-m-d\T00:00:00');

        return $client->fetchAll($entity, [
            '$filter' => "Date ge datetime'{$from}' and Date lt datetime'{$to}' and DeletionMark eq false",
            '$select' => implode(',', array_unique([...array_intersect(self::FIELDS, $available), ...$extra])),
        ] + ($extra === [] ? [] : ['$orderby' => 'Ref_Key']), (int) config('services.onec.query_max_pages'));
    }

    private function describe(Integration $integration, array $found, string $entity, string $label): array
    {
        return [
            'check' => $found['check'],
            'entity' => $entity,
            'entity_label' => $label,
            'ref_key' => $found['row']['Ref_Key'],
            'number' => $found['row']['Number'] ?? null,
            'date' => isset($found['row']['Date']) ? substr((string) $found['row']['Date'], 0, 10) : null,
            'amount' => $found['row']['СуммаДокумента'] ?? null,
            'message' => $found['message'],
            'open_url' => $this->links->document($integration, $entity, (string) $found['row']['Ref_Key']),
        ];
    }

    private function checks(array $issues, array $definitions): array
    {
        $counts = array_count_values(array_column($issues, 'check'));
        $checks = [];

        foreach ($definitions as $key => $check) {
            $count = $counts[$key] ?? 0;
            $checks[] = [
                'key' => $key,
                'label' => $check['label'],
                'count' => $count,
                'status' => $count === 0 ? 'ok' : $check['severity'],
            ];
        }

        return $checks;
    }
}
