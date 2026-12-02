<?php

namespace App\Services\Documents;

use App\Exceptions\DocumentException;
use App\Exceptions\OneCException;
use App\Models\DocumentDraft;
use App\Models\DocumentWriteAttempt as Attempt;
use App\Models\Integration;
use App\Services\OneCClient;
use App\Services\OneCDocumentLink;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class DocumentWriteReview
{
    public function __construct(private readonly OneCDocumentLink $links) {}

    public function resolve(DocumentDraft $draft, int $attemptId, string $outcome, ?string $recordLink, int $reviewer, string $reviewerType): DocumentDraft
    {
        $attempt = $this->pendingReview($draft, $attemptId);
        $integration = $this->originalConnection($draft, $attempt);
        if (($outcome === 'catalog_checked') !== ($attempt->operation !== Attempt::DOCUMENT)) {
            throw new DocumentException('Выберите результат сверки для этой операции.');
        }

        $confirmation = $outcome === 'found' ? $this->confirmation($attempt, $integration, $recordLink) : null;

        return DB::transaction(function () use ($draft, $attemptId, $confirmation, $outcome, $reviewer, $reviewerType): DocumentDraft {
            $locked = DocumentDraft::query()->lockForUpdate()->findOrFail($draft->id);
            Gate::authorize('reconcile', $locked);
            $attempt = $this->pendingReview($locked, $attemptId);
            $this->originalConnection($locked, $attempt);

            $attempt->update([
                'status' => $confirmation !== null || $outcome === 'catalog_checked' ? Attempt::WRITTEN : Attempt::REJECTED,
                'message' => null,
                'reviewed_at' => now(),
                'reviewed_by' => $reviewer,
                'reviewer_type' => $reviewerType,
            ]);
            $locked->update($confirmation !== null ? $locked->attributesForWrittenDocument($confirmation) : ['write_failed_at' => null]);

            return $locked;
        });
    }

    private function pendingReview(DocumentDraft $draft, int $attemptId): Attempt
    {
        $attempt = $draft->writeAttempt;
        if ($attempt === null || $attempt->id !== $attemptId || $attempt->currentStatus() !== Attempt::UNKNOWN || $draft->isWritten()) {
            throw new DocumentException('Результат этой попытки уже изменился. Обновите черновик.');
        }

        return $attempt;
    }

    private function originalConnection(DocumentDraft $draft, Attempt $attempt): Integration
    {
        $integration = DocumentWriteConnection::active($draft);
        if (DocumentWriteConnection::baseFingerprint($integration) !== $attempt->base_fingerprint) {
            throw new DocumentException('Адрес базы 1С изменился. Сверьте результат в исходной базе и восстановите её адрес в подключении.');
        }

        return $integration;
    }

    private function confirmation(Attempt $attempt, Integration $integration, ?string $recordLink): array
    {
        $reference = $attempt->entity === null ? null : $this->links->documentReference($recordLink ?? '', $attempt->entity);
        if (! str_starts_with($attempt->entity ?? '', 'Document_') || ! Attempt::validReference($reference)) {
            throw new DocumentException('Вставьте навигационную ссылку или GUID найденного документа 1С.');
        }

        try {
            $record = (new OneCClient($integration))->fetchOne($attempt->entity, [
                '$filter' => "Ref_Key eq guid'{$reference}' and DeletionMark eq false",
                '$select' => 'Ref_Key,Number',
            ]);
        } catch (OneCException $error) {
            throw new DocumentException('Не удалось проверить документ в 1С. Повторите сверку позже.', 0, $error);
        }

        if (! is_string($record['Ref_Key'] ?? null) || strcasecmp($record['Ref_Key'], $reference) !== 0) {
            throw new DocumentException('Документ этого вида с указанным идентификатором в 1С не найден.');
        }

        return $record;
    }
}
