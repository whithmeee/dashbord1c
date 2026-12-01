<?php

namespace App\Services\Documents;

use App\Exceptions\DocumentException;
use App\Services\Documents\Kinds\DocumentKinds;
use Carbon\CarbonImmutable;
use Throwable;

class DocumentNormalizer
{
    public function normalize(array $raw): array
    {
        $type = (string) ($raw['type'] ?? '');
        if ($type === StockTransfer::TYPE && count((array) ($raw['items'] ?? [])) > 50) {
            throw new DocumentException('В перемещении больше 50 позиций. Загрузите позиции отдельными документами.');
        }
        $cash = CashOrder::tryFrom($type) === null ? [] : ['cash' => $this->cash($raw['cash'] ?? null)];
        $transfer = $type === StockTransfer::TYPE ? ['transfer' => $this->transfer($raw['transfer'] ?? null)] : [];

        return [
            'type' => DocumentKinds::has($type) ? $type : DocumentKinds::DEFAULT,
            'number' => $this->text($raw['number'] ?? null),
            'date' => $this->date($raw['date'] ?? null),
            'counterparty' => $this->party($raw['counterparty'] ?? null),
            'buyer' => $this->party($raw['buyer'] ?? null),
            'contract' => $this->contract($raw['contract'] ?? null),
            'base_document' => $this->baseDocument($raw['base_document'] ?? null),
            'items' => $cash === [] ? $this->items($raw['items'] ?? []) : [],
            'total' => $this->number($raw['total'] ?? null),
            'vat_total' => $this->number($raw['vat_total'] ?? null),
            'warehouse_key' => $this->key($raw['warehouse_key'] ?? null),
        ] + $cash + $transfer + ($type === 'reconciliation' ? array_intersect_key($raw, ['reconciliation' => true]) : []);
    }

    private function transfer(mixed $value): array
    {
        $value = is_array($value) ? $value : [];

        return [
            'source_key' => $this->key($value['source_key'] ?? null),
            'destination_key' => $this->key($value['destination_key'] ?? null),
            'source_name' => mb_substr($this->text($value['source_name'] ?? null), 0, 255),
            'destination_name' => mb_substr($this->text($value['destination_name'] ?? null), 0, 255),
        ];
    }

    private function cash(mixed $value): array
    {
        $value = is_array($value) ? $value : [];

        return [
            'base' => mb_substr($this->text($value['base'] ?? null), 0, 500),
            'purpose' => mb_substr($this->text($value['purpose'] ?? null), 0, 500),
            'application' => mb_substr($this->text($value['application'] ?? null), 0, 500),
            'vat_rate' => mb_substr($this->text($value['vat_rate'] ?? null), 0, 20),
            'operation' => mb_substr($this->text($value['operation'] ?? null), 0, 32),
            'cash_key' => $this->key($value['cash_key'] ?? null),
        ];
    }

    private function contract(mixed $contract): array
    {
        $contract = is_array($contract) ? $contract : [];
        $date = $this->text($contract['date'] ?? null);

        return [
            'number' => mb_substr($this->text($contract['number'] ?? null), 0, 100),
            'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) === 1 ? $this->date($date) : '',
            'chosen_key' => $this->key($contract['chosen_key'] ?? null),
        ];
    }

    private function party(mixed $party): array
    {
        $party = is_array($party) ? $party : [];

        return [
            'name' => $this->text($party['name'] ?? null),
            'inn' => preg_replace('/\D/', '', $this->text($party['inn'] ?? null)),
            'kpp' => preg_replace('/\D/', '', $this->text($party['kpp'] ?? null)),
            'chosen_key' => $this->key($party['chosen_key'] ?? null),
            'ref_key' => null,
            'match' => 'missing',
        ];
    }

    private function baseDocument(mixed $base): array
    {
        $base = is_array($base) ? $base : [];

        return [
            'number' => $this->text($base['number'] ?? null),
            'date' => $this->date($base['date'] ?? null),
            'chosen_key' => $this->key($base['chosen_key'] ?? null),
            'ref_key' => null,
            'match' => 'missing',
        ];
    }

    private function before(array $item, string $field): float
    {
        $nested = is_array($item['before'] ?? null) ? $item['before'] : [];

        return $this->number($item["before_{$field}"] ?? $nested[$field] ?? null);
    }

    private function items(mixed $items): array
    {
        if (! is_array($items)) {
            return [];
        }

        return array_values(array_map(fn (array $item): array => [
            'name' => $this->text($item['name'] ?? null),
            'line_type' => in_array($item['line_type'] ?? null, ['goods', 'services'], true) ? $item['line_type'] : null,
            'quantity' => $this->number($item['quantity'] ?? null),
            'price' => $this->number($item['price'] ?? null),
            'amount' => $this->number($item['amount'] ?? null),
            'before_quantity' => $this->before($item, 'quantity'),
            'before_price' => $this->before($item, 'price'),
            'before_amount' => $this->before($item, 'amount'),
            'unit' => $this->text($item['unit'] ?? null),
            'unit_key' => $this->text($item['unit_key'] ?? null) ?: null,
            'warehouse_key' => $this->key($item['warehouse_key'] ?? null),
            'vat_rate' => $this->text($item['vat_rate'] ?? null),
            'chosen_key' => $this->key($item['chosen_key'] ?? null),
            'ref_key' => null,
            'match' => 'missing',
        ], array_slice(array_filter($items, 'is_array'), 0, 50)));
    }

    private function text(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    private function number(mixed $value): float
    {
        if (is_string($value)) {
            $value = str_replace([' ', "\u{a0}", ','], ['', '', '.'], $value);
        }

        return is_numeric($value) ? round((float) $value, 4) : 0.0;
    }

    private function key(mixed $value): ?string
    {
        return $this->text($value) ?: null;
    }

    private function date(mixed $value): string
    {
        $value = $this->text($value);
        if ($value === '') {
            return '';
        }

        try {
            return CarbonImmutable::parse($value)->format('Y-m-d');
        } catch (Throwable) {
            return '';
        }
    }
}
