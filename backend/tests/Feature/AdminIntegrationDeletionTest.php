<?php

namespace Tests\Feature;

use App\Models\Chat;
use App\Models\ChatMessageRequest;
use App\Models\Company;
use App\Models\DocumentDraft;
use App\Models\Integration;
use App\Models\Message;
use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Deleting a connected 1C base in the admin panel')]
class AdminIntegrationDeletionTest extends AdminPanelTestBase
{
    public function test_a_base_with_chats_requests_and_drafts_is_deleted_together_with_them(): void
    {
        $this->actAsAdmin();
        $integration = Integration::factory()->for(Company::factory())->create();
        $chat = Chat::factory()->create(['integration_id' => $integration->id]);
        $message = Message::factory()->for($chat)->create(['role' => Message::ROLE_USER, 'content' => 'Вопрос']);
        $request = ChatMessageRequest::create([
            'chat_id' => $chat->id,
            'request_id' => '55555555-5555-4555-8555-555555555555',
            'content_hash' => hash('sha256', 'Вопрос'),
            'integration_id' => $integration->id,
            'status' => ChatMessageRequest::PROCESSING,
            'user_message_id' => $message->id,
            'started_at' => now(),
        ]);
        $draft = DocumentDraft::factory()->create(['integration_id' => $integration->id]);

        $this->deleteJson("/admin-panel/integrations/{$integration->id}")->assertNoContent();

        $this->assertModelMissing($integration);
        $this->assertModelMissing($chat);
        $this->assertModelMissing($request);
        $this->assertModelMissing($draft);
    }

    public function test_other_bases_of_the_company_stay(): void
    {
        $this->actAsAdmin();
        $company = Company::factory()->create();
        $removed = Integration::factory()->for($company)->create();
        $kept = Integration::factory()->for($company)->create();

        $this->deleteJson("/admin-panel/integrations/{$removed->id}")->assertNoContent();

        $this->assertModelExists($kept);
    }
}
