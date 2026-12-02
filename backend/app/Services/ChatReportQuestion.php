<?php

namespace App\Services;

use Carbon\CarbonImmutable;

final class ChatReportQuestion
{
    public function __construct(private readonly SupplierPaymentQuestion $period) {}

    public function parse(string $question, ?array $previous, CarbonImmutable $today): ?array
    {
        $text = mb_strtolower(trim($question));
        $kind = $this->kind($text);
        $follow = $kind === null;
        if ($follow && ($previous === null || ! preg_match('/^(?:а\s+(?:за|на|у\s+кого)|за\s|на\s|только\s|покажи\s+только|у\s+кого\s+из|(?:открой|расшифруй|из\s+чего)\b)/u', $text))) {
            return null;
        }

        $context = $follow ? $previous : [
            'kind' => $kind, 'date' => $today->toDateString(), 'minimum' => 0, 'inclusive' => false, 'advance' => false,
            'documents' => $kind === 'suppliers' && $this->period->documentBreakdown($text),
        ];
        unset($context['invalid'], $context['action']);
        if ($follow && preg_match('/^(?:открой|расшифруй|из\s+чего)\b.*\b(?:перв\p{L}*|1[- ]?ю?)\b/u', $text)) {
            return $context + ['action' => str_starts_with($text, 'открой') ? 'open' : 'details'];
        }

        $threshold = '/\b(больше|свыше|выше|от)\s+([\d \x{00a0}\x{202f}]+)(?:([,.]\d{1,2}))?\s*(тыс(?:яч\p{L}*)?|млн|миллион\p{L}*)?(?:\s*(?:₽|руб\p{L}*\.?))?/u';
        if (in_array($context['kind'], ['receivables', 'suppliers'], true) && preg_match($threshold, $text, $match)) {
            $number = (float) (preg_replace('/\s/u', '', $match[2]).str_replace(',', '.', $match[3] ?? ''));
            $unit = $match[4] ?? '';
            $scale = str_starts_with($unit, 'тыс') ? 1000 : ($unit === '' ? 1 : 1000000);
            $amount = $number * $scale;
            if (! is_finite($amount)) {
                return $context + ['invalid' => true];
            }
            $context['minimum'] = $amount;
            $context['inclusive'] = $match[1] === 'от';
            $text = (string) preg_replace($threshold, '', $text, 1);
        }

        if (preg_match('/\b(?:с\s+аванс\p{L}*|есть\s+аванс\p{L}*|аванс\p{L}*\s+есть)\b/u', $text)) {
            $context['advance'] = true;
        }

        $hasPeriod = preg_match('/\b(?:за|на)\s+(?:\d|\p{L}+\s*(?:месяц|год)|конец|прошл|предыдущ|текущ|сегодня|вчера|январ|феврал|март|апрел|ма[йяе]|июн|июл|август|сентябр|октябр|ноябр|декабр)/u', $text);
        if (! $follow || $hasPeriod) {
            $date = $this->period->date($text, $today);
            if ($date === null) {
                return $context + ['invalid' => true];
            }
            $context['date'] = $date->toDateString();
        }

        return $context;
    }

    private function kind(string $text): ?string
    {
        if ($this->period->matches($text) || preg_match('/\bкому\s+(?:мы\s+должн\p{L}*|надо\s+заплатить)\b/u', $text)) {
            return 'suppliers';
        }
        if (preg_match('/\b(?:дебитор\p{L}*|должник\p{L}*|кто\s+нам\s+должен|кто\s+нам\s+должн\p{L}*|долг\p{L}*\s+покупател\p{L}*|задолженност\p{L}*\s+покупател\p{L}*)\b/u', $text)) {
            return 'receivables';
        }
        if (preg_match('/\b(?:почему\s+.{0,30}(?:продаж|выручк)|сравни\s+.{0,24}(?:продаж|выручк)|как\s+изменил\p{L}*\s+(?:продаж|выручк)|покажи\s+продаж|сколько\s+продал)\p{L}*/u', $text)) {
            return 'sales';
        }
        if (preg_match('/\b(?:нам\s+(?:оплатили|заплатили|перечислили)|поступил\p{L}*\s+(?:денег|на\s+сч[её]т)|сколько\s+денег\s+(?:пришло|поступило)|денежные\s+поступления)\b/u', $text)
            && ! preg_match('/\b(?:заказ\p{L}*|от\s+(?:покупател|поставщик)\p{L}*)\b/u', $text)) {
            return 'receipts';
        }
        if (preg_match('/\b(?:сколько|покажи)\s+.{0,24}(?:оплатили|заплатили|перечислили|платеж\p{L}*\s+со\s+сч[её]та|списан\p{L}*\s+со\s+сч[её]та)\b/u', $text)
            && ! preg_match('/\b(?:поставщик\p{L}*|покупател\p{L}*|налог\p{L}*|зарплат\p{L}*|сотрудник\p{L}*|заказ\p{L}*|сч[её]ту)\b/u', $text)) {
            return 'payments';
        }

        return null;
    }
}
