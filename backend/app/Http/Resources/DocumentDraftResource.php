<?php

namespace App\Http\Resources;

use App\Models\DocumentDraft;
use App\Services\Documents\Kinds\DocumentKind;
use App\Services\Documents\Kinds\DocumentKinds;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin DocumentDraft
 */
class DocumentDraftResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'integration_id' => $this->integration_id,
            'file_name' => $this->file_name,
            'profile' => $this->profile,
            'status' => $this->status,
            'ready' => ! $this->isWritten() && ! $this->hasErrors(),
            'kind' => DocumentKinds::find((string) ($this->data['type'] ?? ''))->toArray(),
            'kinds' => array_map(fn (DocumentKind $kind): array => $kind->toArray(), array_values(DocumentKinds::all())),
            'data' => $this->data,
            'issues' => $this->issues,
            'onec_number' => $this->onec_number,
            'written_at' => $this->written_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
