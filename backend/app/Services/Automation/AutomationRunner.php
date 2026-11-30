<?php

namespace App\Services\Automation;

use App\Models\AutomationRule;
use App\Models\AutomationRun;
use App\Models\AutomationTask;
use Illuminate\Support\Facades\DB;

class AutomationRunner
{
    public function __construct(private readonly ReceivablesAutomation $receivables) {}

    public function run(int $runId): void
    {
        $run = AutomationRun::query()->find($runId);
        if ($run?->status !== 'queued') {
            return;
        }

        $rule = AutomationRule::query()->find($run->automation_rule_id);
        if (! $this->canRun($rule, $run)) {
            $this->skip($run);

            return;
        }

        $scan = match ($rule->kind) {
            AutomationRule::RECEIVABLES => $this->receivables->scan($rule),
        };

        DB::transaction(function () use ($runId, $rule, $scan): void {
            $current = AutomationRule::query()->lockForUpdate()->find($rule->id);
            $run = AutomationRun::query()->lockForUpdate()->find($runId);
            if ($run?->status !== 'queued') {
                return;
            }

            if (! $this->canRun($current, $run)) {
                $this->skip($run);

                return;
            }

            $created = $this->saveTasks($current, $scan);
            $run->update([
                'status' => 'succeeded',
                'matches' => count($scan['matches']),
                'created_tasks' => $created,
                'complete' => $scan['complete'],
            ]);
        });
    }

    private function canRun(?AutomationRule $rule, AutomationRun $run): bool
    {
        return $rule?->next_run_at !== null
            && $rule->previewed_at?->lte($run->scheduled_at)
            && $rule->eligible()
            && ! AutomationRun::query()->where('automation_rule_id', $rule->id)
                ->where('scheduled_at', '>', $run->scheduled_at)->where('status', 'succeeded')->exists();
    }

    private function skip(AutomationRun $run): void
    {
        AutomationRun::query()->whereKey($run->id)->where('status', 'queued')->update([
            'status' => 'skipped',
            'message' => 'Правило приостановлено, доступ изменился или уже выполнена более свежая проверка.',
        ]);
    }

    private function saveTasks(AutomationRule $rule, array $scan): int
    {
        if ($scan['complete']) {
            AutomationTask::query()->where('automation_rule_id', $rule->id)->where('matching', true)
                ->whereNotIn('counterparty_key', array_column($scan['matches'], 'counterparty_key'))
                ->update(['matching' => false]);
        }

        $created = 0;
        foreach ($scan['matches'] as $match) {
            $task = AutomationTask::query()->lockForUpdate()->firstOrNew([
                'automation_rule_id' => $rule->id,
                'counterparty_key' => $match['counterparty_key'],
            ]);

            if ($task->exists && $task->completed && $task->matching) {
                continue;
            }

            $created += (int) (! $task->exists || $task->completed);
            $task->completed = false;
            $task->matching = true;
            $task->fill($match)->save();
        }

        return $created;
    }
}
