<?php

namespace App\Services\Documents;

use App\Exceptions\DocumentException;

final class BankStatementValues
{
    public const MAX_OPERATIONS = 250;

    public static function text(string $source): string
    {
        if (str_starts_with($source, "\xFF\xFE") || str_starts_with($source, "\xFE\xFF")) {
            return mb_convert_encoding(substr($source, 2), 'UTF-8', str_starts_with($source, "\xFF\xFE") ? 'UTF-16LE' : 'UTF-16BE');
        }

        $source = preg_replace('/^\xEF\xBB\xBF/', '', $source);
        if (! mb_check_encoding($source, 'UTF-8')) {
            return mb_convert_encoding($source, 'UTF-8', preg_match('/(?:^|\r?\n)\S+=DOS\s*(?:\r?\n|$)/i', $source) ? 'CP866' : 'Windows-1251');
        }

        return $source;
    }

    public static function account(?string $reported, ?string $requested): string
    {
        if ($reported !== null && $requested !== null && $requested !== $reported) {
            throw new DocumentException('Расчётный счёт отличается от указанного в выписке.');
        }

        $account = $requested ?? $reported ?? '';
        if (! preg_match('/^\d{20}$/D', $account)) {
            throw new DocumentException('Укажите 20-значный расчётный счёт из выписки.');
        }
        if (substr($account, 5, 3) !== '810') {
            throw new DocumentException('Сейчас поддерживаются выписки по рублёвым расчётным счетам.');
        }

        return $account;
    }

    public static function filenameAccount(string $filename): ?string
    {
        return preg_match('/(?<!\d)\d{20}(?!\d)/', $filename, $match) === 1 ? $match[0] : null;
    }

    public static function payment(string $account, string $date, string $direction, int $amount, array $fields): array
    {
        $inn = (string) preg_replace('/\s+/u', '', $fields['inn']);
        $inn = preg_match('/^(?:\d{10}|\d{12})$/D', $inn) && trim($inn, '0') !== '' ? $inn : '';
        $counterpartyAccount = preg_replace('/\s+/u', '', $fields['counterparty_account']);
        $number = mb_substr(trim($fields['number']), 0, 40);
        $purpose = mb_substr(trim($fields['purpose']), 0, 1000);
        $nonTrade = preg_match('/комисси[яию]|налогов\w*\s+(?:плат[её]ж|орган)|уплата\s+налог|(?:^|\W)енп(?:\W|$)|заработн|зарплат|подотч[её]т|собственн\w*\s+средств|между\s+(?:своими\s+)?счетами|возврат|пени|зай[ммы]|за[её]м|депозит|эквайринг|сняти[ея]\s+наличн/iu', $purpose) === 1;

        return [
            'date' => $date,
            'number' => $number,
            'direction' => $direction,
            'amount_minor' => $amount,
            'counterparty' => mb_substr(trim($fields['counterparty']), 0, 255),
            'inn' => $inn,
            'counterparty_account' => $counterpartyAccount,
            'purpose' => $purpose,
            'blocked' => ($fields['blocked'] ?? false) || $nonTrade || $inn === '' || $number === ''
                || $counterpartyAccount === $account || ! preg_match('/^\d{20}$/D', $counterpartyAccount),
            'fingerprint' => hash('sha256', implode('|', [$account, $date, $direction, $amount, ltrim($number, '0'), $inn, $counterpartyAccount])),
        ];
    }

    public static function statement(string $account, array $payments, int $opening, int $closing, bool $verified = true): array
    {
        if ($payments === [] || count($payments) > self::MAX_OPERATIONS) {
            throw new DocumentException('В файле должно быть от 1 до 250 операций по выбранному счёту.');
        }

        $totals = ['incoming' => 0, 'outgoing' => 0];
        foreach ($payments as $row) {
            $totals[$row['direction']] += $row['amount_minor'];
        }

        return [
            'account' => $account,
            'rows' => $payments,
            'opening_minor' => $opening,
            'closing_minor' => $closing,
            'incoming_minor' => $totals['incoming'],
            'outgoing_minor' => $totals['outgoing'],
            'balanced' => $verified && $opening + $totals['incoming'] - $totals['outgoing'] === $closing,
        ];
    }

    public static function money(string $value): int
    {
        $value = preg_replace('/\s+/u', '', str_replace('−', '-', $value));
        if (! preg_match('/^([+-]?)(\d{1,12})(?:[,.](\d{1,2}))?$/D', $value, $parts)) {
            throw new DocumentException('Не удалось прочитать сумму в банковской выписке.');
        }

        return ($parts[1] === '-' ? -1 : 1) * ((int) $parts[2] * 100 + (int) str_pad($parts[3] ?? '', 2, '0'));
    }
}
