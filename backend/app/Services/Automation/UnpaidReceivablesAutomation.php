<?php

namespace App\Services\Automation;

use App\Models\AutomationRule;
use App\Services\OneCDocumentLink;
use App\Services\Receivables\ReceivablesInspector;
use Carbon\CarbonImmutable;

class UnpaidReceivablesAutomation
{
    public function __construct(
        private readonly ReceivablesInspector $inspector,
        private readonly OneCDocumentLink $links,
    ) {}

    public function scan(AutomationRule $rule): array
    {
        $integration = $rule->integration;
        $debts = $this->inspector->automationUnpaid($integration, CarbonImmutable::now($rule->timezone), $rule->minimum_amount);

        return [
            'complete' => $debts['complete'],
            'matches' => array_map(fn (array $debt): array => [
                'counterparty_key' => $debt['key'],
                'counterparty' => $debt['name'],
                'details' => 'Погашений с начала месяца нет. Долг '.number_format($debt['amount'], 2, ',', ' ').' ₽.',
                'amount' => $debt['amount'],
                'age' => 0,
                'open_url' => $this->links->counterparty($integration, $debt['key']),
            ], $debts['items']),
        ];
    }
}
