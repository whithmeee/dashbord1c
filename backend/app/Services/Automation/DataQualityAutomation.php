<?php

namespace App\Services\Automation;

use App\Models\AutomationRule;
use App\Services\DataQualityInspector;
use App\Services\DataQualityIssue;
use App\Services\OneCDocumentLink;

class DataQualityAutomation
{
    public function __construct(
        private readonly DataQualityInspector $inspector,
        private readonly OneCDocumentLink $links,
    ) {}

    public function scan(AutomationRule $rule): array
    {
        $integration = $rule->integration;
        $issues = $this->inspector->invalidInnIssues($integration);

        return [
            'complete' => true,
            'matches' => array_map(fn (DataQualityIssue $issue): array => [
                'counterparty_key' => $issue->objectId,
                'counterparty' => $issue->title,
                'details' => $issue->message,
                'amount' => 0,
                'age' => 0,
                'open_url' => $this->links->counterparty($integration, $issue->objectId),
            ], $issues),
        ];
    }
}
