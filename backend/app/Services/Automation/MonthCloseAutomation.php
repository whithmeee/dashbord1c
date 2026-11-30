<?php

namespace App\Services\Automation;

use App\Models\AutomationRule;
use App\Models\AutomationTask;
use App\Services\MonthClose\MonthCloseService;
use Carbon\CarbonImmutable;

class MonthCloseAutomation
{
    public function __construct(private readonly MonthCloseService $closing) {}

    public function scan(AutomationRule $rule, bool $preview = false): array
    {
        $today = CarbonImmutable::today($rule->timezone);
        $windows = $this->windows($rule, $today);
        $months = AutomationTask::query()->where('automation_rule_id', $rule->id)
            ->where('matching', true)->pluck('counterparty_key')->all();
        foreach ($windows as $month => $window) {
            if ($today->betweenIncluded($window['start'], $window['deadline'])) {
                $months[] = $month;
            }
        }

        $upcoming = collect($windows)->first(fn (array $window) => $window['deadline']->gte($today));
        if ($preview && $upcoming !== null) {
            $months[] = $upcoming['month'];
        }

        $months = array_values(array_unique($months));
        $matches = [];
        foreach ($months as $month) {
            $checks = $this->closing->summary($rule->integration, $month, true)['checks'];
            $critical = array_filter($checks, fn (array $check): bool => $check['status'] === 'critical');
            if ($critical !== []) {
                $matches[] = $this->task($rule, $month, $critical);
            }
        }

        return [
            'complete' => true,
            'matches' => $matches,
            'checked_keys' => $months,
        ] + ($preview && $upcoming !== null ? [
            'starts_on' => $upcoming['start']->toDateString(),
            'closing_on' => $upcoming['deadline']->toDateString(),
        ] : []);
    }

    private function windows(AutomationRule $rule, CarbonImmutable $today): array
    {
        $current = $today->startOfMonth();
        $windows = [];
        foreach ([$current, $current->addMonth()] as $closeMonth) {
            $deadline = $closeMonth->day(min($rule->closing_day, $closeMonth->daysInMonth));
            $month = $closeMonth->subMonth()->format('Y-m');
            $windows[$month] = [
                'month' => $month,
                'start' => AutomationBusinessDays::before($deadline, 2),
                'deadline' => $deadline,
            ];
        }

        return $windows;
    }

    private function task(AutomationRule $rule, string $month, array $checks): array
    {
        $links = [];
        foreach ($checks as $check) {
            $links[] = [
                'label' => $check['label'].' · '.$check['count'],
                'url' => '/?'.http_build_query([
                    'section' => 'month-close', 'integration_id' => $rule->integration_id,
                    'month' => $month, 'check' => $check['key'],
                ]),
            ];
        }

        return [
            'counterparty_key' => $month,
            'counterparty' => 'Закрытие месяца '.$month,
            'details' => 'Остались критичные пункты.',
            'age' => 0,
            'amount' => 0,
            'open_url' => null,
            'related_links' => $links,
        ];
    }
}
