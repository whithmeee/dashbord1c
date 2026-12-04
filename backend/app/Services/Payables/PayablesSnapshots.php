<?php

namespace App\Services\Payables;

use App\Exceptions\OneCException;
use App\Models\Integration;
use App\Services\OneCClient;
use App\Services\OneCSchemaIndex;
use App\Services\Receivables\ReceivablesCounterpartyNames;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

final class PayablesSnapshots
{
    private const CACHE_SECONDS = 600;

    private const CALENDAR_DOCUMENT_LIMIT = 3000;

    public function __construct(
        private readonly OneCSchemaIndex $index,
        private readonly SupplierBalanceReader $reader,
        private readonly ReceivablesCounterpartyNames $names,
        private readonly SupplierDocumentHeaders $headers,
        private readonly SupplierPaymentCalendar $calendar,
        private readonly PayablesOrganizations $organizations,
    ) {}

    public function get(Integration $integration, CarbonImmutable $date, bool $refresh): array
    {
        $key = $integration->onecCacheKey('payables:v1:'.$date->toDateString());
        if ($refresh) {
            Cache::forget($key);
        }

        return Cache::remember($key, self::CACHE_SECONDS, fn (): array => $this->build($integration, $date));
    }

    private function build(Integration $integration, CarbonImmutable $date): array
    {
        $client = new OneCClient($integration);
        $schema = $this->index->load($client);
        $configuration = $this->reader->configuration($schema);
        $rows = $this->reader->read($client, $schema, $date);
        $issues = [];

        try {
            $documents = SupplierDocumentRows::fromBalances($this->reader->read($client, $schema, $date, documents: true));
        } catch (OneCException) {
            $documents = [];
            $issues[] = 'documents_unavailable';
        }

        $headers = $this->loadHeaders($client, $schema, $rows, $documents, $issues);

        return [
            'as_of' => $date->toDateString(),
            'generated_at' => now()->toIso8601String(),
            'configuration' => $configuration->value,
            'rows' => array_map(fn (array $row): array => array_intersect_key($row, array_flip(['counterparty', 'organization', 'contract', 'scope', 'debt', 'advance'])), $rows),
            'documents' => $documents,
            'headers' => $headers,
            'names' => $this->supplierNames($client, $schema, $rows, $issues),
            'organizations' => $this->organizations->load($client, $schema, $rows),
            'issues' => array_values(array_unique($issues)),
        ];
    }

    private function loadHeaders(OneCClient $client, array $schema, array $rows, array $documents, array &$issues): array
    {
        if ($documents === []) {
            return [];
        }

        $entities = array_values(array_unique(array_column($documents, 'entity')));
        $withDueDates = $this->headers->supportsDueDates($schema, $entities);
        $withCalendar = $this->calendar->supports($schema, $entities);
        if (! $withDueDates && ! $withCalendar) {
            $issues[] = 'terms_unsupported';

            return [];
        }

        $subject = $withDueDates ? $documents : PayablesTerms::candidates($rows, $documents);
        if (count($subject) > self::CALENDAR_DOCUMENT_LIMIT) {
            $subject = array_slice($subject, 0, self::CALENDAR_DOCUMENT_LIMIT);
            $issues[] = 'terms_partial';
        }
        $loaded = $this->headers->load($client, $schema, $subject, $withDueDates, $withCalendar);
        $headers = $loaded['headers'];
        if ($withCalendar) {
            $headers = $this->withCalendarDates($client, $headers, $issues);
        }
        if (! $loaded['complete']) {
            $issues[] = 'terms_partial';
        }

        return $headers;
    }

    private function withCalendarDates(OneCClient $client, array $headers, array &$issues): array
    {
        $undated = array_filter($headers, fn (array $header): bool => $header['due_date'] === null);
        $found = $this->calendar->dueDates($client, $undated);
        if (! $found['complete']) {
            $issues[] = 'terms_partial';
        }

        foreach ($found['due_dates'] as $key => $date) {
            $headers[$key]['due_date'] = $date;
        }

        return $headers;
    }

    private function supplierNames(OneCClient $client, array $schema, array $rows, array &$issues): array
    {
        $keys = array_values(array_unique(array_filter(array_column($rows, 'counterparty'), fn (string $key): bool => Str::isUuid($key))));

        try {
            return $this->names->load($client, $schema, $keys);
        } catch (OneCException) {
            $issues[] = 'names_partial';

            return [];
        }
    }
}
