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

    private function dispatchRule(int $id, CarbonImmutable $now): void
    {
        DB::transaction(function () use ($id, $now): void {
            $rule = AutomationRule::query()->lockForUpdate()->find($id);
            if ($rule?->next_run_at === null || $rule->next_run_at->gt($now)) {
                return;
            }

            $run = AutomationRun::query()->create([
                'automation_rule_id' => $rule->id,
                'scheduled_at' => $rule->next_run_at,
                'status' => 'queued',
            ]);
            $rule->next_run_at = $rule->nextAfter($now);
            $rule->save();

            RunAutomation::dispatch($run->id)->onConnection('database')->onQueue('automations')->beforeCommit();
        });
    }
}
