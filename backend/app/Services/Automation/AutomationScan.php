<?php

namespace App\Services\Automation;

use App\Models\AutomationRule;

class AutomationScan
{
    public function __construct(
        private readonly ReceivablesAutomation $receivables,
        private readonly DataQualityAutomation $dataQuality,
        private readonly UnpaidReceivablesAutomation $unpaid,
        private readonly UnfOrderAutomation $orders,
    ) {}

    public function scan(AutomationRule $rule): array
    {
        return match ($rule->kind) {
            AutomationRule::RECEIVABLES => $this->receivables->scan($rule),
            AutomationRule::DATA_QUALITY => $this->dataQuality->scan($rule),
            AutomationRule::UNPAID => $this->unpaid->scan($rule),
            AutomationRule::UNF_ORDERS => $this->orders->scan($rule),
        };
    }
}
