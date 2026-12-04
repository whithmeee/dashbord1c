<?php

namespace App\Services\Payables;

use App\Models\Integration;
use App\Services\OneCClient;
use App\Services\OneCDocumentLink;
use App\Services\OneCSchemaIndex;

final class PayablesSupplierDetails
{
    private const DOCUMENT_LIMIT = 200;

    public function __construct(
        private readonly OneCSchemaIndex $index,
        private readonly SupplierDocumentHeaders $headers,
        private readonly SupplierContractNames $contracts,
        private readonly SupplierCurrencies $currencies,
        private readonly OneCDocumentLink $links,
    ) {}

    public function build(Integration $integration, PayablesReport $report, string $supplier): ?array
    {
        $position = $report->positions()[$supplier] ?? null;
        if ($position === null) {
            return null;
        }

        $snapshot = $report->snapshot();
        $scopes = PayablesTerms::scopes($report->rows())[$supplier];
        $index = PayablesTerms::documentIndex($snapshot['documents']);
        $client = new OneCClient($integration);
        $schema = $this->index->load($client);
        $documents = $this->documents($scopes, $supplier, $index);
        $headers = $this->headers($client, $schema, $documents, $snapshot['headers']);
        $accounting = $this->currencies->accountingKeys($client, $schema, array_filter(array_column($headers, 'currency')));
        $contractNames = $this->contracts->load($client, $schema, array_column($scopes, 'contract'));
        $contracts = [];
        foreach ($scopes as $key => $scope) {
            if ($scope['debt'] === 0 && $scope['advance'] === 0) {
                continue;
            }

            $confirmed = PayablesTerms::scopeDocuments($scope, $key, $supplier, $index);
            $contracts[] = [
                'contract' => $contractNames[$scope['contract']] ?? null,
                'organization' => $snapshot['organizations'][$scope['organization']] ?? null,
                'debt' => Cents::format($scope['debt']),
                'advance' => Cents::format($scope['advance']),
                'due' => Cents::format(max(0, $scope['debt'] - $scope['advance'])),
                'advance_note' => $scope['advance'] > 0 && $scope['debt'] > 0 ? 'Аванс в этом разрезе не привязан к документам, поэтому сумма после зачёта не разнесена по документам и срокам.' : null,
                'missing' => $confirmed === null ? $this->missing($key, $index[$supplier][$key] ?? [], $scope, $snapshot['issues']) : null,
                'documents' => $confirmed === null ? [] : $this->present($integration, $confirmed, $headers, $accounting, $scope['advance'] === 0, $snapshot['as_of']),
            ];
        }

        return [
            'supplier' => $this->supplier($integration, $position),
            'contracts' => $contracts,
            'notices' => $report->notices(),
        ];
    }

    private function supplier(Integration $integration, array $position): array
    {
        $fields = ['debt', 'advance', 'due', 'overdue', 'today', 'future', 'unconfirmed'];

        return ['key' => $position['key'], 'name' => $position['name'], 'open_url' => $this->links->counterparty($integration, $position['key'])]
            + array_map(fn (int $cents): string => Cents::format($cents), array_intersect_key($position, array_flip($fields)));
    }

    private function documents(array $scopes, string $supplier, array $index): array
    {
        $documents = [];
        foreach (array_keys($scopes) as $key) {
            array_push($documents, ...($index[$supplier][$key] ?? []));
        }

        return $documents;
    }

    private function headers(OneCClient $client, array $schema, array $documents, array $known): array
    {
        $missing = array_values(array_filter($documents, fn (array $document): bool => ! isset($known[$document['entity'].':'.$document['reference']])));
        $loaded = $missing === [] ? [] : $this->headers->load($client, $schema, $missing, false)['headers'];

        return $known + $loaded;
    }

    private function present(Integration $integration, array $documents, array $headers, array $accounting, bool $dated, string $asOf): array
    {
        usort($documents, fn (array $left, array $right): int => $right['cents'] <=> $left['cents']);

        return array_map(function (array $document) use ($integration, $headers, $accounting, $dated, $asOf): array {
            $header = $headers[$document['entity'].':'.$document['reference']] ?? null;
            $amount = $header['amount'] ?? null;
            $settled = $amount !== null && $amount > $document['cents'] && in_array($header['currency'] ?? '', $accounting, true);

            return [
                'document' => $header['label'] ?? SupplierDocumentTitles::for($document['entity']).' · номер недоступен',
                'open_url' => $this->links->document($integration, $document['entity'], $document['reference']),
                'remaining' => Cents::format($document['cents']),
                'document_amount' => $settled ? Cents::format($amount) : null,
                'paid' => $settled ? Cents::format($amount - $document['cents']) : null,
                'due_date' => $header['due_date'] ?? null,
                'status' => $dated ? PayablesTerms::bucket($header['due_date'] ?? null, $asOf) : null,
            ];
        }, array_slice($documents, 0, self::DOCUMENT_LIMIT));
    }

    private function missing(string $key, array $documents, array $scope, array $issues): string
    {
        return match (true) {
            str_starts_with($key, 'row:') => 'В 1С остаток не привязан к организации или договору, поэтому документальную разбивку подтвердить нельзя.',
            in_array('documents_unavailable', $issues, true) => '1С не отдала остатки в разрезе документов: подтвердить, из каких документов сложился долг, нельзя.',
            $documents === [] => '1С не вернула документы-основания этого остатка.',
            array_sum(array_column($documents, 'cents')) > $scope['debt'] => 'Документы дают '.Cents::format(array_sum(array_column($documents, 'cents'))).', а остаток по договору в 1С — '.Cents::format($scope['debt']).'. Часть документов закрыта переплатой, которую нельзя отнести к конкретному документу, поэтому разбивка не подтверждена.',
            default => 'По документам подтверждено '.Cents::format(array_sum(array_column($documents, 'cents'))).' из '.Cents::format($scope['debt']).'. Остальные документы 1С не отдала.',
        };
    }
}
