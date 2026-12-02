<?php

namespace App\Services\Documents;

use App\Exceptions\DocumentException;
use App\Services\Documents\Xml\XmlFields;

final class BankStatementCsv
{
    private const WIDTH = 10;

    public function looksLikeBankExport(string $source): bool
    {
        return preg_match('/^\s*"?1"?;"?2"?;"?3"?;"?4"?;"?5"?;"?6"?;"?7"?;"?8"?;"?9"?;"?10"?\s*(?:\r?\n|$)/', $source) === 1;
    }

    public function parse(string $source, string $filename, ?string $account = null): array
    {
        $account = BankStatementValues::account(BankStatementValues::filenameAccount($filename), $account);
        $handle = fopen('php://temp', 'w+b');
        fwrite($handle, BankStatementValues::text($source));
        rewind($handle);
        try {
            [$rows, $opening, $closing] = $this->read($handle);
        } finally {
            fclose($handle);
        }

        return BankStatementValues::statement(
            $account,
            array_map(fn (array $columns): array => $this->payment($columns, $account), $rows),
            $opening,
            $closing,
        );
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

            if (count($rows) > BankStatementValues::MAX_OPERATIONS) {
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
        $debit = $row[7] === '' ? 0 : BankStatementValues::money($row[7]);
        $credit = $row[8] === '' ? 0 : BankStatementValues::money($row[8]);
        if ($debit < 0 || $credit < 0 || ($debit > 0) === ($credit > 0)) {
            throw new DocumentException('В строке операции должно быть одно положительное списание или поступление.');
        }

        $accounts = $this->sides($row[6], true);
        $inns = $this->sides($row[5], true);
        $names = $this->sides($row[4]);
        $ownSide = array_search($account, $accounts, true);
        $otherSide = $ownSide === 0 ? 1 : 0;

        return BankStatementValues::payment($account, XmlFields::date($row[0]), $credit > 0 ? 'incoming' : 'outgoing', $credit + $debit, [
            'number' => $row[1],
            'inn' => $inns[$otherSide] ?? '',
            'counterparty' => $names[$otherSide] ?? '',
            'counterparty_account' => $accounts[$otherSide] ?? '',
            'purpose' => $row[9],
            'blocked' => $ownSide === false,
        ]);
    }

    private function sides(string $value, bool $numeric = false): array
    {
        $parts = array_map('trim', explode('\\', $value, 2));

        return $numeric ? array_map(fn (string $part): string => preg_replace('/\s+/u', '', $part), $parts) : $parts;
    }

    private function balance(array $columns): int
    {
        return BankStatementValues::money($columns[8] !== '' ? $columns[8] : $columns[7]);
    }
}
