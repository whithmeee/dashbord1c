<?php

namespace App\Services\Receivables;

use App\Exceptions\OneCException;
use App\Exceptions\OneCRejectedException;
use App\Models\Integration;
use App\Services\OneCClient;
use App\Services\OneCConfiguration;
use App\Services\OneCCounterpartyReference;
use App\Services\OneCSchemaIndex;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

class ReceivablesInspector
{
    public function __construct(
        private readonly OneCSchemaIndex $schemaIndex,
        private readonly ReceivablesRules $rules,
        private readonly UnfCustomerSettlements $settlements,
        private readonly ReceivablesDocuments $documents,
        private readonly ReceivablesCounterpartyNames $names,
        private readonly ReceivablesAging $aging,
        private readonly ReceivablesAgingPresenter $agingPresenter,
        private readonly ReceivablesBreakdown $breakdown,
    ) {}

    public function inspect(Integration $integration, CarbonImmutable $month): array
    {
        $client = new OneCClient($integration);
        $schema = $this->schemaIndex->load($client);
        $isUnf = OneCConfiguration::detect($schema) === OneCConfiguration::Unf;
        $net = null;
        $activity = [];
        if ($isUnf) {
            $totals = $this->settlements->forMonth($client, $schema, $month);
            $shipped = $totals['increases'];
            $paid = $totals['decreases'];
            $net = $totals['net_balances'];
            $positions = $this->rules->analyze($shipped, $paid, $totals['balances']);
        } else {
            $activity = [
                'shipped' => $this->monthDocuments($client, $schema, ReceivablesDocuments::SHIPMENTS, $month),
                'paid' => $this->monthDocuments($client, $schema, ReceivablesDocuments::PAYMENTS, $month, true),
            ];
            $shipped = $this->rules->sumByCounterparty($activity['shipped']);
            $paid = $this->rules->sumByCounterparty($activity['paid']);
            $positions = $this->rules->analyze($shipped, $paid);
        }
        $aging = $this->agingOf($client, $schema, $isUnf, $month);
        $overdue = $aging['positions'] ?? [];
        $names = $this->names->load($client, $schema, [...array_column($positions, 'key'), ...array_column($overdue, 'key')]);
        $issues = [...$this->issues($positions, $names), ...$this->agingPresenter->issues($overdue, $names)];

        return [
            'integration_id' => $integration->id,
            'month' => $month->format('Y-m'),
            'generated_at' => now()->toIso8601String(),
            'shipped' => round(array_sum($shipped), 2),
            'paid' => round(array_sum($paid), 2),
            'outstanding' => round(array_sum(array_column($positions, 'outstanding')), 2),
            'debtors_total' => count(array_filter($positions, fn (array $position): bool => $position['outstanding'] > 0)),
            'counterparties_total' => count($positions),
            'aging' => $aging === null ? null : $this->agingPresenter->summary($aging),
            'checks' => $this->checks($issues, $isUnf),
            'issues' => $issues,
            'debt' => $this->breakdown->snapshot($positions, $names, $net, $activity),
            'debtors' => $this->agingPresenter->debtors($overdue, $names),
        ] + ($isUnf ? ['basis' => 'settlements'] : []);
    }

    public function automationAging(Integration $integration, CarbonImmutable $month): array
    {
        $client = new OneCClient($integration);
        $schema = $this->schemaIndex->load($client);
        $configuration = OneCConfiguration::detect($schema);
        if ($configuration === null || ($configuration === OneCConfiguration::Accounting && ! $this->hasAgingDocuments($schema))) {
            throw new OneCRejectedException('Для этой базы недоступен расчёт возраста долга.');
        }

        $aging = $this->aging->forMonth($client, $schema, $configuration === OneCConfiguration::Unf, $month, limit: null);
        $positions = $aging['positions'];
        $names = $this->names->load($client, $schema, array_column($positions, 'key'));

        return [
            'complete' => $aging['complete'],
            'issues' => $this->agingPresenter->issues($positions, $names),
        ];
    }

