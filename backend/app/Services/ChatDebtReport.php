<?php

namespace App\Services;

use App\Exceptions\OneCException;
use App\Models\Integration;
use App\Services\Receivables\ReceivablesService;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class ChatDebtReport
{
    private const LIMIT = 50;

    public function __construct(private readonly ReceivablesService $receivables, private readonly OneCDocumentLink $links) {}

    public function answer(Integration $integration, array $context, ?ChatProgress $progress): array
    {
        $month = substr($context['date'], 0, 7);
        $progress?->status('reading', 'Загружаю отчёт «Дебиторка» из 1С…');
        $report = $this->receivables->debtReport($integration, $month);
        $positions = $report['debt']['positions'];
        if (($context['action'] ?? '') === 'details') {
            $position = $positions[$context['first'] ?? ''] ?? null;

            return $position === null
                ? ['Покупателя из первой строки уже нет в отчёте за этот месяц. Запросите актуальный список должников.', null]
                : $this->details($integration, $month, $report['snapshot_id'], $position, $progress);
        }

        $columns = [
            ['key' => 'buyer', 'label' => 'Покупатель', 'type' => 'string'],
            ['key' => 'balance', 'label' => 'Долг в отчёте', 'type' => 'money'],
            ['key' => 'debt', 'label' => 'Долг по 1С', 'type' => 'money'],
            ['key' => 'advance', 'label' => 'Незачтённый аванс', 'type' => 'money'],
            ['key' => 'due', 'label' => 'К доплате после зачёта', 'type' => 'money'],
            ['key' => 'open_url', 'label' => 'Источник', 'type' => 'link'],
        ];
        $rows = [];
        $unknownAdvance = 0;
        $balance = 0;
        foreach ($positions as $position) {
            $settlement = $position['settlement'] ?? [];
            $amount = $position['outstanding'];
            $minimum = $context['minimum'];
            if ($amount < $minimum || ($amount == $minimum && ! ($context['inclusive'] ?? false))) {
                continue;
            }
            if ($context['advance'] && ! array_key_exists('advance', $settlement)) {
                $unknownAdvance++;

                continue;
            }
            if ($context['advance'] && $settlement['advance'] <= 0) {
                continue;
            }
            $rows[] = $this->row($integration, $position);
            $balance += (int) round($amount * 100);
            if (count($rows) === 1) {
                $first = $position['counterparty_key'];
            }
        }

        $dateNote = ($report['basis'] ?? null) === 'settlements'
            ? 'Долг в отчёте — положительные остатки на конец месяца.'
            : 'Долг в отчёте рассчитан по отгрузкам и оплатам выбранного месяца.';
        if ($unknownAdvance > 0) {
            $dateNote .= " Аванс не удалось сверить у {$unknownAdvance} покупателей; они не включены в выборку.";
        }

        $text = "Дебиторка за {$month}. ".($rows === [] ? 'Покупателей по этим условиям не найдено.' : 'Покупателей по условиям — **'.count($rows).'**, сумма долга в отчёте — **'.$this->amount($balance / 100).'**.');
        $url = '/?'.http_build_query(['section' => 'receivables', 'integration_id' => $integration->id, 'month' => $month]);

        $totals = $rows === [] ? [] : ['buyer' => 'Итого по выборке', 'balance' => $balance / 100];

        return [$text."\n\n[Открыть отчёт в дебиторке]({$url})", OneCWidget::make('Покупатели с долгом', $columns, array_slice($rows, 0, self::LIMIT), $totals) + [
            'rows_total' => count($rows),
            'note' => $dateNote.' Для сверки авансов используется сальдо 1С.',
        ], ['first' => $first ?? null]];
    }

    private function details(Integration $integration, string $month, string $snapshot, array $position, ?ChatProgress $progress): array
    {
        $progress?->status('reading', 'Сверяю начисления, погашения и документы покупателя…');
        $row = $this->row($integration, $position);
        $amount = $this->amount($row['balance']);
        $text = "{$row['buyer']}, отчёт за {$month}. Остаток в отчёте — **{$amount}**. ";
        $text .= $position['opening'] === null ? '' : 'Сальдо на начало — '.$this->amount($position['opening']).'. ';
        $text .= 'Начислено или отгружено — '.$this->amount($position['shipped']).', погашено — '.$this->amount($position['paid']).'.';
        if ($row['advance'] !== null) {
            $text .= ' Незачтённый аванс — '.$this->amount($row['advance']).', к доплате после зачёта — '.$this->amount($row['due']).'.';
        }
        try {
            $documents = $this->receivables->debtDocuments($integration, $month, $snapshot, $position['counterparty_key'], 1);
        } catch (OneCException|HttpExceptionInterface) {
            $documents = ['state' => 'unavailable'];
        }
        if ($documents['state'] !== 'available') {
            return [$text.' Расшифровка по документам сейчас недоступна.', null];
        }
        $columns = [
            ['key' => 'date', 'label' => 'Дата', 'type' => 'string'],
            ['key' => 'number', 'label' => 'Номер', 'type' => 'string'],
            ['key' => 'movement', 'label' => 'Вид движения', 'type' => 'string'],
            ['key' => 'amount', 'label' => 'Сумма', 'type' => 'money'],
            ['key' => 'open_url', 'label' => 'Документ 1С', 'type' => 'link'],
        ];
        $rows = array_map(fn (array $doc): array => $doc + ['movement' => $doc['direction'] === 'shipped' ? 'Начисление' : 'Погашение'], $documents['items']);

        return [$text, OneCWidget::make('Движения за выбранный месяц', $columns, $rows, []) + ['rows_total' => $documents['total']]];
    }

    private function row(Integration $integration, array $position): array
    {
        $settlement = $position['settlement'] ?? [];

        return [
            'buyer' => $position['counterparty'],
            'balance' => $position['outstanding'],
            'debt' => $settlement['debt'] ?? null,
            'advance' => $settlement['advance'] ?? null,
            'due' => $settlement['due'] ?? null,
            'open_url' => $this->links->counterparty($integration, $position['counterparty_key']),
        ];
    }

    private function amount(float $value): string
    {
        return number_format($value, 2, ',', ' ');
    }
}
