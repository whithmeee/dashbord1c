<?php

namespace Tests\Feature;

use App\Models\Chat;
use App\Models\ChatMessageRequest;
use App\Models\Company;
use App\Models\DeepSeekUsage;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeOneCBase;
use Tests\TestCase;

class ChatStreamTest extends TestCase
{
    use RefreshDatabase;

    private Chat $chat;

    protected function setUp(): void
    {
        parent::setUp();

        $company = Company::factory()->create();
        $integration = Integration::factory()->for($company)->create(['odata_url' => 'https://first.test/odata/standard.odata']);
        $this->chat = Chat::factory()->for($integration)->for($company, 'author')->create();
        $this->actingAs($company, 'company');
    }

    public function test_the_answer_is_streamed_after_a_1c_tool_call_and_then_saved(): void
    {
        $this->fakeModel(
            $this->toolCall('search_1c_schema', '{"query":"реализация"}', 100, 10),
            $this->text(['Выручка за ', '2026 год составила ', '1 000 рублей.'], 200, 12),
        );

        $response = $this->ask();

        $this->assertSame('text/event-stream; charset=UTF-8', $response->headers->get('Content-Type'));
        $this->assertSame('no', $response->headers->get('X-Accel-Buffering'));
        $this->assertStringContainsString('no-transform', $response->headers->get('Cache-Control'));
        $events = $this->events($response);

        $this->assertSame(['status', 'status', 'status', 'delta', 'delta', 'message'], array_column($events, 'event'));
        $this->assertSame('Анализирую вопрос…', $events[0]['data']['label']);
        $this->assertSame('Ищу нужные данные в 1С…', $events[1]['data']['label']);
        $this->assertSame('Выручка за 2026 год составила 1 000 рублей.', $this->streamedText($events));
        $this->assertSame('Выручка за 2026 год составила 1 000 рублей.', $events[5]['data']['content']);
        $this->assertDatabaseHas('messages', ['chat_id' => $this->chat->id, 'role' => 'assistant', 'content' => 'Выручка за 2026 год составила 1 000 рублей.']);
        $this->assertSame(ChatMessageRequest::COMPLETED, ChatMessageRequest::query()->value('status'));
        $this->assertSame([100, 200], DeepSeekUsage::query()->orderBy('call_index')->pluck('prompt_tokens')->all());
        $this->assertSame([10, 12], DeepSeekUsage::query()->orderBy('call_index')->pluck('completion_tokens')->all());
    }

    public function test_a_short_answer_is_still_delivered(): void
    {
        $this->fakeModel($this->text(['Нет данных.'], 50, 3));

        $events = $this->events($this->ask());

        $this->assertSame('Нет данных.', $this->streamedText($events));
        $this->assertSame('message', end($events)['event']);
    }

    public function test_text_written_before_a_tool_call_is_taken_back(): void
    {
        $this->fakeModel(
            $this->toolCall('search_1c_schema', '{"query":"продажи"}', 10, 5, 'Сейчас посмотрю данные в базе, одну минуту.'),
            $this->text(['Готово: ', 'всё посчитано.'], 20, 4),
        );

        $names = array_column($this->events($this->ask()), 'event');

        $this->assertContains('reset', $names);
        $this->assertLessThan(array_search('reset', $names, true), array_search('delta', $names, true));
    }

    public function test_tool_markup_written_as_text_is_never_shown(): void
    {
        $markup = ['< | DSML | calls><| DSML | invoke ', 'name="query_1c"></| DSML | invoke></| DSML | calls>'];
        $this->fakeModel($this->text($markup, 10, 5), $this->text(['Данных за период нет, ', 'уточните вопрос.'], 20, 6));

        $events = $this->events($this->ask());

        $this->assertStringNotContainsString('DSML', $this->streamedText($events));
        $this->assertSame('Данных за период нет, уточните вопрос.', $this->streamedText($events));
        $this->assertSame('Данных за период нет, уточните вопрос.', end($events)['data']['content']);
    }

    public function test_a_model_failure_ends_the_stream_with_an_error_and_an_unknown_request(): void
    {
        Http::fake(['api.deepseek.com/*' => Http::response('boom', 500), ...FakeOneCBase::responses()]);

        $events = $this->events($this->ask());

        $this->assertSame('error', end($events)['event']);
        $this->assertSame('message_request_unknown', end($events)['data']['code']);
        $this->assertSame(ChatMessageRequest::UNKNOWN, ChatMessageRequest::query()->value('status'));
    }

