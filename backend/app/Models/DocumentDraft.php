<?php

namespace App\Models;

use App\Exceptions\DocumentException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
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

    public function author(): MorphTo
    {
        return $this->morphTo();
    }

    public function integration(): BelongsTo
    {
        return $this->belongsTo(Integration::class);
    }

    public function writeAttempt(): HasOne
    {
        return $this->hasOne(DocumentWriteAttempt::class)->latestOfMany();
    }

    public function assertNoUnresolvedWrite(): void
    {
        if ($this->writeAttempt?->blocksChanges()) {
            throw new DocumentException('Дождитесь результата записи в 1С или завершите её сверку.');
        }
    }

    public function attributesForWrittenDocument(array $confirmation): array
    {
        return [
            'status' => self::STATUS_WRITTEN,
            'onec_ref_key' => $confirmation['Ref_Key'],
            'onec_number' => isset($confirmation['Number']) && is_scalar($confirmation['Number']) ? (string) $confirmation['Number'] : null,
            'written_at' => now(),
            'write_failed_at' => null,
        ];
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
        $this->assertNoUnresolvedWrite();
    }

    public function hasErrors(): bool
    {
        return collect($this->issues)->contains(fn (array $issue): bool => $issue['level'] === 'error');
    }
}
