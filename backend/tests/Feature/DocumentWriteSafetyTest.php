<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Integration;
use App\Models\DocumentWriteAttempt;
use App\Services\Documents\DocumentWriteConnection;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\Events\RequestSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeAccountingBase;
use Tests\TestCase;

class DocumentWriteSafetyTest extends TestCase
{
    use RefreshDatabase;

    private Integration $integration;

    protected function setUp(): void
    {
        parent::setUp();
        $company = Company::factory()->create();
        $this->integration = Integration::factory()->for($company)->create(['odata_url' => 'https://base.test/odata']);
        $this->actingAs($company, 'company');
    }

    public function test_deactivated_integration_blocks_document_and_catalog_posts(): void
    {
        $id = $this->draft();
        $this->integration->update(['is_active' => false]);

        foreach (['write', 'counterparty', 'contract', 'nomenclature'] as $action) {
            $this->postJson("/api/documents/{$id}/{$action}", ['items' => [['index' => 0]]])->assertUnprocessable();
        }

        $this->assertSame(0, $this->postCount());
    }

    public function test_connection_disabled_during_preparation_is_rechecked_before_post(): void
    {
        $id = $this->draft();
        $this->integration->update(['login' => 'current-user']);
        Event::listen(RequestSending::class, function (RequestSending $event): void {
            if (str_contains(urldecode($event->request->url()), '$metadata')) {
                $this->integration->update(['is_active' => false]);
            }
        });

        $this->postJson("/api/documents/{$id}/write")->assertUnprocessable()
            ->assertJsonPath('message', 'Подключение к базе 1С отключено. Включите его перед записью.');
        $this->assertSame(0, $this->postCount());
    }

    public function test_lost_response_blocks_another_post(): void
    {
        $posts = 0;
        $id = $this->draft(function () use (&$posts) {
            $posts++;
            throw new ConnectionException('simulated timeout');
        });

        $this->postJson("/api/documents/{$id}/write")->assertOk()
            ->assertJsonPath('write_status', 'unknown')->assertJsonPath('ready', false);
        $this->postJson("/api/documents/{$id}/write")->assertOk()->assertJsonPath('write_status', 'unknown');

        $this->assertSame(1, $posts);
    }

    public function test_competing_request_sees_sending_while_first_post_is_in_flight(): void
    {
        $id = $this->draft(function () use (&$id) {
            $this->assertDatabaseHas('document_write_attempts', [
                'document_draft_id' => $id,
                'status' => 'sending',
                'in_flight' => true,
            ]);
            $this->postJson("/api/documents/{$id}/write")->assertOk()->assertJsonPath('write_status', 'sending');

            return Http::response(['Ref_Key' => FakeAccountingBase::WRITTEN_REF], 201);
        });

        $this->postJson("/api/documents/{$id}/write")->assertOk()->assertJsonPath('status', 'written');
        $this->assertSame(1, $this->postCount());
    }

    public function test_success_without_a_valid_reference_is_not_written(): void
    {
        $id = $this->draft(fn () => Http::response(['Number' => '123'], 201));

        $this->postJson("/api/documents/{$id}/write")->assertOk()
            ->assertJsonPath('status', 'draft')->assertJsonPath('write_status', 'unknown');
    }

    public function test_interrupted_attempt_remains_blocked_after_restart_until_reviewed(): void
    {
        $id = $this->draft();
        $attempt = DocumentWriteAttempt::query()->create([
            'document_draft_id' => $id,
            'operation' => 'document',
            'status' => 'sending',
            'base_fingerprint' => DocumentWriteConnection::baseFingerprint($this->integration),
            'entity' => 'Document_ПоступлениеТоваровУслуг',
            'in_flight' => true,
            'expires_at' => now()->addMinutes(5),
        ]);

        $this->travel(6)->minutes();
        $this->getJson("/api/documents/{$id}")->assertOk()->assertJsonPath('write_status', 'unknown');
        $this->postJson("/api/documents/{$id}/write")->assertOk()->assertJsonPath('write_status', 'unknown');
        $this->deleteJson("/api/documents/{$id}")->assertForbidden();
        $this->assertSame(0, $this->postCount());

        $this->postJson("/api/documents/{$id}/write-review", [
            'attempt_id' => $attempt->id,
            'outcome' => 'absent',
        ])->assertOk()->assertJsonPath('ready', true);
        $this->postJson("/api/documents/{$id}/write")->assertOk()->assertJsonPath('status', 'written');
        $this->assertSame(1, $this->postCount());
        $this->assertDatabaseCount('document_write_attempts', 2);
    }

    public function test_denied_odata_write_is_rejected_and_can_be_retried(): void
    {
        $id = $this->draft(fn () => Http::response([], 403));

        $this->postJson("/api/documents/{$id}/write")->assertUnprocessable()
            ->assertJsonPath('message', '1С отклонила запись. Проверьте права пользователя подключения.');
        $this->getJson("/api/documents/{$id}")->assertOk()
            ->assertJsonPath('write_status', 'rejected')->assertJsonPath('ready', true);
    }

    public function test_review_with_a_navigation_link_verifies_and_attaches_the_existing_document(): void
    {
        $id = $this->draft(fn () => Http::response([], 502), [
            'Document_ПоступлениеТоваровУслуг' => [['Ref_Key' => FakeAccountingBase::WRITTEN_REF, 'Number' => '001']],
        ]);
        $attemptId = $this->postJson("/api/documents/{$id}/write")->assertOk()
            ->assertJsonPath('write_status', 'unknown')->json('write_attempt.id');
        $this->postJson("/api/documents/{$id}/write-review", [
            'attempt_id' => $attemptId,
            'outcome' => 'found',
            'record_link' => 'e1cib/data/Document.ПоступлениеТоваровУслуг?ref=a437f01964766d2f47ddeee7474940d0',
        ])->assertOk()->assertJsonPath('status', 'written')->assertJsonPath('onec_number', '001');

        Http::assertSent(fn (Request $request): bool =>
            $request->method() === 'GET' && str_contains(urldecode($request->url()), "Ref_Key eq guid'".FakeAccountingBase::WRITTEN_REF."'"));
        $this->assertSame(1, $this->postCount());
    }

    private function draft(?Closure $write = null, array $records = []): int
    {
        FakeAccountingBase::fake(FakeAccountingBase::DOCUMENT, [
            'Catalog_Контрагенты' => [['Ref_Key' => 'supplier-1', 'Description' => 'Ромашка']],
            'Catalog_Организации' => [['Ref_Key' => 'org-1', 'Description' => 'Наш']],
            'Catalog_Номенклатура' => [['Ref_Key' => 'item-1', 'Description' => 'Болт М8']],
        ] + $records, write: $write);

        return $this->post('/api/documents', [
            'integration_id' => $this->integration->id,
            'file' => FakeAccountingBase::file(),
        ], ['Accept' => 'application/json'])->assertAccepted()->assertJsonPath('ready', true)->json('id');
    }

    private function postCount(): int
    {
        return Http::recorded(fn (Request $request): bool =>
            $request->method() === 'POST' && str_contains($request->url(), 'base.test'))->count();
    }
}
