<?php

namespace App\Jobs;

use App\Models\DocumentDraft;
use App\Services\Documents\DocumentProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

class ProcessDocument implements ShouldQueue
{
    use Queueable;

    public int $tries = 0;

    public int $timeout = 300;

    public function __construct(public readonly int $documentId, public readonly string $runId)
    {
        $this->onConnection(config('queue.documents_connection') ?: config('queue.default'));
        $this->onQueue('documents');
    }

    public function handle(DocumentProcessing $processing): void
    {
        $draft = DocumentDraft::find($this->documentId);
        if ($draft === null || $draft->processing_run !== $this->runId || ! $draft->isProcessing()) {
            return;
        }

        $store = $this->connection === 'documents-redis' ? Cache::store('redis') : Cache::store();
        $lock = $store->lock("document-processing:integration:{$draft->integration_id}", $this->timeout + 15);
        if (! $lock->get()) {
            $this->release(random_int(5, 10));

            return;
        }

        try {
            $delay = $processing->run($this->documentId, $this->runId);
            if ($delay !== null) {
                $this->release($delay);
            }
        } finally {
            $lock->release();
        }
    }
}
