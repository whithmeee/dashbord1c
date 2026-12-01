<?php

namespace App\Services\Automation;

use App\Models\AutomationRule;
use App\Models\AutomationRun;
use App\Models\AutomationTask;
use Illuminate\Support\Facades\DB;

class AutomationRunner
{
    public function __construct(
        private readonly AutomationScan $scanner,
        private readonly UnfOrderObservations $observations,
    ) {}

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

        $scan = $this->scanner->scan($rule);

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

            if ($current->kind === AutomationRule::UNF_ORDERS) {
                $scan = $this->observations->record($current, $scan['matches']);
            }

            $closed = $scan['complete'] ? $this->clearMissingMatches($current, $scan) : 0;
            $created = $this->saveTasks($current, $scan['matches']);
            $run->update([
                'status' => 'succeeded',
                'matches' => count($scan['matches']),
                'created_tasks' => $created,
                'closed_tasks' => $closed,
                'waiting' => $scan['waiting'] ?? 0,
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

    private function clearMissingMatches(AutomationRule $rule, array $scan): int
    {
        $missing = AutomationTask::query()->where('automation_rule_id', $rule->id)->where('matching', true)
            ->whereNotIn('counterparty_key', array_column($scan['matches'], 'counterparty_key'));
        if (isset($scan['checked_keys'])) {
            $missing->whereIn('counterparty_key', $scan['checked_keys']);
        }

        $closed = $rule->kind !== AutomationRule::RECEIVABLES
            ? (clone $missing)->where('completed', false)->update(['completed' => true, 'matching' => false])
            : 0;
        $missing->update(['matching' => false]);

        return $closed;
    }

    private function saveTasks(AutomationRule $rule, array $matches): int
    {
        $created = 0;
        foreach ($matches as $match) {
            $task = AutomationTask::query()->lockForUpdate()->firstOrNew([
                'automation_rule_id' => $rule->id,
                'counterparty_key' => $match['counterparty_key'],
            ]);

            $documentIds = $match['document_ids'] ?? null;
            unset($match['document_ids']);

            if ($task->exists && $task->completed && $task->matching) {
                if ($documentIds === null || $task->documents()->sync($documentIds)['attached'] === []) {
                    continue;
                }

                $documentIds = null;
            }

            $created += (int) (! $task->exists || $task->completed);
            $task->completed = false;
            $task->matching = true;
            $task->fill($match)->save();
            if ($documentIds !== null) {
                $task->documents()->sync($documentIds);
            }
        }

        return $created;
    }
}
