<?php

namespace App\Services\Automation;

use App\Models\AutomationRule;
use App\Models\DocumentDraft;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class DocumentReviewAutomation
{
    public function scan(AutomationRule $rule): array
    {
        $cutoff = AutomationBusinessDays::reviewCutoff(CarbonImmutable::now($rule->timezone))
            ->setTimezone(config('app.timezone'));
        $documents = DocumentDraft::query()->where('integration_id', $rule->integration_id)
            ->where('status', DocumentDraft::STATUS_DRAFT)
            ->where(function (Builder $query) use ($cutoff): void {
                $query->whereNotNull('write_failed_at')
                    ->orWhere(function (Builder $review) use ($cutoff): void {
                        $review->where(fn (Builder $status) => $status->whereNull('processing_status')
                            ->orWhere('processing_status', DocumentDraft::PROCESSING_COMPLETED))
                            ->whereRaw('COALESCE(review_started_at, created_at) < ?', [$cutoff]);
                    });
            })
            ->orderBy('id')->get(['id', 'file_name', 'write_failed_at']);

        return [
            'complete' => true,
            'matches' => $documents->map(fn (DocumentDraft $draft): array => [
                'counterparty_key' => (string) $draft->id,
                'counterparty' => $draft->file_name,
                'details' => $draft->write_failed_at === null
                    ? 'Документ ждёт проверки больше рабочего дня.'
                    : 'При записи документа в 1С возникла ошибка.',
                'age' => 0,
                'amount' => 0,
                'open_url' => null,
                'related_links' => [[
                    'label' => 'Открыть документ',
                    'url' => '/?section=documents&integration_id='.$rule->integration_id.'&document_id='.$draft->id,
                ]],
            ])->all(),
        ];
    }
}
