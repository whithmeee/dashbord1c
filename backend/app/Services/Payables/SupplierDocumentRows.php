<?php

namespace App\Services\Payables;

use App\Services\SettlementTotals;
use Illuminate\Support\Str;

final class SupplierDocumentRows
{
    /**
     * @return list<array{counterparty: string, scope: string, entity: string, reference: string, cents: int}>
     */
    public static function fromBalances(array $balances): array
    {
        $documents = [];
        foreach ($balances as $row) {
            $scope = SettlementTotals::scope($row);
            $type = $row['document_type'] ?? '';
            $reference = $row['document'] ?? '';
            if ($scope === null || $row['debt'] <= 0 || ! Str::isUuid($reference)
                || ! is_string($type) || ! preg_match('/^StandardODATA\.(Document_[\p{L}\d_]+)$/u', $type, $match)) {
                continue;
            }

            $key = implode('|', [$row['counterparty'], $scope, $match[1], $reference]);
            $documents[$key] ??= [
                'counterparty' => $row['counterparty'],
                'scope' => $scope,
                'entity' => $match[1],
                'reference' => $reference,
                'cents' => 0,
            ];
            $documents[$key]['cents'] += (int) round($row['debt'] * 100);
        }

        return array_values($documents);
    }
}
