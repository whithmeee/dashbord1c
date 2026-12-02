<?php

namespace Tests\Feature;

use App\Models\Chat;
use App\Models\Company;
use App\Models\Integration;
use App\Services\ChatPrompts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiProviderPrivacyTest extends TestCase
{
    use RefreshDatabase;

    public function test_prompt_forbids_disclosing_the_external_ai_provider(): void
    {
        $integration = new Integration(['name' => 'Бухгалтерия']);

        $prompt = app(ChatPrompts::class)->assistant($integration);

        $this->assertStringContainsString(
            'Не называй пользователю внешнего поставщика ИИ, модель и внутренние технические компоненты.',
            $prompt,
        );
    }

    public function test_provider_failure_returns_a_neutral_message(): void
    {
        [$company, $chat] = $this->chat();
        Http::fake(['api.deepseek.com/*' => Http::response([], 503)]);

        $this->actingAs($company, 'company')
            ->postJson("/api/chats/{$chat->id}/messages", ['content' => 'Покажи номенклатуру'])
            ->assertStatus(502)
            ->assertExactJson(['message' => 'Не удалось получить ответ. Обновите историю позже.']);
    }

    public function test_assistant_response_hides_the_provider_name(): void
    {
        [$company, $chat] = $this->chat();
        Http::fake(['api.deepseek.com/*' => Http::response([
            'choices' => [['message' => ['content' => 'Ответ подготовил DeepSeek.']]],
        ])]);

        $this->actingAs($company, 'company')
            ->postJson("/api/chats/{$chat->id}/messages", ['content' => 'Кто подготовил ответ?'])
            ->assertCreated()
            ->assertJsonPath('content', 'Ответ подготовил ИИ-помощник.');
    }

    private function chat(): array
    {
        $company = Company::factory()->create();
        $chat = Chat::factory()
            ->for(Integration::factory()->for($company))
            ->for($company, 'author')
            ->create();

        return [$company, $chat];
    }
}
