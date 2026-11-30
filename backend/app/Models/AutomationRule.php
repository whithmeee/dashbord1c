<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['integration_id', 'employee_id', 'assign_to_owner', 'kind', 'minimum_amount', 'age', 'time', 'timezone', 'weekdays'])]
class AutomationRule extends Model
{
    public const RECEIVABLES = 'receivables';

    public const DATA_QUALITY = 'data_quality';

    public const KINDS = [self::RECEIVABLES, self::DATA_QUALITY];

    protected function casts(): array
    {
        return [
            'minimum_amount' => 'float',
            'age' => 'integer',
            'weekdays' => 'boolean',
            'assign_to_owner' => 'boolean',
            'previewed_at' => 'immutable_datetime',
            'next_run_at' => 'immutable_datetime',
        ];
    }

    public function integration(): BelongsTo
    {
        return $this->belongsTo(Integration::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function eligible(): bool
    {
        $integration = $this->integration;
        $company = $integration->company;

        return $integration->is_active
            && $company->hasVerifiedEmail()
            && $company->isSubscriptionActive()
            && ($this->assign_to_owner || ($this->employee?->company_id === $company->id
                && $this->employee->hasSection('automation')));
    }

    public function nextAfter(CarbonImmutable $instant): CarbonImmutable
    {
        $local = $instant->setTimezone($this->timezone);
        [$hour, $minute] = explode(':', $this->time);
        $next = $local->startOfDay()->setTime((int) $hour, (int) $minute);

        if ($next->lte($local)) {
            $next = $local->addDay()->startOfDay()->setTime((int) $hour, (int) $minute);
        }

        while ($this->weekdays && $next->isWeekend()) {
            $next = $next->addDay()->startOfDay()->setTime((int) $hour, (int) $minute);
        }

        return $next->setTimezone(config('app.timezone'));
    }
}
