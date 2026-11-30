<?php

namespace App\Services\Automation;

use App\Models\AutomationRule;

class AutomationScan
{
    public function __construct(
        private readonly ReceivablesAutomation $receivables,
        private readonly DataQualityAutomation $dataQuality,
    ) {}

    public function scan(AutomationRule $rule): array
    {
        return match ($rule->kind) {
            AutomationRule::RECEIVABLES => $this->receivables->scan($rule),
            AutomationRule::DATA_QUALITY => $this->dataQuality->scan($rule),
        };
    }
}
