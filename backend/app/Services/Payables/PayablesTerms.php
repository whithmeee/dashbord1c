<?php

namespace App\Services\Payables;

use App\Services\SettlementTotals;

final class PayablesTerms
{
    public const BUCKETS = ['overdue', 'today', 'future', 'unconfirmed'];

    private const EMPTY_REF = '00000000-0000-0000-0000-000000000000';

    public static function scopes(array $rows): array
    {
        $scopes = [];
        foreach ($rows as $index => $row) {
            if (in_array($row['counterparty'], ['', self::EMPTY_REF], true)) {
                continue;
            }

            $key = SettlementTotals::scope($row) ?? 'row:'.$index;
            $scopes[$row['counterparty']][$key] ??= [
                'organization' => $row['organization'],
                'contract' => $row['contract'],
                'scope' => $row['scope'],
                'debt' => 0,
                'advance' => 0,
            ];
            $scopes[$row['counterparty']][$key]['debt'] += (int) round($row['debt'] * 100);
            $scopes[$row['counterparty']][$key]['advance'] += (int) round($row['advance'] * 100);
        }

        return $scopes;
    }

    public static function documentIndex(array $documents): array
    {
        $index = [];
        foreach ($documents as $document) {
            $index[$document['counterparty']][$document['scope']][] = $document;
        }

        return $index;
    }

    public static function scopeDocuments(array $scope, string $key, string $counterparty, array $index): ?array
    {
        $own = $index[$counterparty][$key] ?? [];

        return $own !== [] && array_sum(array_column($own, 'cents')) === $scope['debt'] ? $own : null;
    }

    public static function candidates(array $rows, array $documents): array
    {
        $index = self::documentIndex($documents);
        $candidates = [];
        foreach (self::scopes($rows) as $counterparty => $scopes) {
            foreach ($scopes as $key => $scope) {
                $confirmed = $scope['advance'] === 0 ? self::scopeDocuments($scope, $key, $counterparty, $index) : null;
                array_push($candidates, ...($confirmed ?? []));
            }
        }

        return $candidates;
    }

    public static function split(array $rows, array $documents, array $headers, string $asOf): array
    {
        $index = self::documentIndex($documents);
        $terms = [];
        foreach (self::scopes($rows) as $counterparty => $scopes) {
            $terms[$counterparty] = array_fill_keys(self::BUCKETS, 0);
            foreach ($scopes as $key => $scope) {
                $confirmed = $scope['advance'] === 0 ? self::scopeDocuments($scope, $key, $counterparty, $index) : null;
                if ($confirmed === null) {
                    $terms[$counterparty]['unconfirmed'] += max(0, $scope['debt'] - $scope['advance']);

                    continue;
                }

                foreach ($confirmed as $document) {
                    $dueDate = $headers[$document['entity'].':'.$document['reference']]['due_date'] ?? null;
                    $terms[$counterparty][self::bucket($dueDate, $asOf)] += $document['cents'];
                }
            }
        }

        return $terms;
    }

    public static function bucket(?string $dueDate, string $asOf): string
    {
        return match (true) {
            $dueDate === null => 'unconfirmed',
            $dueDate < $asOf => 'overdue',
            $dueDate === $asOf => 'today',
            default => 'future',
        };
    }
}
