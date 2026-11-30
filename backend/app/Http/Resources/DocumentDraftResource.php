<?php

namespace App\Http\Resources;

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
        return [
            'id' => $this->id,
            'integration_id' => $this->integration_id,
            'file_name' => $this->file_name,
            'can_remove' => Gate::forUser($request->user())->allows('delete', $this->resource),
            'profile' => $this->profile,
            'status' => $this->status,
            'processing_status' => $this->processing_status,
            'processing_error' => $this->processing_error,
            'ready' => $this->isProcessed() && ! $this->isWritten() && ! $this->hasErrors(),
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
