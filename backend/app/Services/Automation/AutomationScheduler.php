<?php

namespace App\Services\Automation;

use App\Jobs\RunAutomation;
use App\Models\AutomationRule;
use App\Models\AutomationRun;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class AutomationScheduler
{
    public function dispatchDue(): void
    {
        $now = CarbonImmutable::now();
        AutomationRule::query()->where('next_run_at', '<=', $now)->chunkById(100, function ($rules) use ($now): void {
            foreach ($rules as $rule) {
                $this->dispatchRule($rule->id, $now);
            }
        });
    }

    public function dispatchNow(AutomationRule $rule): ?AutomationRun
    {
        return DB::transaction(function () use ($rule): ?AutomationRun {
            $current = AutomationRule::query()->lockForUpdate()->find($rule->id);
            if ($current?->next_run_at === null || ! $current->eligible()) {
                return null;
            }

            $pending = AutomationRun::query()->where('automation_rule_id', $current->id)
                ->where('status', 'queued')->where('scheduled_at', '>=', $current->previewed_at)
                ->latest('id')->first();
            $now = CarbonImmutable::now()->startOfSecond();

            return $pending ?? $this->enqueue($current, $now);
        });
    }

    private function dispatchRule(int $id, CarbonImmutable $now): void
    {
        DB::transaction(function () use ($id, $now): void {
            $rule = AutomationRule::query()->lockForUpdate()->find($id);
            if ($rule?->next_run_at === null || $rule->next_run_at->gt($now)) {
                return;
            }

            $this->enqueue($rule, $rule->next_run_at);
            $rule->next_run_at = $rule->nextAfter($now);
            $rule->save();
        });
    }

    private function enqueue(AutomationRule $rule, CarbonImmutable $slot): AutomationRun
    {
        $run = AutomationRun::query()->firstOrCreate([
            'automation_rule_id' => $rule->id,
            'scheduled_at' => $slot,
        ], ['status' => 'queued']);

        if ($run->wasRecentlyCreated) {
            RunAutomation::dispatch($run->id)->onConnection('database')->onQueue('automations')->beforeCommit();
        }

        return $run;
    }
}
