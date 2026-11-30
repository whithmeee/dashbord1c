<?php

namespace App\Jobs;

use App\Models\AutomationRun;
use App\Services\Automation\AutomationRunner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class RunAutomation implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 300;

    public array $backoff = [60, 180];

    public function __construct(public readonly int $runId) {}

    public function handle(AutomationRunner $runner): void
    {
        $runner->run($this->runId);
    }

    public function failed(Throwable $exception): void
    {
        AutomationRun::query()->whereKey($this->runId)->where('status', 'queued')->update([
            'status' => 'failed',
            'message' => 'Не удалось проверить задолженность в 1С.',
        ]);
    }
}