    public function automationUnpaid(Integration $integration, CarbonImmutable $today, float $minimum): array
    {
        $client = new OneCClient($integration);
        $schema = $this->schemaIndex->load($client);
        $configuration = OneCConfiguration::detect($schema);
        $month = $today->startOfMonth();
        $complete = $configuration === OneCConfiguration::Unf;

        if ($complete) {
            $totals = $this->settlements->forMonth($client, $schema, $month, $today);
            $balances = $totals['balances'];
            $paid = $totals['decreases'];
        } elseif ($configuration === OneCConfiguration::Accounting && $this->hasAgingDocuments($schema)) {
            $aging = $this->aging->forMonth($client, $schema, false, $month, limit: null);
            $balances = array_column($aging['positions'], 'total', 'key');
            $paid = $this->rules->sumByCounterparty($this->documents->read(
                $client, $schema, ReceivablesDocuments::PAYMENTS, $month, $today->addDay()->startOfDay(), true,
            ));
        } else {
            throw new OneCRejectedException('Для этой базы недоступна проверка погашений.');
        }

        $matches = array_filter($balances, fn (float $balance, string $key): bool => round($balance, 2) > $minimum && round($paid[$key] ?? 0, 2) === 0.0, ARRAY_FILTER_USE_BOTH);
        arsort($matches);
        $keys = array_keys($matches);
        $names = $this->names->load($client, $schema, $keys);

        return [
            'complete' => $complete,
            'items' => array_map(fn (string $key): array => [
                'key' => $key,
                'name' => $names[$key] ?? 'Контрагент без названия',
                'amount' => $matches[$key],
            ], $keys),
        ];
    }

    private function hasAgingDocuments(array $schema): bool
    {
        $usable = static function (string $entity) use ($schema): bool {
            $fields = $schema[$entity] ?? [];

            return isset($fields['Date'], $fields['СуммаДокумента']) && OneCCounterpartyReference::fields($fields) !== [];
        };

        return $usable(OneCConfiguration::ACCOUNTING_SALE)
            && array_filter(ReceivablesDocuments::PAYMENTS, $usable) !== [];
    }

    private function agingOf(OneCClient $client, array $schema, bool $settlements, CarbonImmutable $month): ?array
    {
        try {
            return $this->aging->forMonth($client, $schema, $settlements, $month);
        } catch (OneCException $exception) {
            Log::warning('receivables.aging_failed', ['message' => $exception->getMessage()]);

            return null;
        }
    }

    private function monthDocuments(OneCClient $client, array $schema, array $entities, CarbonImmutable $month, bool $customerPaymentsOnly = false): array
    {
        return $this->documents->read($client, $schema, $entities, $month->startOfMonth(), $month->startOfMonth()->addMonth(), $customerPaymentsOnly, withDetails: true);
    }

    private function issues(array $positions, array $names): array
    {
        $issues = [];

        foreach ($positions as $position) {
            if ($position['check'] === null) {
                continue;
            }

            $issues[] = [
                'check' => $position['check'],
                'counterparty_key' => $position['key'],
                'counterparty' => $names[$position['key']] ?? 'Контрагент без названия',
                'shipped' => $position['shipped'],
                'paid' => $position['paid'],
                'outstanding' => $position['outstanding'],
                'message' => $position['message'],
            ];
        }

        usort($issues, fn (array $left, array $right): int => $right['outstanding'] <=> $left['outstanding']);

        return $issues;
    }

    private function checks(array $issues, bool $settlements): array
    {
        $counts = array_count_values(array_column($issues, 'check'));
        $checks = [];

        foreach ($this->rules->checks($settlements) as $key => $check) {
            $count = $counts[$key] ?? 0;
            $checks[] = [
                'key' => $key,
                'label' => $check['label'],
                'count' => $count,
                'status' => $count === 0 ? 'ok' : $check['severity'],
            ];
        }

        return $checks;
    }
}
