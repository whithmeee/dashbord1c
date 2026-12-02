<?php

namespace App\Services\Documents;

use App\Exceptions\DocumentException;
use App\Services\Documents\Xml\XmlFields;

final class BankClientExchange
{
    public const SIGNATURE = '1CClientBankExchange';

    public function parse(string $source, ?string $requestedAccount): array
    {
        [$header, $balances, $sections] = $this->sections($source);
        $accounts = array_values(array_unique(array_filter(array_column($balances, 'РасчСчет'))));
        if (count($accounts) > 1 && $requestedAccount === null) {
            throw new DocumentException('В файле несколько расчётных счетов. Укажите номер счёта, операции которого нужно показать.');
        }

        $account = BankStatementValues::account(count($accounts) === 1 ? $accounts[0] : null, $requestedAccount);
        if (! in_array($account, $accounts, true)) {
            throw new DocumentException('В файле не найдены остатки по указанному расчётному счёту.');
        }

        $rows = [];
        foreach ($sections as $section) {
            foreach (['outgoing' => ['Плательщик', 'Получатель', 'ДатаСписано'], 'incoming' => ['Получатель', 'Плательщик', 'ДатаПоступило']] as $direction => [$own, $other, $dateField]) {
                if ($this->partyAccount($section, $own) !== $account || ($section[$dateField] ?? '') === '') {
                    continue;
                }

                $rows[] = $this->payment($section, $account, $direction, $other, $dateField);
            }
        }

        $balances = array_values(array_filter($balances, fn (array $section): bool => ($section['РасчСчет'] ?? null) === $account));
        [$opening, $closing, $verified] = $this->verifyBalances($header, $balances, $rows);

        return BankStatementValues::statement($account, $rows, $opening, $closing, $verified);
    }

    private function sections(string $source): array
    {
        $lines = preg_split('/\r\n|\n|\r/', $source);
        if (trim(array_shift($lines) ?? '') !== self::SIGNATURE) {
            throw new DocumentException('Не найден заголовок файла «1С:Клиент банка».');
        }

        $header = $fields = $balances = $documents = [];
        $section = null;
        $completed = false;
        foreach ($lines as $sourceLine) {
            $line = trim($sourceLine);
            [$key, $value] = array_pad(explode('=', $line, 2), 2, '');
            if (in_array($key, ['СекцияРасчСчет', 'СекцияДокумент'], true) && $section === null) {
                $section = $key;
                $fields = ['kind' => trim($value)];
            } elseif ($line === 'КонецРасчСчет' && $section === 'СекцияРасчСчет') {
                $balances[] = $fields;
                $section = null;
            } elseif ($line === 'КонецДокумента' && $section === 'СекцияДокумент') {
                $documents[] = $fields;
                $section = null;
            } elseif ($line === 'КонецФайла' && $section === null) {
                $completed = true;
                break;
            } elseif (in_array($key, ['СекцияРасчСчет', 'СекцияДокумент', 'КонецРасчСчет', 'КонецДокумента', 'КонецФайла'], true)) {
                throw new DocumentException('Нарушена последовательность секций файла «1С:Клиент банка».');
            } elseif (str_contains($line, '=')) {
                if ($section === null) {
                    $header[trim($key)] = trim($value);
                } else {
                    $fields[trim($key)] = trim($value);
                }
            }
        }

        if (! $completed || $balances === []) {
            throw new DocumentException('В файле «1С:Клиент банка» отсутствует секция остатков или конец выгрузки.');
        }

        return [$header, $balances, $documents];
    }

    private function payment(array $section, string $account, string $direction, string $other, string $dateField): array
    {
        $date = XmlFields::date($section[$dateField]);
        $amount = BankStatementValues::money($section['Сумма'] ?? '');
        if ($date === '' || $amount <= 0) {
            throw new DocumentException('В платёжном документе не удалось прочитать банковскую дату или положительную сумму.');
        }

        $name = ($section[$other.'1'] ?? '') ?: ($section[$other] ?? '');
        preg_match('/(?<!\d)(?:\d{12}|\d{10})(?!\d)/', $section[$other] ?? '', $embeddedInn);
        $purpose = $section['НазначениеПлатежа'] ?? '';
        if ($purpose === '') {
            $purpose = implode(' ', array_filter(array_map(fn (int $number): string => $section['НазначениеПлатежа'.$number] ?? '', range(1, 6))));
        }

        return BankStatementValues::payment($account, $date, $direction, $amount, [
            'number' => $section['Номер'] ?? '',
            'inn' => ($section[$other.'ИНН'] ?? '') ?: ($embeddedInn[0] ?? ''),
            'counterparty' => $name,
            'counterparty_account' => $this->partyAccount($section, $other),
            'purpose' => $purpose,
            'blocked' => preg_match('/^Плат[её]жное поручение$/iu', $section['kind']) !== 1,
        ]);
    }

    private function partyAccount(array $section, string $side): string
    {
        $number = ($section[$side.'Счет'] ?? '') ?: (($section[$side.'РасчСчет'] ?? '') ?: ($section[$side.'2'] ?? ''));

        return preg_replace('/\s+/u', '', $number);
    }

    private function verifyBalances(array $header, array $sections, array $rows): array
    {
        usort($sections, fn (array $a, array $b): int => XmlFields::date($a['ДатаНачала'] ?? '') <=> XmlFields::date($b['ДатаНачала'] ?? ''));
        $opening = $closing = $previousTo = null;
        $verified = true;
        $counted = 0;
        foreach ($sections as $section) {
            $from = XmlFields::date($section['ДатаНачала'] ?? $header['ДатаНачала'] ?? '');
            $to = XmlFields::date($section['ДатаКонца'] ?? (count($sections) === 1 ? ($header['ДатаКонца'] ?? '') : $from)) ?: $from;
            if ($from === '' || $to < $from || ($previousTo !== null && $from <= $previousTo)) {
                throw new DocumentException('У периодов остатков в файле ошибочные или пересекающиеся даты.');
            }

            $startBalance = BankStatementValues::money($section['НачальныйОстаток'] ?? '');
            $opening ??= $startBalance;
            $verified = $verified && ($closing === null || $closing === $startBalance);
            $totals = ['incoming' => 0, 'outgoing' => 0];
            foreach ($rows as $row) {
                if ($row['date'] >= $from && $row['date'] <= $to) {
                    $totals[$row['direction']] += $row['amount_minor'];
                    $counted++;
                }
            }

            $in = ($section['ВсегоПоступило'] ?? '') !== '' ? BankStatementValues::money($section['ВсегоПоступило']) : null;
            $out = ($section['ВсегоСписано'] ?? '') !== '' ? BankStatementValues::money($section['ВсегоСписано']) : null;
            $closing = ($section['КонечныйОстаток'] ?? '') !== '' ? BankStatementValues::money($section['КонечныйОстаток']) : null;
            if ($closing === null && ($in === null || $out === null)) {
                throw new DocumentException('В файле нужен конечный остаток или оба итоговых оборота по счёту.');
            }
            $closing ??= $startBalance + $in - $out;
            $verified = $verified && ($in === null || $totals['incoming'] === $in) && ($out === null || $totals['outgoing'] === $out)
                && $startBalance + $totals['incoming'] - $totals['outgoing'] === $closing;
            $previousTo = $to;
        }

        return [$opening, $closing, $verified && $counted === count($rows)];
    }
}
