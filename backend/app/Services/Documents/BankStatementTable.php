<?php

namespace App\Services\Documents;

use App\Exceptions\DocumentException;
use App\Services\Documents\Xml\XmlFields;

final class BankStatementTable
{
    public const COLUMNS = ['date', 'number', 'inn', 'party_account', 'party_name', 'purpose', 'own_account', 'amount', 'direction', 'incoming', 'outgoing'];

    private const LABELS = [
        'date' => ['дата', 'дата операции', 'дата платежа', 'дата проводки', 'дата и время операции', 'дата списания зачисления', 'date'],
        'number' => ['номер', 'номер платежа', 'номер документа', 'номер поручения', 'number'],
        'inn' => ['инн', 'инн контрагента', 'инн плательщика получателя', 'inn'],
        'party_account' => ['счет контрагента', 'счет плательщика получателя', 'расчетный счет контрагента', 'р с контрагента'],
        'party_name' => ['контрагент', 'наименование контрагента', 'плательщик получатель', 'counterparty'],
        'purpose' => ['назначение', 'назначение платежа', 'описание операции', 'purpose'],
        'own_account' => ['расчетный счет организации', 'счет организации', 'номер счета организации', 'счет выписки'],
        'amount' => ['сумма', 'сумма платежа', 'сумма операции', 'amount'],
        'direction' => ['направление', 'тип операции', 'вид операции', 'направление платежа', 'direction'],
        'incoming' => ['кредит', 'поступление', 'поступления', 'приход', 'зачисление', 'сумма поступления', 'credit'],
        'outgoing' => ['дебет', 'списание', 'списания', 'расход', 'сумма списания', 'debit'],
    ];

    public function layout(array $rows, ?int $header): array
    {
        $sample = array_slice($rows, 0, 20, true);
        $options = [];
        $candidate = null;
        $score = 0;
        foreach ($sample as $index => $line) {
            $values = array_values(array_filter($line, fn (string $cell): bool => $cell !== ''));
            if (count($values) < 2) {
                continue;
            }

            $options[] = ['row' => $index + 1, 'label' => mb_substr(implode(' · ', array_slice($values, 0, 4)), 0, 100)];
            $rank = count($this->suggest($line)) * 100 + count(array_filter($values, fn (string $cell): bool => preg_match('/\p{L}/u', $cell) === 1));
            if ($rank > $score) {
                $candidate = $index + 1;
                $score = $rank;
            }
        }

        $header ??= $candidate;
        if ($header === null || ! in_array($header, array_column($options, 'row'), true)) {
            throw new DocumentException('Не найдена строка заголовков. В таблице нужны хотя бы два столбца.');
        }
        $columns = $rows[$header - 1];
        $width = max(array_map('count', $rows));
        $columns = array_pad($columns, $width, '');
        $columns = array_map(fn (string $label, int $key): string => $label === '' ? 'Столбец '.($key + 1) : mb_substr($label, 0, 100), $columns, array_keys($columns));
        $suggestions = $this->suggest($columns);

        return [
            'kind' => 'mapping',
            'headers' => $columns,
            'header' => $header,
            'header_options' => $options,
            'layout_key' => hash('sha256', json_encode(array_map(self::normalize(...), $columns), JSON_THROW_ON_ERROR)),
            'suggestions' => $suggestions,
        ];
    }

    public function visualHeader(array $columns): array
    {
        $fields = $this->suggest($columns);

        return isset($fields['date']) && (isset($fields['amount']) || isset($fields['incoming']) || isset($fields['outgoing']))
            && count($fields) >= 3 ? $fields : [];
    }

