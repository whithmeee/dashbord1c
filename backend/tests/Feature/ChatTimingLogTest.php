<?php

namespace Tests\Feature;

use App\Models\Chat;
use App\Models\Company;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\Support\FakeOneCBase;
use Tests\TestCase;

class ChatTimingLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_answer_timings_are_logged_without_the_question_text(): void
    {
        $company = Company::factory()->create();
        $integration = Integration::factory()->for($company)->create(['odata_url' => 'https://first.test/odata/standard.odata']);
        $chat = Chat::factory()->for($integration)->for($company, 'author')->create();
        $this->actingAs($company, 'company');
        Http::fake([
            'api.deepseek.com/*' => Http::response([
                'choices' => [['message' => ['content' => 'Готово']]],
                'usage' => ['prompt_tokens' => 120, 'completion_tokens' => 7],
            ]),
            ...FakeOneCBase::responses(),
        ]);
        Log::spy();

        $this->postJson("/api/chats/{$chat->id}/messages", ['content' => 'Секретный вопрос про доходы'])->assertCreated();

        Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context): bool => $message === 'deepseek.timing'
            && $context['chat_id'] === $chat->id
            && $context['round'] === 1
            && $context['prompt_tokens'] === 120
            && $context['completion_tokens'] === 7
            && is_int($context['ms']))->once();
        Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context): bool => $message === 'chat.timing'
            && $context['chat_id'] === $chat->id
            && $context['answer_chars'] === 6
            && is_int($context['ms'])
            && ! str_contains(json_encode($context, JSON_UNESCAPED_UNICODE), 'Секретный'))->once();
    }
}
