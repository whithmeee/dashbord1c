<?php

namespace App\Services;

use App\Exceptions\OneCException;
use App\Models\Integration;
use Carbon\CarbonImmutable;

final class ChatFinancialReports
{
    public function __construct(
        private readonly OneCSalesReader $sales,
        private readonly SalesComparison $comparison,
        private readonly OneCCashFlowReader $cash,
        private readonly OneCDocumentLink $links,
    ) {}

    public function sales(Integration $integration, CarbonImmutable $to, ?ChatProgress $progress): array
    {
        $from = $to->startOfMonth();
        $period = $this->period($from, $to);
        $progress?->status('reading', 'Сравниваю продажи за два периода…');
        $currency = $this->currency($integration, $from, $to);
        if ($currency === null) {
            return ["В доступных документах 1С за {$period} и предшествующий период продаж с указанной валютой не найдено.", null];
        }

        $summary = $this->comparison->report($integration, $from, $to, $currency['key']);
        $progress?->status('reading', 'Уточняю вклад товаров в изменение продаж…');
        $note = 'Таблица показывает вклад в изменение выручки по данным проведённых продаж. Сравнение выполняется отдельно по выбранной валюте.';
        try {
            $product = $this->comparison->products($integration, $from, $to, $currency['key'])['product_groups'];
        } catch (OneCException) {
            $product = null;
        }
        if ($product === null) {
            $note .= ' Разбивку по товарам из 1С получить не удалось; в таблице доступны покупатели.';
        } elseif (($product['coverage_percent'] ?? 100) < 100) {
            $note .= ' Часть товаров показана в строке «Остальные товары».';
        }

        $rows = [...$this->rankRows($integration, $summary['buyers'], 'Покупатель'), ...$this->rankRows($integration, $product ?? ['up' => [], 'down' => []], 'Товарная группа')];
        $columns = [
            ['key' => 'type', 'label' => 'Разрез', 'type' => 'string'],
            ['key' => 'name', 'label' => 'Название', 'type' => 'string'],
            ['key' => 'change', 'label' => 'Изменение продаж', 'type' => 'money'],
            ['key' => 'open_url', 'label' => 'Источник', 'type' => 'link'],
        ];
        $before = $summary['previous_period'];
        $comparisonPeriod = $this->period(CarbonImmutable::parse($before['from']), CarbonImmutable::parse($before['to']));
        $unit = $currency['name'];
        $current = $this->shownAmount($summary['current_amount']);
        $prior = $this->shownAmount($summary['previous_amount']);
        $change = $this->shownAmount($summary['change_amount']);
        $text = "Продажи за {$period} — **{$current}**; за {$comparisonPeriod} — **{$prior}**. Изменение — **{$change}** ({$unit}).";

        return [$text.$this->source($integration, $from, $to, $currency['key']), OneCWidget::make('Изменение продаж по данным аналитики', $columns, $rows, []) + ['note' => $note]];
    }

    public function payments(Integration $integration, CarbonImmutable $to, ?ChatProgress $progress, bool $incoming = false): array
    {
        $from = $to->startOfMonth();
        $period = $this->period($from, $to);
        $kind = $incoming ? 'поступлений на банковские счета' : 'списаний с банковских счетов';
        $progress?->status('reading', 'Читаю проведённые банковские документы…');
        $client = new OneCClient($integration);
        $payments = $incoming ? $this->cash->receipts($client, $from, $to) : $this->cash->payments($client, $from, $to);
        if ($payments === []) {
            return ["За {$period} в 1С нет проведённых {$kind}.".$this->source($integration, $from, $to), null];
        }

        try {
            $currencies = $client->catalogNames('Catalog_Валюты');
        } catch (OneCException) {
            $currencies = [];
        }
        $groups = [];
        foreach ($payments as $payment) {
            $currency = (string) ($payment['ВалютаДокумента_Key'] ?? '');
            $groups[$currency] ??= ['count' => 0, 'amount' => SalesChanges::amount(0)];
            $groups[$currency]['count']++;
            if ($currency !== '' && $currency !== '00000000-0000-0000-0000-000000000000') {
                $groups[$currency]['amount'] = $groups[$currency]['amount']->plus(SalesChanges::amount($payment['СуммаДокумента'] ?? null));
            }
        }
        $rows = [];
        foreach ($groups as $currency => $row) {
            $defined = $currency !== '' && $currency !== '00000000-0000-0000-0000-000000000000';
            $rows[] = ['currency' => $currencies[$currency] ?? ($defined ? 'Название валюты недоступно' : 'Валюта не указана'),
                'count' => $row['count'], 'amount' => $defined ? (string) $row['amount'] : null];
        }
        $columns = [
            ['key' => 'currency', 'label' => 'Валюта', 'type' => 'string'],
            ['key' => 'count', 'label' => $incoming ? 'Поступлений' : 'Списаний', 'type' => 'integer'],
            ['key' => 'amount', 'label' => 'Сумма', 'type' => 'money'],
        ];
        $key = array_key_first($rows);
        $text = "За {$period} проведено {$kind} — **".count($payments).'**.';
        if (count($rows) === 1 && $rows[$key]['amount'] !== null) {
            $text .= ' Сумма — **'.$this->shownAmount($rows[$key]['amount']).'** ('.$rows[$key]['currency'].').';
        }

        return [$text.$this->source($integration, $from, $to), OneCWidget::make($incoming ? 'Поступления за период' : 'Списания за период', $columns, $rows, []) + [
            'note' => 'Источник — проведённые банковские документы из «Аналитики». Суммы сгруппированы по валюте документов.',
        ]];
    }

    private function currency(Integration $integration, CarbonImmutable $from, CarbonImmutable $to): ?array
    {
        $client = new OneCClient($integration);
        $counts = $this->currencyCounts($this->sales->documents($client, $from, $to));
        if ($counts === []) {
            $length = (int) $from->diffInDays($to) + 1;
            $counts = $this->currencyCounts($this->sales->documents($client, $from->subDays($length), $from->subDay()));
        }
        if ($counts === []) {
            return null;
        }
        arsort($counts);
        $key = (string) array_key_first($counts);
        try {
            $names = $client->catalogNames('Catalog_Валюты');
        } catch (OneCException) {
            $names = [];
        }

        return ['key' => $key, 'name' => $names[$key] ?? 'валюта документов 1С'];
    }

    private function currencyCounts(array $documents): array
    {
        return array_count_values(array_filter(array_column($documents, 'ВалютаДокумента_Key'), fn ($key): bool => is_string($key)
            && ! in_array($key, ['', '00000000-0000-0000-0000-000000000000'], true)));
    }

    private function rankRows(Integration $integration, array $ranking, string $type): array
    {
        return array_map(fn (array $row): array => [
            'type' => $type, 'name' => $row['name'], 'change' => $row['change_amount'],
            'open_url' => $type === 'Покупатель' ? $this->links->counterparty($integration, $row['key']) : null,
        ], [...$ranking['up'], ...$ranking['down']]);
    }

    private function source(Integration $integration, CarbonImmutable $from, CarbonImmutable $to, ?string $currency = null): string
    {
        $query = http_build_query(['section' => 'dashboards', 'integration_id' => $integration->id, 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'currency_key' => $currency]);

        return "\n\n[Открыть аналитический отчёт](/?{$query})";
    }

    private function period(CarbonImmutable $from, CarbonImmutable $to): string
    {
        return $from->format('d.m.Y').' – '.$to->format('d.m.Y');
    }

    private function shownAmount(string $value): string
    {
        return number_format((float) $value, 2, ',', ' ');
    }
}