    public function parse(array $rows, array $layout, array $input, string $filename): array
    {
        $columns = $input['mapping'];
        $required = match ($input['mode']) {
            'split' => ['date', 'incoming', 'outgoing'],
            'direction' => ['date', 'amount', 'direction'],
            'signed' => ['date', 'amount'],
        };
        $assigned = array_values($columns);
        if (array_diff($required, array_keys($columns)) !== [] || count($assigned) !== count(array_unique($assigned))
            || array_diff($assigned, array_keys($layout['headers'])) !== []) {
            throw new DocumentException('Сопоставьте обязательные поля с разными столбцами таблицы.');
        }

        $body = array_slice($rows, $layout['header'], null, true);
        $fileAccount = BankStatementValues::filenameAccount($filename);
        if ($fileAccount === null && isset($columns['own_account'])) {
            $numbers = [];
            foreach ($body as $row) {
                if ($this->date($row[$columns['date']] ?? '') !== '') {
                    $numbers[] = $row[$columns['own_account']] ?? '';
                }
            }
            $numbers = array_values(array_unique($numbers));
            $fileAccount = count($numbers) === 1 ? $numbers[0] : null;
        }
        $account = BankStatementValues::account($fileAccount, $input['account'] ?? null);
        $payments = [];
        foreach ($body as $index => $row) {
            $date = $this->date($row[$columns['date']] ?? '');
            if ($date === '' && $this->summaryRow($row)) {
                continue;
            }

            if ($date === '') {
                throw new DocumentException('Не удалось прочитать дату в строке '.($index + 1).'.');
            }

            $read = fn (string $field): string => isset($columns[$field]) ? ($row[$columns[$field]] ?? '') : '';
            $fileAccount = trim($read('own_account'));
            if (isset($columns['own_account']) && $fileAccount !== $account) {
                throw new DocumentException('Номер расчётного счёта в строке '.($index + 1).' отличается от выбранного.');
            }

            [$direction, $amount] = $this->amount($input['mode'], $read, $index + 1);
            $payments[] = BankStatementValues::payment($account, $date, $direction, $amount, [
                'number' => $read('number'),
                'inn' => $read('inn'),
                'counterparty_account' => $read('party_account'),
                'counterparty' => $read('party_name'),
                'purpose' => $read('purpose'),
            ]);
        }

        return BankStatementValues::statement(
            $account, $payments, BankStatementValues::money($input['opening'] ?? ''), BankStatementValues::money($input['closing'] ?? ''),
        );
    }

    private function amount(string $mode, callable $read, int $line): array
    {
        if ($mode === 'split') {
            $in = $read('incoming') === '' ? 0 : BankStatementValues::money($read('incoming'));
            $out = $read('outgoing') === '' ? 0 : BankStatementValues::money($read('outgoing'));
            if ($in < 0 || $out < 0 || ($in > 0) === ($out > 0)) {
                throw new DocumentException("Укажите одно положительное поступление или списание в строке {$line}.");
            }

            return [$in > 0 ? 'incoming' : 'outgoing', $in + $out];
        }

        $amount = BankStatementValues::money($read('amount'));
        if ($amount === 0 || ($mode === 'direction' && $amount < 0)) {
            throw new DocumentException("Проверьте сумму в строке {$line}.");
        }
        if ($mode === 'signed') {
            return [$amount > 0 ? 'incoming' : 'outgoing', abs($amount)];
        }

        $direction = match (self::normalize($read('direction'))) {
            'поступление', 'приход', 'зачисление', 'кредит', 'incoming', 'credit' => 'incoming',
            'списание', 'расход', 'дебет', 'outgoing', 'debit' => 'outgoing',
            default => throw new DocumentException("Не определено направление операции в строке {$line}."),
        };

        return [$direction, $amount];
    }

    private function date(string $value): string
    {
        $value = preg_replace('/^(\d{2}\.\d{2}\.\d{4}|\d{4}-\d{2}-\d{2})\s+\d{2}:\d{2}(?::\d{2})?$/D', '$1', $value);

        return XmlFields::date($value);
    }

    public function summaryRow(array $row): bool
    {
        $values = array_values(array_filter($row, fn (string $value): bool => $value !== ''));

        return $values === [] || preg_match('/^(?:(?:входящий|исходящий|начальный|конечный) остаток|итого|всего оборотов|обороты)(?: |$)/u', self::normalize($values[0])) === 1;
    }

    private function suggest(array $columns): array
    {
        $names = array_map(fn (string $label): string => preg_replace('/ (?:руб|рублей|rub)$/u', '', self::normalize($label)), $columns);
        $choices = [];
        foreach (self::LABELS as $field => $variants) {
            $matches = array_keys(array_intersect($names, $variants));
            if (count($matches) === 1) {
                $choices[$field] = $matches[0];
            }
        }

        return $choices;
    }

    private static function normalize(string $label): string
    {
        return trim(preg_replace('/[^\p{L}\d]+/u', ' ', str_replace(['ё', '№'], ['е', 'номер '], mb_strtolower($label))));
    }
}
