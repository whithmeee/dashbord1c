<?php

namespace App\Services\MonthClose;

use App\Services\OneCClient;
use App\Services\OneCConfiguration;
use Carbon\CarbonImmutable;

class MonthCloseInvoices
{
    public const CHECK = 'no_invoice';

    public const DEFINITION = ['label' => 'Нет счёта-фактуры', 'severity' => 'warning'];

    private const ISSUING_DAYS = 5;

    private const BASIS = 'ДокументыОснования';

    private const INVOICE_FIELDS = ['Ref_Key', 'Date', 'Posted', self::BASIS];

    private const SALE_OPERATION = ['Document_РасходнаяНакладная' => 'ПродажаПокупателю'];

    private const SALES = [
        'unf' => ['invoice' => 'Document_СчетФактура', 'sales' => [OneCConfiguration::UNF_SALE, 'Document_АктВыполненныхРабот']],
        'accounting' => ['invoice' => 'Document_СчетФактураВыданный', 'sales' => [OneCConfiguration::ACCOUNTING_SALE]],
    ];

    public function source(array $schema, array $published): ?array
    {
        $profile = OneCConfiguration::detect($schema);
        $config = $profile === null ? null : (self::SALES[$profile->value] ?? null);
        if ($config === null || array_diff(self::INVOICE_FIELDS, array_keys($schema[$config['invoice']] ?? [])) !== []) {
            return null;
        }

        $sales = array_values(array_filter($config['sales'], fn (string $entity): bool => isset($published[$entity])));

        return $sales === [] ? null : ['invoice' => $config['invoice'], 'sales' => $sales];
    }

    /**
     * @return list<string>
     */
    public function extraFields(array $source, string $entity): array
    {
        return in_array($entity, $source['sales'], true) && isset(self::SALE_OPERATION[$entity]) ? ['ВидОперации'] : [];
    }

    /**
     * Posted sales without a posted outgoing invoice; nothing is reported when the month has no invoices at all.
     *
     * @param  array{invoice: string, sales: list<string>}  $source
     * @param  array<string, list<array<string, mixed>>>  $documents
     * @return array<string, list<array<string, mixed>>>|null null when the month has no invoices to compare with
     */
    public function missing(OneCClient $client, array $source, array $documents, CarbonImmutable $month): ?array
    {
        $based = $this->basedDocuments($this->invoices($client, $source['invoice'], $month));
        if ($based === []) {
            return null;
        }

        $missing = [];
        foreach ($source['sales'] as $entity) {
            foreach ($documents[$entity] ?? [] as $row) {
                if ($this->needsInvoice($entity, $row) && ! isset($based[strtolower((string) $row['Ref_Key'])])) {
                    $missing[$entity][] = $row;
                }
            }
        }

        return $missing;
    }

    private function needsInvoice(string $entity, array $row): bool
    {
        return ($row['Posted'] ?? false) === true
            && (! isset(self::SALE_OPERATION[$entity]) || ($row['ВидОперации'] ?? '') === self::SALE_OPERATION[$entity]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function invoices(OneCClient $client, string $entity, CarbonImmutable $month): array
    {
        $from = $month->startOfMonth()->format('Y-m-d\T00:00:00');
        $to = $month->startOfMonth()->addMonth()->addDays(self::ISSUING_DAYS)->format('Y-m-d\T00:00:00');

        return $client->fetchAll($entity, [
            '$filter' => "Date ge datetime'{$from}' and Date lt datetime'{$to}' and DeletionMark eq false and Posted eq true",
            '$select' => implode(',', self::INVOICE_FIELDS),
            '$orderby' => 'Ref_Key',
        ], (int) config('services.onec.query_max_pages'));
    }

    /**
     * @param  list<array<string, mixed>>  $invoices
     * @return array<string, true>
     */
    private function basedDocuments(array $invoices): array
    {
        $based = [];
        foreach ($invoices as $invoice) {
            foreach ((array) ($invoice[self::BASIS] ?? []) as $line) {
                $based[strtolower((string) ($line['ДокументОснование'] ?? ''))] = true;
            }
        }

        return $based;
    }
}
