<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\DeepSeekException;
use App\Exceptions\OneCException;
use App\Http\Controllers\Api\Concerns\HandlesMessageOperations;
use App\Http\Controllers\Controller;
use App\Http\Requests\SendMessageRequest;
use App\Http\Resources\MessageResource;
use App\Models\Chat;
use App\Models\ChatMessageRequest;
use App\Services\ChatProgress;
use App\Services\ChatService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class MessageStreamController extends Controller
{
    use HandlesMessageOperations;

    private const HEADERS = [
        'Content-Type' => 'text/event-stream; charset=UTF-8',
        'Cache-Control' => 'no-cache, no-transform',
        'X-Accel-Buffering' => 'no',
    ];

    /**
     * Ask a question and follow the answer as server-sent events: status, delta, reset, then message or error.
     */
    public function __invoke(SendMessageRequest $request, Chat $chat, ChatService $chatService): Response
    {
        Gate::authorize('view', $chat);

        if (! $chat->integration->is_active) {
            return response()->json([
                'message' => 'Выбранная база 1С отключена. Переключитесь на другую базу.',
                'code' => 'integration_inactive',
            ], 409);
        }

        $key = $request->header('Idempotency-Key');
        if (! is_string($key) || ! Str::isUuid($key)) {
            return response()->json(['message' => 'Idempotency-Key должен быть UUID.', 'code' => 'invalid_idempotency_key'], 422);
        }

        $content = $request->validated('content');
        $operation = $this->findOrCreateOperation($chat, $key, $content);
        if (! $operation instanceof ChatMessageRequest) {
            return $operation instanceof MessageResource ? $operation->response() : $operation;
        }

        return response()->stream(fn () => $this->answer($chat, $content, $operation, $chatService), 200, self::HEADERS);
    }

    private function answer(Chat $chat, string $content, ChatMessageRequest $operation, ChatService $chatService): void
    {
        ignore_user_abort(true);
        $emit = function (string $event, array $data): void {
            echo "event: {$event}\ndata: ".json_encode($data, JSON_UNESCAPED_UNICODE)."\n\n";
            if (ob_get_level() > 0) {
                ob_flush();
            }
            flush();
        };

        try {
            $message = $chatService->ask($chat, $content, $operation, new ChatProgress($emit(...)));
            $emit('message', (new MessageResource($message))->resolve());
        } catch (Throwable $exception) {
            $operation->update(['status' => ChatMessageRequest::UNKNOWN]);
            if (! $exception instanceof DeepSeekException && ! $exception instanceof OneCException) {
                report($exception);
            }
            $emit('error', [
                'message' => $exception instanceof OneCException ? $exception->publicMessage() : 'Не удалось получить ответ. Обновите историю позже.',
                'code' => 'message_request_unknown',
            ]);
        }
    }
}
