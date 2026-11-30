<?php

namespace App\Services\Documents;

use App\Exceptions\DeepSeekException;
use App\Exceptions\DocumentException;
use App\Exceptions\OneCException;
use App\Models\DocumentDraft;
use App\Services\Documents\Xml\XmlDocumentReader;
use Carbon\CarbonImmutable;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class DocumentProcessing
{
    private const BACKOFF = [1 => 15, 2 => 60];

    public function __construct(
        private readonly OcrClient $ocr,
        private readonly DocumentExtractor $extractor,
        private readonly DocumentDraftService $drafts,
    ) {}

    public function run(int $documentId, string $runId): ?int
    {
        $draft = DocumentDraft::find($documentId);
        if ($draft === null || $draft->processing_run !== $runId || ! $draft->isProcessing()) {
            return null;
        }

        $attempts = DB::table('document_processing_attempts')
            ->where('document_draft_id', $draft->id)
            ->where('run_id', $draft->processing_run);
        (clone $attempts)->whereNull('finished_at')->update(['outcome' => 'interrupted', 'finished_at' => now()]);
        $previous = (clone $attempts)->orderByDesc('number')->first();
        if ($previous?->retry_at !== null) {
            $remaining = CarbonImmutable::parse($previous->retry_at)->timestamp - now()->timestamp;
            if ($remaining > 0) {
                return $remaining;
            }
        }

        $number = ($previous?->number ?? 0) + 1;
        if ($number > count(self::BACKOFF) + 1) {
            $draft->update([
                'processing_status' => DocumentDraft::PROCESSING_FAILED,
                'processing_error' => 'Обработка прервана. Попробуйте запустить её снова.',
            ]);

            return null;
        }

        $draft->update([
            'processing_status' => DocumentDraft::PROCESSING_RUNNING,
            'processing_error' => null,
            'updated_at' => now(),
        ]);
        $stage = 'matching';
        $attempt = DB::table('document_processing_attempts')->insertGetId([
            'document_draft_id' => $draft->id,
            'run_id' => $draft->processing_run,
            'number' => $number,
            'stage' => $stage,
            'started_at' => now(),
        ]);

        try {
            if (! $draft->integration->is_active) {
                throw new DocumentException('Подключение к базе 1С отключено.');
            }

            $xml = XmlDocumentReader::isXml($draft->file_name);
            if (! $xml) {
                $draft->profile = $this->drafts->detectProfile($draft);
            }
            if ($draft->extracted_data === null) {
                $stage = 'recognition';
                $this->recordStage($attempt, $stage);
                $this->recognize($draft);
                $stage = 'matching';
                $this->recordStage($attempt, $stage);
            }
            if ($xml) {
                $draft->profile = $this->drafts->detectProfile($draft);
            }

            $attributes = $this->drafts->prepare($draft, $draft->extracted_data);
            $this->finish($draft, $attempt, $attributes + [
                'processing_status' => DocumentDraft::PROCESSING_COMPLETED,
                'review_started_at' => now(),
                'processing_error' => null,
                'extracted_data' => null,
            ], ['outcome' => 'completed']);

            return null;
        } catch (Throwable $error) {
            return $this->failed($draft, $attempt, $stage, $number, $error);
        }
    }

    private function recordStage(int $attempt, string $stage): void
    {
        DB::table('document_processing_attempts')->where('id', $attempt)->update(['stage' => $stage]);
    }

    private function recognize(DocumentDraft $draft): void
    {
        if ($draft->source_text === '') {
            $disk = Storage::disk('local');
            if ($draft->upload_path === null || ! $disk->exists($draft->upload_path)) {
                throw new DocumentException('Сохранённый файл недоступен. Загрузите документ снова.');
            }

            $file = new UploadedFile($disk->path($draft->upload_path), $draft->file_name);
            $text = $this->ocr->read($file);
            if ($text === '') {
                throw new DocumentException('В файле не удалось найти текст.');
            }
            $draft->update(['source_text' => $text]);
        }

        $draft->update(['extracted_data' => $this->extractor->extract($draft->source_text, $draft->file_name)]);
    }

    private function failed(DocumentDraft $draft, int $attempt, string $stage, int $number, Throwable $error): ?int
    {
        $code = (int) $error->getCode();
        $external = $error instanceof OneCException || $error instanceof DeepSeekException || $error instanceof DocumentException;
        $connection = $error->getPrevious();
        $transport = $connection instanceof ConnectionException ? $connection->getPrevious() : null;
        $retryable = $external && ($connection instanceof ConnectionException
            || in_array($code, [408, 429], true) || ($code >= 500 && $code <= 599));
        $delay = $retryable && isset(self::BACKOFF[$number]) ? self::BACKOFF[$number] + random_int(0, 5) : null;
        $message = match (true) {
            $error instanceof OneCException && in_array($code, [401, 403], true) => '1С отклонила доступ. Проверьте подключение и права.',
            $error instanceof OneCException && in_array($code, [400, 404], true) => 'Запрос к 1С отклонён. Проверьте состав публикации и настройки базы.',
            $error instanceof OneCException => 'Не удалось сверить документ с 1С.',
            $error instanceof DocumentException && ! $retryable => $error->getMessage(),
            $stage === 'recognition' => 'Не удалось распознать документ.',
            default => 'Не удалось обработать документ.',
        };

        $this->finish($draft, $attempt, [
            'processing_status' => $delay === null ? DocumentDraft::PROCESSING_FAILED : DocumentDraft::PROCESSING_WAITING,
            'processing_error' => $message,
        ], [
            'outcome' => $delay === null ? 'failed' : 'retry',
            'retry_at' => $delay === null ? null : now()->addSeconds($delay),
            'error_type' => $connection instanceof ConnectionException ? 'connection_error' : class_basename($error),
            'error_code' => $code >= 100 && $code <= 599 ? $code : null,
            'transport_code' => $transport instanceof ConnectException ? ($transport->getHandlerContext()['errno'] ?? null) : null,
            'odata_entity' => $error instanceof OneCException ? $error->odataEntity : null,
            'odata_lookup' => $error instanceof OneCException ? $error->odataLookup : null,
        ]);

        if (! $external) {
            report($error);
        }

        return $delay;
    }

    private function finish(DocumentDraft $draft, int $attempt, array $attributes, array $outcome): void
    {
        DB::transaction(function () use ($draft, $attempt, $attributes, $outcome): void {
            $draft->update($attributes);
            DB::table('document_processing_attempts')->where('id', $attempt)->update($outcome + ['finished_at' => now()]);
        });
    }
}
