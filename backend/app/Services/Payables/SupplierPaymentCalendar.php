<?php

namespace App\Services\Payables;

use App\Exceptions\OneCException;
use App\Services\OneCClient;

final class SupplierPaymentCalendar
{
    private const CHUNK = 40;

    private const ROW_LIMIT = 1000;

    private const INVOICES = 'Document_СчетНаОплатуПоставщика';

    private const LINES = 'Document_СчетНаОплатуПоставщика_ПлатежныйКалендарь';

    public function supports(array $schema, array $entities): bool
    {
        if (! isset($schema[self::INVOICES]['ДокументОснование_Key'], $schema[self::LINES]['ДатаОплаты'], $schema[self::LINES]['СуммаОплаты'])) {
            return false;
        }

        foreach ($entities as $entity) {
            if (isset($schema[$entity]['СуммаДокумента']) && (isset($schema[$entity]['Заказ']) || isset($schema[$entity]['ДокументОснование']))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, array{bases?: list<string>, amount?: ?int}>  $headers
     * @return array{due_dates: array<string, string>, complete: bool}
     */
    public function dueDates(OneCClient $client, array $headers): array
    {
        $bases = array_values(array_unique(array_merge(...array_map(fn (array $header): array => $header['bases'] ?? [], array_values($headers)) ?: [[]])));
        if ($bases === []) {
            return ['due_dates' => [], 'complete' => true];
        }

        try {
            $invoices = $this->invoices($client, $bases);
            $lines = $this->lines($client, array_keys($invoices));
        } catch (OneCException) {
            return ['due_dates' => [], 'complete' => false];
        }

        $links = $this->links($headers, $invoices);
        $dueDates = [];
        foreach ($headers as $key => $header) {
            $own = array_keys(array_filter($links, fn (array $keys): bool => in_array($key, $keys, true)));
            $due = $this->dueDate($own, $links, $invoices, $lines, $header['amount'] ?? null);
            if ($due !== null) {
                $dueDates[$key] = $due;
            }
        }

        return ['due_dates' => $dueDates, 'complete' => true];
    }

    private function links(array $headers, array $invoices): array
    {
        $links = [];
        foreach ($invoices as $ref => $invoice) {
            foreach ($headers as $key => $header) {
                if (array_intersect($header['bases'] ?? [], [$ref, $invoice['base']]) !== []) {
                    $links[$ref][] = $key;
                }
            }
        }

        return $links;
    }

    private function invoices(OneCClient $client, array $bases): array
    {
        $invoices = [];
        foreach (['Ref_Key', 'ДокументОснование_Key'] as $field) {
            foreach (array_chunk($bases, self::CHUNK) as $chunk) {
                $filter = implode(' or ', array_map(fn (string $base): string => "{$field} eq guid'{$base}'", $chunk));
                $rows = $client->fetchTop(self::INVOICES, ['$select' => 'Ref_Key,ДокументОснование_Key,СуммаДокумента', '$filter' => $filter], self::ROW_LIMIT);
                if (count($rows) >= self::ROW_LIMIT) {
                    throw new OneCException('Слишком много счетов на оплату поставщикам.');
                }

                foreach ($rows as $row) {
                    $invoices[$row['Ref_Key']] = ['base' => $row['ДокументОснование_Key'] ?? '', 'amount' => $this->cents($row['СуммаДокумента'] ?? null)];
                }
            }
        }

        return $invoices;
    }

    private function lines(OneCClient $client, array $invoices): array
    {
        $lines = [];
        foreach (array_chunk($invoices, self::CHUNK) as $chunk) {
            $filter = implode(' or ', array_map(fn (string $ref): string => "Ref_Key eq guid'{$ref}'", $chunk));
            $rows = $client->fetchTop(self::LINES, ['$select' => 'Ref_Key,ДатаОплаты,СуммаОплаты', '$filter' => $filter], self::ROW_LIMIT);
            if (count($rows) >= self::ROW_LIMIT) {
                throw new OneCException('Слишком много строк платёжного календаря.');
            }

            foreach ($rows as $row) {
                $lines[$row['Ref_Key']][] = ['date' => substr((string) ($row['ДатаОплаты'] ?? ''), 0, 10), 'cents' => $this->cents($row['СуммаОплаты'] ?? null)];
            }
        }

        return $lines;
    }

    private function dueDate(array $own, array $links, array $invoices, array $lines, ?int $documentAmount): ?string
    {
        if ($own === [] || $documentAmount === null) {
            return null;
        }

        $dates = [];
        $total = 0;
        foreach ($own as $ref) {
            $calendar = $lines[$ref] ?? [];
            $sum = array_sum(array_column($calendar, 'cents'));
            if (count($links[$ref]) !== 1 || $calendar === [] || $invoices[$ref]['amount'] !== $sum) {
                return null;
            }

            $total += $sum;
            array_push($dates, ...array_column($calendar, 'date'));
        }

        $dates = array_values(array_unique($dates));

        return $total === $documentAmount && count($dates) === 1 && preg_match('/^20\d{2}-\d{2}-\d{2}$/', $dates[0]) ? $dates[0] : null;
    }

    private function cents(mixed $value): ?int
    {
        return is_numeric($value) ? (int) round($value * 100) : null;
    }
}