    public function test_the_same_request_is_not_answered_twice(): void
    {
        $this->fakeModel($this->text(['Один ответ на вопрос.'], 5, 3));
        $key = (string) Str::uuid();
        $this->ask($key)->streamedContent();

        $repeat = $this->postJson("/api/chats/{$this->chat->id}/messages/stream", ['content' => 'Вопрос'], ['Idempotency-Key' => $key]);

        $repeat->assertOk()->assertJsonPath('content', 'Один ответ на вопрос.');
        $this->assertSame(1, $this->chat->messages()->where('role', 'assistant')->count());
    }

    public function test_a_request_without_a_valid_key_or_for_a_disabled_base_never_starts_a_stream(): void
    {
        $this->postJson("/api/chats/{$this->chat->id}/messages/stream", ['content' => 'Вопрос'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'invalid_idempotency_key');

        $this->chat->integration->update(['is_active' => false]);
        $this->postJson("/api/chats/{$this->chat->id}/messages/stream", ['content' => 'Вопрос'], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertStatus(409)
            ->assertJsonPath('code', 'integration_inactive');
    }

    private function ask(?string $key = null): TestResponse
    {
        return $this->postJson("/api/chats/{$this->chat->id}/messages/stream", ['content' => 'Вопрос'], ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
    }

    private function fakeModel(string ...$streams): void
    {
        $sequence = Http::sequence();
        foreach ($streams as $stream) {
            $sequence->push($stream, 200, ['Content-Type' => 'text/event-stream']);
        }

        Http::fake(['api.deepseek.com/*' => $sequence, ...FakeOneCBase::responses()]);
    }

    /**
     * @param  list<string>  $pieces
     */
    private function text(array $pieces, int $promptTokens, int $completionTokens): string
    {
        $chunks = array_map(fn (string $piece): array => ['id' => 'cmpl-1', 'model' => 'deepseek-chat', 'choices' => [['delta' => ['content' => $piece]]]], $pieces);

        return $this->body($chunks, $promptTokens, $completionTokens);
    }

    private function toolCall(string $tool, string $arguments, int $promptTokens, int $completionTokens, string $preface = ''): string
    {
        $chunks = $preface === '' ? [] : [['id' => 'cmpl-1', 'choices' => [['delta' => ['content' => $preface]]]]];
        $chunks[] = ['id' => 'cmpl-1', 'choices' => [['delta' => ['tool_calls' => [['index' => 0, 'id' => 'call_1', 'type' => 'function', 'function' => ['name' => $tool, 'arguments' => '']]]]]]];
        foreach (str_split($arguments, 9) as $part) {
            $chunks[] = ['id' => 'cmpl-1', 'choices' => [['delta' => ['tool_calls' => [['index' => 0, 'function' => ['arguments' => $part]]]]]]];
        }

        return $this->body($chunks, $promptTokens, $completionTokens);
    }

    /**
     * @param  list<array<string, mixed>>  $chunks
     */
    private function body(array $chunks, int $promptTokens, int $completionTokens): string
    {
        $chunks[] = ['id' => 'cmpl-1', 'choices' => [], 'usage' => ['prompt_tokens' => $promptTokens, 'completion_tokens' => $completionTokens, 'total_tokens' => $promptTokens + $completionTokens]];

        return implode('', array_map(fn (array $chunk): string => 'data: '.json_encode($chunk, JSON_UNESCAPED_UNICODE)."\n\n", $chunks))."data: [DONE]\n\n";
    }

    /**
     * @return list<array{event: string, data: array<string, mixed>}>
     */
    private function events(TestResponse $response): array
    {
        $events = [];
        foreach (array_filter(explode("\n\n", $response->streamedContent())) as $block) {
            preg_match('/^event: (.+)\ndata: (.+)$/su', $block, $parts);
            $events[] = ['event' => $parts[1], 'data' => json_decode($parts[2], true)];
        }

        return $events;
    }

    /**
     * @param  list<array{event: string, data: array<string, mixed>}>  $events
     */
    private function streamedText(array $events): string
    {
        return implode('', array_map(fn (array $event): string => $event['data']['text'], array_filter($events, fn (array $event): bool => $event['event'] === 'delta')));
    }
}
