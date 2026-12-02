<?php

namespace App\Services;

use App\Exceptions\OneCException;
use App\Models\Chat;
use App\Models\Employee;
use Carbon\CarbonImmutable;

final class ChatReports
{
    public function __construct(
        private readonly ChatReportQuestion $questions,
        private readonly ChatDebtReport $debt,
        private readonly ChatFinancialReports $finance,
        private readonly ChatSupplierBalances $suppliers,
    ) {}

    public function answer(Chat $chat, string $question, array $history, ?ChatProgress $progress): ?array
    {
        $answers = array_values(array_filter($history, fn (array $message): bool => $message['role'] === 'assistant'));
        $previous = $answers === [] ? null : $answers[array_key_last($answers)]['report'] ?? null;
        $context = $this->questions->parse($question, $previous, CarbonImmutable::today());
        if ($context === null) {
            return null;
        }

        $section = match ($context['kind']) {
            'receivables' => 'receivables',
            'payments', 'receipts', 'sales' => 'finance',
            default => null,
        };
        if ($section !== null && $chat->author instanceof Employee && ! $chat->author->hasSection($section)) {
            return ['Для этого отчёта нужен доступ к соответствующему разделу кабинета.', null];
        }

        if ($context['invalid'] ?? false) {
            unset($context['invalid']);

            return $this->withContext(['Уточните период, например «за прошлый месяц» или «на конец ноября 2025 года». Для отдельного поставщика или организации используйте их данные из отчёта.', null], $context);
        }
        $action = $context['action'] ?? '';
        if ($action === 'open') {
            $url = $context['first_url'] ?? null;
            $text = $url === null ? 'Для первой строки доступной ссылки на карточку 1С нет.' : "[Открыть первую строку в 1С](<{$url}>)";

            return $this->withContext([$text, null], $context);
        }
        if ($action === 'details' && ($context['first'] ?? null) === null) {
            return $this->withContext(['Запросите список покупателей или поставщиков, чтобы выбрать первую строку для расшифровки.', null], $context);
        }

        $date = CarbonImmutable::parse($context['date']);
        $integration = $chat->integration;
        try {
            $answer = match ($context['kind']) {
                'receivables' => $this->debt->answer($integration, $context, $progress),
                'suppliers' => $this->suppliers->answer($integration, $question, $progress, $context),
                'sales' => $this->finance->sales($integration, $date, $progress),
                'payments', 'receipts' => $this->finance->payments($integration, $date, $progress, $context['kind'] === 'receipts'),
            };
        } catch (OneCException) {
            return $this->withContext(['Не удалось получить данные из выбранной базы 1С. Сумму подтвердить не удалось. Попробуйте позже.', null], $context);
        }

        return $this->withContext($answer, $context, $action === '');
    }

    private function withContext(array $answer, array $context, bool $refreshFirst = false): array
    {
        unset($context['action']);
        if ($refreshFirst) {
            $context['first'] = $answer[2]['first'] ?? null;
            $context['first_url'] = $answer[1]['rows'][0]['open_url'] ?? null;
        }

        $conditions = [];
        if ($context['minimum'] > 0) {
            $conditions[] = (($context['inclusive'] ?? false) ? 'долг от ' : 'долг больше ').number_format($context['minimum'], 2, ',', ' ');
        }
        if ($context['advance']) {
            $conditions[] = 'есть аванс';
        }
        $suffix = $conditions === [] ? '' : "\n\nУсловия: ".implode(', ', $conditions).'.';

        return [$answer[0].$suffix, ($answer[1] ?? []) + ['chat_report' => $context]];
    }
}
