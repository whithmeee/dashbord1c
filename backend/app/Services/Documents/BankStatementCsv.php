<?php

namespace App\Services\Documents;

use App\Exceptions\DocumentException;
use App\Services\Documents\Xml\XmlFields;

final class BankStatementCsv
{
    private const WIDTH = 10;

    public function parse(string $source, string $filename, ?string $account = null): array
    {
        if (! mb_check_encoding($source, 'UTF-8')) {
            $source = mb_convert_encoding($source, 'UTF-8', 'Windows-1251');
        }

        $reportedAccount = preg_match('/(?<!\d)\d{20}(?!\d)/', $filename, $match) === 1 ? $match[0] : null;
        if ($reportedAccount !== null && $account !== null && $reportedAccount !== $account) {
            throw new DocumentException('Расчётный счёт отличается от указанного в имени файла выписки.');
        }
        $account ??= $reportedAccount;
        if ($account === null) {
            throw new DocumentException('Укажите расчётный счёт из выписки или загрузите файл с исходным именем.');
        }
        if (substr($account, 5, 3) !== '810') {
            throw new DocumentException('Сейчас поддерживаются выписки по рублёвым расчётным счетам.');
        }

        $handle = fopen('php://temp', 'w+b');
        fwrite($handle, preg_replace('/^\xEF\xBB\xBF/', '', $source));
        rewind($handle);
        try {
            [$rows, $opening, $closing] = $this->read($handle);
        } finally {
            fclose($handle);
        }

        $totals = ['incoming' => 0, 'outgoing' => 0];
        $payments = [];
        foreach ($rows as $columns) {
            $row = $this->payment($columns, $account);
            $totals[$row['direction']] += $row['amount_minor'];
            $payments[] = $row;
        }

        return [
            'account' => $account,
            'rows' => $payments,
            'opening_minor' => $opening,
            'closing_minor' => $closing,
            'incoming_minor' => $totals['incoming'],
            'outgoing_minor' => $totals['outgoing'],
            'balanced' => $opening + $totals['incoming'] - $totals['outgoing'] === $closing,
        ];
    }

    private function read($handle): array
    {
        $rows = [];
        $opening = $closing = null;
        $totalsStarted = false;
        $line = 0;
        while (($columns = fgetcsv($handle, null, ';', '"', '')) !== false) {
            $line++;
            $columns = array_map(fn (?string $value): string => trim($value ?? ''), $columns);
            if (count($columns) > self::WIDTH) {
                throw new DocumentException('Не удалось разобрать структуру CSV. Загрузите выписку в исходном формате.');
            }
            $columns = array_pad($columns, self::WIDTH, '');
            $first = $columns[0];

            if (preg_match('/^Входящий остаток/iu', $first) === 1) {
                if ($opening !== null) {
                    throw new DocumentException('В файле несколько выписок. Загрузите каждую отдельно.');
                }
                $opening = $this->balance($columns);
            } elseif (preg_match('/^Исходящий остаток/iu', $first) === 1) {
                if ($closing !== null) {
                    throw new DocumentException('В файле несколько выписок. Загрузите каждую отдельно.');
                }
                $closing = $this->balance($columns);
                $totalsStarted = true;
            } elseif (preg_match('/^(?:Итого\s+)?Оборот/iu', $first) === 1) {
                $totalsStarted = true;
            } elseif ($opening !== null && ! $totalsStarted && XmlFields::date($first) !== '') {
                $rows[] = $columns;
            } elseif ($opening !== null && ! $totalsStarted && $rows !== [] && $first === '' && $columns[1] === '') {
                $index = array_key_last($rows);
                foreach ([2, 3, 4, 5, 6, 9] as $column) {
                    $rows[$index][$column] = trim($rows[$index][$column].' '.$columns[$column]);
                }
                if ($columns[7] !== '' || $columns[8] !== '') {
                    throw new DocumentException('В выписке есть сумма без даты операции.');
                }
            } elseif ($opening !== null && $first !== '') {
                throw new DocumentException("Строка {$line} выписки имеет неизвестный формат.");
            }

            if (count($rows) > 250) {
                throw new DocumentException('Загрузите выписку за более короткий период, до 250 операций в файле.');
            }
        }

        if ($rows === [] || $opening === null || $closing === null) {
            throw new DocumentException('Не найдены операции или остатки банковской выписки.');
        }

        return [$rows, $opening, $closing];
    }

    private function payment(array $row, string $account): array
    {
        $debit = $row[7] === '' ? 0 : $this->money($row[7]);
        $credit = $row[8] === '' ? 0 : $this->money($row[8]);
        if ($debit < 0 || $credit < 0 || ($debit > 0) === ($credit > 0)) {
            throw new DocumentException('В строке операции должно быть одно положительное списание или поступление.');
        }

        $accounts = $this->sides($row[6], true);
        $inns = $this->sides($row[5], true);
        $names = $this->sides($row[4]);
        $ownSide = array_search($account, $accounts, true);
        $otherSide = $ownSide === 0 ? 1 : 0;
        $expectedInn = $inns[$otherSide] ?? '';
        $inn = preg_match('/^(?:\d{10}|\d{12})$/D', $expectedInn) && trim($expectedInn, '0') !== '' ? $expectedInn : '';
        $partyAccount = $accounts[$otherSide] ?? '';
        $purpose = mb_substr($row[9], 0, 1000);
        $nonTrade = preg_match('/комисси[яию]|налогов\w*\s+(?:плат[её]ж|орган)|уплата\s+налог|(?:^|\W)енп(?:\W|$)|заработн|зарплат|подотч[её]т|собственн\w*\s+средств|между\s+(?:своими\s+)?счетами|возврат|пени|зай[ммы]|за[её]м|депозит|эквайринг|сняти[ея]\s+наличн/iu', $purpose) === 1;
        $direction = $credit > 0 ? 'incoming' : 'outgoing';
        $date = XmlFields::date($row[0]);
        $amount = $credit + $debit;
        $number = mb_substr($row[1], 0, 40);

        return [
            'date' => $date,
            'number' => $number,
            'direction' => $direction,
            'amount_minor' => $amount,
            'counterparty' => mb_substr($names[$otherSide] ?? '', 0, 255),
            'inn' => $inn,
            'counterparty_account' => $partyAccount,
            'purpose' => $purpose,
            'blocked' => $nonTrade || $inn === '' || $number === '' || $ownSide === false || $partyAccount === $account || ! preg_match('/^\d{20}$/D', $partyAccount),
            'fingerprint' => hash('sha256', implode('|', [$account, $date, $direction, $amount, ltrim($number, '0'), $inn, $partyAccount])),
        ];
    }

    private function sides(string $value, bool $numeric = false): array
    {
        $parts = array_map('trim', explode('\\', $value, 2));

        return $numeric ? array_map(fn (string $part): string => preg_replace('/\s+/u', '', $part), $parts) : $parts;
    }

    private function balance(array $columns): int
    {
        $value = $columns[8] !== '' ? $columns[8] : $columns[7];

        return $this->money($value);
    }

    private function money(string $value): int
    {
        $value = preg_replace('/\s+/u', '', $value);
        if (! preg_match('/^(-?)(\d{1,12})(?:[,.](\d{1,2}))?$/D', $value, $parts)) {
            throw new DocumentException('Не удалось прочитать сумму в банковской выписке.');
        }

        return ($parts[1] === '-' ? -1 : 1) * ((int) $parts[2] * 100 + (int) str_pad($parts[3] ?? '', 2, '0'));
    }
}
