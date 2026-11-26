<?php

namespace App\Services;

use App\Exceptions\DeepSeekException;
use App\Models\Chat;
use App\Models\ChatMessageRequest;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class DeepSeekService
{
    public function __construct(private readonly DeepSeekUsageRecorder $usageRecorder) {}

    /**
     * Send a chat completion request and return the assistant message. With $onText the answer is read
     * as a stream and every piece of text is passed on as it arrives.
     *
     * @param  list<array<string, mixed>>  $messages
     * @param  list<array<string, mixed>>  $tools
     * @param  (callable(string): void)|null  $onText
     * @return array{content: ?string, tool_calls: list<array<string, mixed>>}
     *
     * @throws DeepSeekException
     */
    public function complete(
        array $messages,
        array $tools = [],
        ?Chat $chat = null,
        ?ChatMessageRequest $request = null,
        int $callIndex = 1,
        ?callable $onText = null,
    ): array {
        $payload = [
            'model' => config('services.deepseek.model'),
            'messages' => $messages,
            'temperature' => 0.2,
        ];

        if ($tools !== []) {
            $payload['tools'] = $tools;
        }

        $stream = null;
        if ($onText !== null) {
            $payload += ['stream' => true, 'stream_options' => ['include_usage' => true]];
            $stream = new DeepSeekStream($onText(...));
        }

        $usage = $chat === null ? null : $this->usageRecorder->begin($chat, $request, $callIndex);
        $usageRecorded = false;
        $started = hrtime(true);

        try {
            $response = $this->send($payload, $stream);
            if ($response->failed()) {
                $this->log($chat, $callIndex, $started, $response->status(), count($messages), count($tools));

                throw new DeepSeekException("DeepSeek ответил ошибкой {$response->status()}.", $response->status());
            }

            $result = $stream === null ? $this->whole($response) : $this->streamed($stream);
            $this->log($chat, $callIndex, $started, $response->status(), count($messages), count($tools), $result);

            if ($usage !== null) {
                $this->usageRecorder->recordPayload($usage, $result['payload']);
                $usageRecorded = true;
            }

            if (! $result['valid']) {
                throw new DeepSeekException('DeepSeek вернул пустой ответ.');
            }

            return ['content' => $result['content'], 'tool_calls' => $result['tool_calls']];
        } catch (Throwable $exception) {
            if ($usage !== null && ! $usageRecorded) {
                try {
                    $this->usageRecorder->markUnknown($usage);
                } catch (Throwable) {
                }
            }
            if ($exception instanceof ConnectionException) {
                $this->log($chat, $callIndex, $started, 'connection_error', count($messages), count($tools));

                throw new DeepSeekException('Не удалось подключиться к DeepSeek: '.$exception->getMessage(), 0, $exception);
            }
            throw $exception;
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function send(array $payload, ?DeepSeekStream $stream): Response
    {
        $request = Http::withToken((string) config('services.deepseek.api_key'))
            ->timeout((int) config('services.deepseek.timeout'));

        if ($stream !== null) {
            $request = $request->withOptions(['sink' => PushStream::open($stream->feed(...))]);
        }

        return $request->post(rtrim((string) config('services.deepseek.base_url'), '/').'/chat/completions', $payload);
    }

    /**
     * @return array{content: ?string, tool_calls: list<array<string, mixed>>, payload: array<string, mixed>, valid: bool}
     */
    private function whole(Response $response): array
    {
        $message = $response->json('choices.0.message');

        return [
            'content' => is_array($message) ? ($message['content'] ?? null) : null,
            'tool_calls' => is_array($message) ? ($message['tool_calls'] ?? []) : [],
            'payload' => (array) $response->json(),
            'valid' => is_array($message),
        ];
    }

    /**
     * @return array{content: ?string, tool_calls: list<array<string, mixed>>, payload: array<string, mixed>, first_text_ms: ?int, valid: bool}
     */
    private function streamed(DeepSeekStream $stream): array
    {
        $result = $stream->result();

        return [
            'content' => $result['content'] === '' ? null : $result['content'],
            'valid' => $result['content'] !== '' || $result['tool_calls'] !== [],
        ] + $result;
    }

    /**
     * @param  array<string, mixed>|null  $result
     */
    private function log(?Chat $chat, int $callIndex, int $started, int|string $status, int $messages, int $tools, ?array $result = null): void
    {
        $usage = $result['payload']['usage'] ?? null;

        Log::info('deepseek.timing', [
            'chat_id' => $chat?->id,
            'round' => $callIndex,
            'ms' => (int) ((hrtime(true) - $started) / 1_000_000),
            'status' => $status,
            'messages' => $messages,
            'tools' => $tools,
            'prompt_tokens' => $usage['prompt_tokens'] ?? null,
            'completion_tokens' => $usage['completion_tokens'] ?? null,
            'tool_calls' => count($result['tool_calls'] ?? []),
            'first_text_ms' => $result['first_text_ms'] ?? null,
        ]);
    }
}
