<?php

namespace App\Http\Resources;

use App\Models\DocumentWriteAttempt;
use App\Services\Documents\Kinds\DocumentKind;
use App\Services\Documents\Kinds\DocumentKinds;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;

class DocumentDraftResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $attempt = $this->writeAttempt;
        $writeStatus = $attempt?->currentStatus();
        $canReconcile = $writeStatus === DocumentWriteAttempt::UNKNOWN
            && Gate::forUser($request->user())->allows('reconcile', $this->resource);

        return [
            'id' => $this->id,
            'integration_id' => $this->integration_id,
            'file_name' => $this->file_name,
            'can_remove' => Gate::forUser($request->user())->allows('delete', $this->resource),
            'profile' => $this->profile,
            'status' => $this->status,
            'processing_status' => $this->processing_status,
            'processing_error' => $this->processing_error,
            'ready' => $this->isProcessed() && ! $this->isWritten() && ! $this->hasErrors() && ! $attempt?->blocksChanges(),
            'write_status' => $writeStatus ?? ($this->isWritten() ? DocumentWriteAttempt::WRITTEN : null),
            'write_attempt' => $attempt === null ? null : [
                'id' => $attempt->id,
                'operation' => $attempt->operation,
                'message' => $attempt->message ?? ($writeStatus === DocumentWriteAttempt::UNKNOWN ? DocumentWriteAttempt::UNKNOWN_MESSAGE : null),
                'can_reconcile' => $canReconcile,
            ],
            'kind' => DocumentKinds::find((string) ($this->data['type'] ?? ''), $this->profile)->toArray(),
            'kinds' => array_map(fn (DocumentKind $kind): array => $kind->toArray(), array_values(DocumentKinds::all($this->profile))),
            'data' => $this->isProcessed() && $this->data !== null ? Arr::except($this->data, ['cash_connection']) : null,
            'issues' => $this->issues,
            'onec_number' => $this->onec_number,
            'written_at' => $this->written_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
