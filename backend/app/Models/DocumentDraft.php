<?php

namespace App\Models;

use App\Exceptions\DocumentException;
use Database\Factories\DocumentDraftFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class DocumentDraft extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_WRITTEN = 'written';

    public const PROCESSING_QUEUED = 'queued';

    public const PROCESSING_RUNNING = 'processing';

    public const PROCESSING_WAITING = 'retry_wait';

    public const PROCESSING_COMPLETED = 'completed';

    public const PROCESSING_FAILED = 'failed';

    /** @use HasFactory<DocumentDraftFactory> */
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'extracted_data' => 'array',
            'issues' => 'array',
            'written_at' => 'datetime',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function author(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<Integration, $this>
     */
    public function integration(): BelongsTo
    {
        return $this->belongsTo(Integration::class);
    }

    public function isProcessed(): bool
    {
        return $this->processing_status === null || $this->processing_status === self::PROCESSING_COMPLETED;
    }

    public function isProcessing(): bool
    {
        return in_array($this->processing_status, [self::PROCESSING_QUEUED, self::PROCESSING_RUNNING, self::PROCESSING_WAITING], true);
    }

    public function isWritten(): bool
    {
        return $this->status === self::STATUS_WRITTEN;
    }

    public function assertEditable(): void
    {
        if (! $this->isProcessed()) {
            throw new DocumentException('Документ ещё не готов к редактированию и записи.');
        }

        if ($this->isWritten()) {
            throw new DocumentException('Документ уже записан в 1С.');
        }
    }

    public function hasErrors(): bool
    {
        return collect($this->issues)->contains(fn (array $issue): bool => $issue['level'] === 'error');
    }
}
