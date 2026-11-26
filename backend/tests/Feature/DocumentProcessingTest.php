<?php

namespace Tests\Feature;

use App\Jobs\ProcessDocument;
use App\Models\Company;
use App\Models\DocumentDraft;
use App\Models\Integration;
use App\Services\Documents\DocumentUploads;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeAccountingBase;
use Tests\TestCase;

class DocumentProcessingTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_document_is_saved_and_queued_before_any_external_requests(): void
    {
        Bus::fake();
        Http::fake();
        Storage::fake('local');
        $company = Company::factory()->create();
        $integration = Integration::factory()->for($company)->create();

        $id = $this->actingAs($company, 'company')->post('/api/documents', [
            'integration_id' => $integration->id,
            'file' => FakeAccountingBase::file(),
        ], ['Accept' => 'application/json'])
            ->assertAccepted()
            ->assertJsonPath('processing_status', 'queued')
            ->assertJsonPath('ready', false)
            ->json('id');

        Bus::assertDispatched(ProcessDocument::class, fn (ProcessDocument $job) => $job->documentId === $id);
        Http::assertNothingSent();
        Storage::disk('local')->assertExists(DocumentDraft::findOrFail($id)->upload_path);
        $this->postJson("/api/documents/{$id}/write")->assertUnprocessable();
    }

    public function test_database_worker_retries_matching_and_resumes_without_reading_the_file_again(): void
    {
        config(['queue.default' => 'database']);
        Storage::fake('local');
        $company = Company::factory()->create();
        $integration = Integration::factory()->for($company)->create(['odata_url' => 'https://base.test/odata']);
        $matchingCode = 503;
        $recognitions = 0;
        Http::fake(function (Request $request) use (&$matchingCode, &$recognitions) {
            $url = urldecode($request->url());

            return match (true) {
                str_contains($url, 'deepseek') => Http::response(['choices' => [[
                    'message' => ['content' => $this->recognize(++$recognitions)],
                ]]]),
                str_contains($url, '$metadata') => Http::response(FakeAccountingBase::METADATA),
                str_contains($url, 'Catalog_Номенклатура') && $matchingCode !== 200 => Http::response([], $matchingCode),
                default => Http::response(['value' => []]),
            };
        });

        $id = $this->actingAs($company, 'company')->post('/api/documents', [
            'integration_id' => $integration->id,
            'file' => FakeAccountingBase::file(),
        ], ['Accept' => 'application/json'])->assertAccepted()->json('id');

        $this->workOnce();
        $this->getJson("/api/documents/{$id}")->assertJsonPath('processing_status', 'retry_wait');
        $this->assertDatabaseHas('document_processing_attempts', [
            'document_draft_id' => $id,
            'number' => 1,
            'outcome' => 'retry',
            'stage' => 'matching',
            'odata_entity' => 'Catalog_Номенклатура',
            'odata_lookup' => 'exact',
            'error_code' => 503,
        ]);
        $this->assertGreaterThan(now()->timestamp, DB::table('jobs')->value('available_at'));

        $this->travel(21)->seconds();
        $this->workOnce();
        $this->travel(66)->seconds();
        $this->workOnce();
        $this->getJson("/api/documents/{$id}")->assertJsonPath('processing_status', 'failed');
        $this->assertDatabaseCount('document_processing_attempts', 3);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertSame(1, $recognitions);

        $matchingCode = 200;
        $this->postJson("/api/documents/{$id}/retry")->assertAccepted()->assertJsonPath('id', $id);
        $this->workOnce();
        $this->getJson("/api/documents/{$id}")
            ->assertJsonPath('processing_status', 'completed')
            ->assertJsonPath('data.number', '418');
        $this->assertDatabaseCount('document_drafts', 1);
        $this->assertDatabaseCount('document_processing_attempts', 4);
        $this->assertSame(1, $recognitions);
    }

    public function test_recovery_queues_a_stale_document_when_the_queue_loses_the_job(): void
    {
        Bus::fake();
        Storage::fake('local');
        $company = Company::factory()->create();
        $integration = Integration::factory()->for($company)->create();

        $id = $this->actingAs($company, 'company')->post('/api/documents', [
            'integration_id' => $integration->id,
            'file' => FakeAccountingBase::file(),
        ], ['Accept' => 'application/json'])->assertAccepted()->json('id');

        Bus::fake();
        $this->travel(11)->minutes();
        $uploads = app(DocumentUploads::class);
        $uploads->recover();
        $uploads->recover();

        Bus::assertDispatchedTimes(ProcessDocument::class, 1);
        Bus::assertDispatched(ProcessDocument::class, fn (ProcessDocument $job) => $job->documentId === $id);
    }

    private function workOnce(): void
    {
        Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'documents', '--once' => true]);
    }

    private function recognize(int $call): string
    {
        $this->assertSame(1, $call);

        return json_encode(FakeAccountingBase::DOCUMENT, JSON_THROW_ON_ERROR);
    }
}
