<?php

namespace App\Services;

use App\Exceptions\OneCException;
use App\Models\Chat;
use App\Models\Employee;
use App\Services\MonthClose\MonthCloseService;
use Carbon\CarbonImmutable;

final class ChatMonthClose
{
    public function __construct(
        private readonly MonthCloseService $closing,
        private readonly SupplierPaymentQuestion $period,
    ) {}

    public function answer(Chat $chat, string $question, ?ChatProgress $progress): ?array
    {
        $text = mb_strtolower(trim($question));
        if (! preg_match('/^проверь(?:те)?\s+.+\s+перед\s+закрытием[?!.]*$/u', $text)
            && ! preg_match('/^(?:проверь(?:те)?\s+)?закрытие\s+месяца\b/u', $text)) {
            return null;
        }
        if ($chat->author instanceof Employee && ! $chat->author->hasSection('month_close')) {
            return ['Для этой проверки нужен доступ к разделу «Закрытие месяца».', null];
        }

        $today = CarbonImmutable::today();
        $month = preg_match('/\b(?:прошлый|предыдущий)\s+месяц\b/u', $text)
            ? $today->subMonthNoOverflow()
            : $this->period->date($text, $today);
        if ($month === null || (preg_match('/\b(?:перед\s+закрытием|закрытие\s+месяца)\b/u', $text)
            && ! preg_match('/\b(?:прошл|предыдущ|текущ|этот|январ|феврал|март|апрел|ма[йяе]|июн|июл|август|сентябр|октябр|ноябр|декабр)\p{L}*\b|\d/u', $text))) {
            return ['Укажите месяц проверки, например «Проверь прошлый месяц перед закрытием».', null];
        }

        $period = $month->format('Y-m');
        $progress?->status('reading', 'Проверяю данные для закрытия месяца…');
        try {
            $result = $this->closing->summary($chat->integration, $period, false);
        } catch (OneCException) {
            return ['Не удалось проверить закрытие месяца по выбранной базе 1С. Проверьте подключение и публикацию OData.', null];
        }

        $rows = [];
        foreach ($result['checks'] as $check) {
            $status = ['ok' => 'Без замечаний', 'warning' => 'Требует внимания', 'critical' => 'Критично'][$check['status']];
            $rows[] = ['check' => $check['label'], 'status' => $status, 'count' => $check['count']];
        }
        $columns = [
            ['key' => 'check', 'label' => 'Проверка', 'type' => 'text'],
            ['key' => 'status', 'label' => 'Результат', 'type' => 'text'],
            ['key' => 'count', 'label' => 'Замечаний', 'type' => 'integer'],
        ];
        $url = '/?'.http_build_query(['section' => 'month-close', 'integration_id' => $chat->integration_id, 'month' => $period]);
        $summary = "Проверка за {$period}. Проверено документов: {$result['documents_total']}. [Открыть подробности]({$url})";

        return [$summary, OneCWidget::make('Закрытие месяца '.$period, $columns, $rows, [])];
    }
}
