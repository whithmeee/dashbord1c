<?php

namespace App\Services\Documents;

use App\Services\OneCClient;

final class ReconciliationDraft
{
    public static function classify(OneCClient $client, PartyMatcher $matcher, array $raw): array
    {
        $source = $raw['reconciliation'];
        $sender = $matcher->organization($client, $source['sender'], true);
        $recipient = $matcher->organization($client, $source['recipient'], true);
        $senderMatches = $sender['match'] !== 'missing';
        $recipientMatches = $recipient['match'] !== 'missing';
        $side = $senderMatches === $recipientMatches ? null : ($senderMatches ? 'sender' : 'recipient');

        return self::withSide($raw, $source, $side);
    }

    public static function update(array $data, array $saved): array
    {
        $source = $saved['reconciliation'] ?? null;
        if ($source === null) {
            return $data;
        }

        $data['type'] = 'reconciliation';
        $side = $data['reconciliation_side'] ?? $source['side'];
        if ($side !== $source['side']) {
            return self::withSide($data, $source, $side);
        }

        return $data + ['reconciliation' => $source];
    }

    public static function issues(?array $source): array
    {
        if ($source === null) {
            return [self::error('Загрузите основной XML акта сверки.')];
        }

        $issues = [];
        if ($source['side'] === null) {
            $issues[] = self::error('Укажите, является ли ваша организация отправителем или получателем акта.');
        }
        if ($source['from'] === '' || $source['to'] === '' || $source['from'] > $source['to']) {
            $issues[] = self::error('Проверьте даты периода акта сверки.');
        }
        if (preg_match('/^\d{3}$/D', $source['currency']) !== 1) {
            $issues[] = self::error('В акте сверки не указан корректный код валюты.');
        }
        if (in_array('', array_column($source['rows'], 'date'), true)) {
            $issues[] = self::error('В одной из строк акта сверки отсутствует дата операции.');
        }
        if (abs(array_sum(array_column($source['rows'], 'debit')) - $source['turnover_debit']) > 0.011
            || abs(array_sum(array_column($source['rows'], 'credit')) - $source['turnover_credit']) > 0.011
            || abs(self::opening($source) + $source['turnover_debit'] - $source['turnover_credit'] - $source['closing_debit'] + $source['closing_credit']) > 0.011) {
            $issues[] = self::error('Обороты и остатки акта сверки не сходятся с суммами его строк.');
        }

        return $issues;
    }

    public static function opening(array $source): float
    {
        return round($source['opening_debit'] - $source['opening_credit'], 2);
    }

    private static function withSide(array $data, array $source, ?string $side): array
    {
        $source['side'] = $side;
        $own = $side === 'sender' ? 'sender' : 'recipient';
        $data['buyer'] = $source[$own];
        $data['counterparty'] = $source[$own === 'sender' ? 'recipient' : 'sender'];
        $data['reconciliation'] = $source;

        return $data;
    }

    private static function error(string $message): array
    {
        return ['level' => 'error', 'field' => 'reconciliation', 'message' => $message];
    }
}
