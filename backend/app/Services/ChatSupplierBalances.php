<?php

namespace App\Services;

use App\Exceptions\OneCException;
use App\Exceptions\OneCRejectedException;
use App\Models\Integration;
use App\Services\Receivables\AccountingSettlementBalances;
use App\Services\Receivables\ReceivablesCounterpartyNames;
use App\Services\Receivables\UnfSettlementBalances;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

final class ChatSupplierBalances
{
    private const ROW_LIMIT = 50;

    public function __construct(
        private readonly SupplierPaymentQuestion $questions,
        private readonly OneCSchemaIndex $index,
        private readonly AccountingSettlementBalances $accounting,
        private readonly UnfSettlementBalances $unf,
        private readonly ReceivablesCounterpartyNames $names,
        private readonly ChatSupplierDocuments $documents,
        private readonly OneCDocumentLink $links,
    ) {}

    public function answer(Integration $integration, string $question, ?ChatProgress $progress, ?array $criteria = null): ?array
    {
        if ($criteria === null && ! $this->questions->matches($question)) {
            return null;
        }

        $date = $criteria === null ? $this->questions->date($question, CarbonImmutable::today()) : CarbonImmutable::parse($criteria['date']);
        if ($date === null) {
            return ['Могу показать общий остаток по поставщикам на конкретную дату или на конец месяца. Напишите, например: «Кому и сколько мы должны на конец прошлого месяца?».', null];
        }

        $progress?->status('reading', 'Сверяю остатки по поставщикам в 1С…');
        $client = new OneCClient($integration);
        try {
            $schema = $this->index->load($client);
            $source = match (OneCConfiguration::detect($schema)) {
                OneCConfiguration::Unf => $this->unf,
                OneCConfiguration::Accounting => $this->accounting,
                default => throw new OneCRejectedException('Источник остатков недоступен.'),
            };
            $balances = $source->read($client, $date, suppliers: true);
        } catch (OneCException) {
            return ['Не удалось получить остатки по поставщикам из выбранной базы 1С. Сумму к оплате можно сверить в отчёте 1С по расчётам с поставщиками на '.$date->format('d.m.Y').'.', null];
        }

        $totals = array_filter(SettlementTotals::byCounterparty($balances), fn (array $row): bool => $row['debt'] > 0
            && ($criteria === null || ($this->aboveMinimum($row['debt'] / 100, $criteria) && (! $criteria['advance'] || $row['advance'] > 0))));
        uasort($totals, fn (array $left, array $right): int => [$right['due'], $right['debt']] <=> [$left['due'], $left['debt']]);
        $details = ($criteria['action'] ?? '') === 'details';
        if ($details) {
            $totals = array_intersect_key($totals, [($criteria['first'] ?? '') => true]);
        }
        if ($totals !== [] && ($details || ($criteria['documents'] ?? $this->questions->documentBreakdown($question)))) {
            try {
                $detail = $source->read($client, $date, suppliers: true, documents: true);
                $widget = $this->documents->widget($integration, $client, $schema, $date, $totals, $detail);
                if ($widget !== null) {
                    return [$this->summary($totals, $date).' Ниже — документы с подтверждённым остатком по данным 1С.', $widget];
                }
            } catch (OneCException) {
            }

            $fallback = ' В этой базе 1С не удалось подтвердить, по каким документам остался долг. Ниже — остатки по поставщикам.';
        }
        $shown = array_slice($totals, 0, self::ROW_LIMIT, true);
        $refs = array_values(array_filter(array_keys($shown), fn (string $key): bool => Str::isUuid($key)));
        try {
            $names = $this->names->load($client, $schema, $refs);
        } catch (OneCException) {
            $names = [];
        }

        return $this->present($totals, $shown, $names, $date, $fallback ?? ' В таблице — остатки по поставщикам.', $integration);
    }

    private function present(array $totals, array $shown, array $names, CarbonImmutable $date, string $suffix, Integration $integration): array
    {
        $asOf = $date->format('d.m.Y');
        if ($totals === []) {
            return ["На {$asOf} в 1С нет открытых остатков задолженности перед поставщиками.", null];
        }

        $labels = [
            'debt' => 'Долг по 1С',
            'advance' => 'Выданный аванс',
            'due' => 'К оплате после зачёта',
        ];
        $columns = [['key' => 'supplier', 'label' => 'Поставщик', 'type' => 'string']];
        $summary = ['supplier' => 'Итого по выборке'];
        foreach ($labels as $key => $label) {
            $columns[] = ['key' => $key, 'label' => $label, 'type' => 'money'];
            $summary[$key] = $this->decimal(array_sum(array_column($totals, $key)));
        }

        $columns[] = ['key' => 'open_url', 'label' => 'Источник', 'type' => 'link'];
        $rows = [];
        foreach ($shown as $key => $row) {
            $name = trim($names[$key] ?? '');
            $rows[] = ['supplier' => $name === '' ? 'Поставщик без названия в публикации 1С' : $name]
                + ['open_url' => $this->links->counterparty($integration, $key)] + array_map($this->decimal(...), $row);
        }

        $note = 'Аванс уменьшает остаток только по той же организации и договору. Суммы в валюте учёта 1С. Остатки включают долг, возникший до выбранного месяца.';
        if (count($shown) < count($totals)) {
            $note .= ' Итог включает все строки.';
        }

        return [$this->summary($totals, $date).$suffix, OneCWidget::make('Задолженность поставщикам на '.$asOf, $columns, $rows, $summary) + [
            'rows_total' => count($totals),
            'note' => $note,
        ], ['first' => array_key_first($totals)]];
    }

    private function aboveMinimum(float $debt, array $criteria): bool
    {
        return ($criteria['inclusive'] ?? false) ? $debt >= $criteria['minimum'] : $debt > $criteria['minimum'];
    }

    private function summary(array $totals, CarbonImmutable $date): string
    {
        $asOf = $date->format('d.m.Y');
        $due = str_replace([' ', '.'], ["\u{00a0}", ','], number_format(array_sum(array_column($totals, 'due')) / 100, 2, '.', ' '));

        return "На {$asOf} к оплате после возможного зачёта авансов — **{$due}** в валюте учёта 1С.";
    }

    private function decimal(int $cents): string
    {
        return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    }
}
