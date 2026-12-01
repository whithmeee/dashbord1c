<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['integration_id', 'employee_id', 'assign_to_owner', 'kind', 'minimum_amount', 'age', 'order_status_key', 'order_status_name', 'waiting_days', 'order_assignees', 'closing_day', 'time', 'timezone', 'weekdays'])]
class AutomationRule extends Model
{
    public const RECEIVABLES = 'receivables';

    public const DATA_QUALITY = 'data_quality';

    public const DUPLICATE_COUNTERPARTIES = 'data_quality_duplicates';

    public const UNPAID = 'receivables_unpaid';

    public const UNF_ORDERS = 'unf_orders';

    public const DOCUMENTS = 'documents';

    public const DUPLICATE_DOCUMENTS = 'documents_duplicates';

    public const MONTH_CLOSE = 'month_close';

    public const SECTIONS = [self::RECEIVABLES, self::DATA_QUALITY, self::UNF_ORDERS, self::DOCUMENTS, self::MONTH_CLOSE];

    public const KINDS = [...self::SECTIONS, self::UNPAID, self::DUPLICATE_COUNTERPARTIES, self::DUPLICATE_DOCUMENTS];

    public static function kindsIn(string $section): array
    {
        return match ($section) {
            self::RECEIVABLES => [self::RECEIVABLES, self::UNPAID],
            self::DATA_QUALITY => [self::DATA_QUALITY, self::DUPLICATE_COUNTERPARTIES],
            self::DOCUMENTS => [self::DOCUMENTS, self::DUPLICATE_DOCUMENTS],
            default => [$section],
        };
    }

    public static function canAssign(string $kind, Employee $employee): bool
    {
        $source = match ($kind) {
            self::DOCUMENTS, self::DUPLICATE_DOCUMENTS => 'documents',
            self::MONTH_CLOSE => 'month_close',
            default => 'automation',
        };

        return $employee->hasSection('automation') && $employee->hasSection($source);
    }

    protected function casts(): array
    {
        return [
            'minimum_amount' => 'float',
            'age' => 'integer',
            'waiting_days' => 'integer',
            'closing_day' => 'integer',
            'order_assignees' => 'array',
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
                && self::canAssign($this->kind, $this->employee)));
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
