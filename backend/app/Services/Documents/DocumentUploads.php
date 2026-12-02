<?php

namespace App\Services\Documents;

use App\Exceptions\DocumentException;
use App\Jobs\ProcessDocument;
use App\Models\Company;
use App\Models\DocumentDraft;
use App\Models\Employee;
use App\Models\Integration;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class DocumentUploads
{
    public function receive(Company|Employee $author, Integration $integration, UploadedFile $file): DocumentDraft
    {
        $path = Storage::disk('local')->putFileAs('document-uploads', $file, (string) Str::uuid());
        if ($path === false) {
            throw new DocumentException('Не удалось сохранить файл документа.');
        }

        try {
            $draft = new DocumentDraft([
                'integration_id' => $integration->id,
                'profile' => 'accounting',
                'file_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                'status' => DocumentDraft::STATUS_DRAFT,
                'source_text' => '',
                'data' => [],
                'issues' => [],
                'upload_path' => $path,
            ]);
            $draft->author()->associate($author);
            $this->queue($draft);
        } catch (Throwable $error) {
            Storage::disk('local')->delete($path);
            throw $error;
        }

        return $this->dispatch($draft);
    }

    public function retry(DocumentDraft $draft): DocumentDraft
    {
        $queued = DB::transaction(function () use ($draft): DocumentDraft {
            $locked = DocumentDraft::query()->lockForUpdate()->findOrFail($draft->id);
            if ($locked->processing_status !== DocumentDraft::PROCESSING_FAILED) {
                throw new DocumentException('Повтор доступен после завершения обработки с ошибкой.');
            }

            $this->queue($locked);

            return $locked;
        });

        return $this->dispatch($queued);
    }

    public function delete(DocumentDraft $draft): void
    {
        $path = DB::transaction(function () use ($draft): ?string {
            $locked = DocumentDraft::query()->lockForUpdate()->findOrFail($draft->id);
            if ($locked->isProcessing()) {
                throw new DocumentException('Дождитесь завершения обработки документа.');
            }

            $locked->assertNoUnresolvedWrite();
            $path = $locked->upload_path;
            $locked->delete();

            return $path;
        });

        if ($path !== null) {
            Storage::disk('local')->delete($path);
        }
    }

    public function recover(): void
    {
        $cutoff = now()->subMinutes(10);
        DocumentDraft::query()
            ->whereIn('processing_status', [
                DocumentDraft::PROCESSING_QUEUED,
                DocumentDraft::PROCESSING_RUNNING,
                DocumentDraft::PROCESSING_WAITING,
            ])
            ->where('updated_at', '<', $cutoff)
            ->whereNotNull('processing_run')
            ->select(['id', 'processing_run'])
            ->eachById(function (DocumentDraft $draft) use ($cutoff): void {
                $claimed = DocumentDraft::query()
                    ->whereKey($draft->id)
                    ->where('processing_run', $draft->processing_run)
                    ->where('updated_at', '<', $cutoff)
                    ->update(['updated_at' => now()]);

                if ($claimed) {
                    try {
                        Bus::dispatch(new ProcessDocument($draft->id, $draft->processing_run));
                    } catch (Throwable $error) {
                        report($error);
                    }
                }
            });
    }

    private function queue(DocumentDraft $draft): void
    {
        $draft->fill([
            'processing_status' => DocumentDraft::PROCESSING_QUEUED,
            'processing_run' => (string) Str::uuid(),
            'processing_error' => null,
        ])->save();
    }

    private function dispatch(DocumentDraft $draft): DocumentDraft
    {
        try {
            Bus::dispatch(new ProcessDocument($draft->id, $draft->processing_run));
        } catch (Throwable $error) {
            DocumentDraft::query()
                ->whereKey($draft->id)
                ->where('processing_run', $draft->processing_run)
                ->where('processing_status', DocumentDraft::PROCESSING_QUEUED)
                ->update([
                    'processing_status' => DocumentDraft::PROCESSING_FAILED,
                    'processing_error' => 'Очередь недоступна. Повторите обработку документа.',
                ]);
            report($error);
        }

        return $draft->refresh();
    }
}
