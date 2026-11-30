<?php

namespace App\Services\Automation;

use App\Models\AutomationRule;
use App\Services\OneCDocumentLink;
use App\Services\Receivables\ReceivablesInspector;
use Carbon\CarbonImmutable;

class ReceivablesAutomation
{
    public function __construct(
        private readonly ReceivablesInspector $inspector,
        private readonly OneCDocumentLink $links,
    ) {}

    public function scan(AutomationRule $rule): array
    {
        $integration = $rule->integration;
        $aging = $this->inspector->automationAging($integration, CarbonImmutable::now($rule->timezone)->startOfMonth());
        $buckets = match ($rule->age) {
            30 => ['d31_60', 'd61_90', 'd90_plus'],
            60 => ['d61_90', 'd90_plus'],
            90 => ['d90_plus'],
        };

        $matches = [];
        foreach ($aging['issues'] as $issue) {
            $amount = round(array_sum(array_intersect_key($issue['buckets'], array_flip($buckets))), 2);
            if ($amount > $rule->minimum_amount) {
                $matches[] = [
                    'counterparty_key' => $issue['counterparty_key'],
                    'counterparty' => $issue['counterparty'],
                    'amount' => $amount,
                    'age' => $rule->age,
                    'open_url' => $this->links->counterparty($integration, $issue['counterparty_key']),
                ];
            }
        }

        usort($matches, fn (array $left, array $right): int => $right['amount'] <=> $left['amount']);

        return ['complete' => $aging['complete'], 'matches' => $matches];
    }
}
