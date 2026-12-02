<?php

namespace App\Services\Documents;

use App\Exceptions\DocumentException;
use App\Exceptions\OneCException;
use App\Exceptions\OneCRejectedException;
use App\Models\DocumentDraft;
use App\Models\DocumentWriteAttempt as Attempt;
use App\Models\Integration;
use App\Services\OneCClient;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Throwable;

final class DocumentWriteAttempts
{
    public function run(DocumentDraft $draft, string $operation, Closure $action): DocumentDraft
    {
        [$locked, $attempt, $integration] = DB::transaction(fn (): array => $this->claim($draft, $operation));
        if ($integration === null) {
            return $locked;
        }

        $client = new OneCClient($integration, fn (string $entity, Closure $send): array =>
            $this->send($locked, $attempt, $integration, $entity, $send));
        $error = null;
        try {
            $changes = $action($locked, $client);
            $status = Attempt::WRITTEN;
        } catch (Throwable $exception) {
            $changes = ['write_failed_at' => now()];
            $status = $attempt->in_flight || $attempt->confirmed_count > 0 ? Attempt::UNKNOWN : Attempt::REJECTED;
            $error = $exception;
        }

        $this->finish($locked, $attempt, $status, $changes, $error);
        if ($error !== null && $status === Attempt::REJECTED) {
            if ($error instanceof OneCException && ! $error instanceof OneCRejectedException
                && $error->odataEntity === null && in_array($error->getCode(), [401, 403, 405], true)) {
                throw new DocumentException($this->failureMessage($error));
            }
            throw $error;
        }
        if ($error !== null && ! ($error instanceof OneCException || $error instanceof DocumentException)) {
            report($error);
        }

        return $locked->refresh()->load('writeAttempt');
    }

    private function claim(DocumentDraft $draft, string $operation): array
    {
        $locked = DocumentDraft::query()->lockForUpdate()->findOrFail($draft->id);
        Gate::authorize('write', $locked);
        $previous = $locked->writeAttempt;
        if ($previous?->blocksChanges()) {
            if ($previous->status !== $previous->currentStatus()) {
                $previous->update(['status' => Attempt::UNKNOWN, 'message' => Attempt::UNKNOWN_MESSAGE]);
                $locked->update(['write_failed_at' => now()]);
            }

            return [$locked, $previous, null];
        }

        $locked->assertEditable();
        $integration = DocumentWriteConnection::active($locked);
        if ($operation === Attempt::DOCUMENT && $locked->hasErrors()) {
            throw new DocumentException('В документе есть ошибки: исправьте их и повторите проверку.');
        }

        $attempt = Attempt::query()->create([
            'document_draft_id' => $locked->id,
            'operation' => $operation,
            'status' => Attempt::SENDING,
            'base_fingerprint' => DocumentWriteConnection::baseFingerprint($integration),
            'expires_at' => $this->expiresAt(),
        ]);

        return [$locked, $attempt, $integration];
    }

    private function send(DocumentDraft $draft, Attempt $attempt, Integration $integration, string $entity, Closure $send): array
    {
        DB::transaction(function () use ($draft, $attempt, $integration, $entity): void {
            $freshDraft = DocumentDraft::query()->lockForUpdate()->findOrFail($draft->id);
            $freshAttempt = $freshDraft->writeAttempt;
            if ($freshAttempt?->id !== $attempt->id || $freshAttempt->currentStatus() !== Attempt::SENDING) {
                throw new DocumentException('Попытка записи завершилась. Сверьте результат в 1С.');
            }

            Gate::authorize('write', $freshDraft);
            $current = DocumentWriteConnection::active($freshDraft);
            if ($current->onecCacheKey('write') !== $integration->onecCacheKey('write')) {
                throw new DocumentException('Подключение к 1С изменилось. Повторите запись после проверки черновика.');
            }

            $attempt->update(['entity' => $entity, 'in_flight' => true, 'expires_at' => $this->expiresAt()]);
        });

        try {
            $result = $send();
        } catch (OneCException $error) {
            if (in_array($error->getCode(), [400, 401, 403, 405, 422], true)) {
                $attempt->update(['in_flight' => false]);
            }
            throw $error;
        }

        if (! Attempt::validReference($result['Ref_Key'] ?? null)) {
            throw new DocumentException(Attempt::UNKNOWN_MESSAGE);
        }

        $attempt->update(['in_flight' => false, 'confirmed_count' => $attempt->confirmed_count + 1]);

        return $result;
    }

    private function finish(DocumentDraft $draft, Attempt $attempt, string $status, array $changes, ?Throwable $error): void
    {
        DB::transaction(function () use ($draft, $attempt, $status, $changes, $error): void {
            $locked = DocumentDraft::query()->lockForUpdate()->findOrFail($draft->id);
            $current = $locked->writeAttempt;
            if ($current?->id !== $attempt->id || $current->reviewed_at !== null) {
                return;
            }

            $message = match ($status) {
                Attempt::UNKNOWN => $error instanceof OneCException && $error->getPrevious() instanceof ConnectionException
                    ? Attempt::CONNECTION_MESSAGE : Attempt::UNKNOWN_MESSAGE,
                Attempt::REJECTED => $this->failureMessage($error),
                default => null,
            };
            $current->update(['status' => $status, 'message' => $message]);
            $locked->update($changes);
        });
    }

    private function failureMessage(?Throwable $error): string
    {
        if ($error instanceof OneCException && in_array($error->getCode(), [401, 403, 405], true) && $error->odataEntity === null) {
            return '1С отклонила запись. Проверьте права пользователя подключения.';
        }
        if ($error instanceof OneCException && $error->getPrevious() instanceof ConnectionException) {
            return 'Не удалось подключиться к 1С. Запись не отправлена.';
        }
        if ($error instanceof DocumentException) {
            return $error->getMessage();
        }

        return 'Запись в 1С не выполнена. Проверьте подключение и данные документа.';
    }

    private function expiresAt(): \Illuminate\Support\Carbon
    {
        return now()->addSeconds(max(300, (int) config('services.onec.timeout') + 120));
    }
}
