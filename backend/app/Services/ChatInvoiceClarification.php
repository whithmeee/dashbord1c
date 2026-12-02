<?php

namespace App\Services;

use App\Models\Chat;
use App\Models\Employee;

final class ChatInvoiceClarification
{
    private const OUTGOING = 'Выставить счёт покупателю';

    private const INCOMING = 'Внести счёт от поставщика';

    public function answer(Chat $chat, string $question, array $history): ?array
    {
        $text = str_replace('ё', 'е', mb_strtolower(trim($question)));
        $answers = array_filter($history, fn (array $message): bool => $message['role'] === 'assistant');
        $pending = $answers[array_key_last($answers)]['invoice'] ?? null;
        $choice = $this->choice($text);
        if ($choice !== null && ($pending['pending'] ?? false)) {
            return $this->mayUseDocuments($chat)
                ? $this->selected($choice, $pending['request'])
                : $this->accessDenied();
        }

        if (preg_match('/\b(?:счет(?:а|ом|ов)?[- ]фактур\p{L}*|(?:банковск|расчетн|лицев)\p{L}*\s+счет)\b/u', $text)
            || ! preg_match('/^(?:(?:пожалуйста|мне|нам|надо|нужно|хочу|можешь)[,\s]+)*\s*(?:выстав\p{L}*|сдела\p{L}*|созда\p{L}*|внес\p{L}*|завед\p{L}*|добав\p{L}*|оформ\p{L}*|подготов\p{L}*|зарегистрир\p{L}*|загрузи\p{L}*)\s+.{0,30}?\bсчет\b/u', $text)) {
            return null;
        }
        if (! $this->mayUseDocuments($chat)) {
            return $this->accessDenied();
        }

        $incoming = preg_match('/\bсчет\b.{0,70}\b(?:от\s+поставщика|входящий)\b/u', $text) === 1
            || preg_match('/\b(?:внес\p{L}*|завед\p{L}*|зарегистрир\p{L}*|загрузи\p{L}*)\b.{0,60}\bсчет\b.{0,30}\bот\b/u', $text) === 1;
        $outgoing = preg_match('/\b(?:покупателю|исходящий)\b/u', $text) === 1;
        if ($incoming !== $outgoing) {
            return $this->selected($incoming ? 'incoming' : 'outgoing', $question);
        }

        return [
            "Какой счёт нужен?\n\n- **Покупателю** — выставляем счёт, по которому нам заплатят.\n- **От поставщика** — вносим полученный счёт, по которому платим мы.",
            ['chat_invoice' => ['request' => $question, 'pending' => true], 'chat_choices' => [self::OUTGOING, self::INCOMING]],
        ];
    }

    private function choice(string $text): ?string
    {
        return match (trim($text, " \t\n\r.!?")) {
            '1', 'покупателю', 'выставить счет покупателю', 'счет покупателю', 'исходящий' => 'outgoing',
            '2', 'от поставщика', 'внести счет от поставщика', 'счет от поставщика', 'входящий' => 'incoming',
            default => null,
        };
    }

    private function selected(string $direction, string $request): array
    {
        $reference = preg_replace('/\R/u', ' ', $request) ?? $request;
        $reference = strtr($reference, ['\\' => '\\\\', '[' => '\\[', ']' => '\\]', '<' => '\\<', '>' => '\\>', chr(96) => '\\'.chr(96), '*' => '\\*', '_' => '\\_']);
        $text = $direction === 'incoming'
            ? 'Выбран **счёт на оплату от поставщика**. Если счёт уже получен, загрузите его в разделе «Документы», проверьте реквизиты и подтвердите запись.'
            : 'Выбран **счёт на оплату покупателю**. Для оформления понадобятся наша организация, покупатель и позиции счёта. Готовый счёт можно загрузить и записать через раздел «Документы».';
        $text .= "\n\nИсходный запрос\n\n> {$reference}";

        return [$text, ['chat_invoice' => ['request' => $request, 'pending' => false, 'direction' => $direction]]];
    }

    private function mayUseDocuments(Chat $chat): bool
    {
        return ! ($chat->author instanceof Employee) || $chat->author->hasSection('documents');
    }

    private function accessDenied(): array
    {
        return ['Для работы со счетами нужен доступ к разделу «Документы».', null];
    }
}
