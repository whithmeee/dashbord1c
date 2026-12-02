<?php

namespace App\Services;

use App\Models\Chat;
use App\Models\ChatMessageRequest;
use App\Models\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ChatService
{
    private const HISTORY_LIMIT = 10;

    private const DEFAULT_TITLE = 'Новый диалог';

    public function __construct(private readonly ChatConversation $conversation) {}

    /**
     * Store the user's question, run the AI + 1C pipeline and store the assistant's answer.
     */
    public function ask(Chat $chat, string $question, ?ChatMessageRequest $request = null, ?ChatProgress $progress = null): Message
    {
        $started = hrtime(true);
        $history = $this->history($chat, $request?->user_message_id);

        $userMessage = $request?->userMessage;
        if ($userMessage === null) {
            $userMessage = $chat->messages()->create([
                'integration_id' => $chat->integration_id,
                'role' => Message::ROLE_USER,
                'content' => $question,
            ]);
        }

        if ($chat->title === self::DEFAULT_TITLE) {
            $chat->update(['title' => mb_substr($question, 0, 60)]);
        }

        [$content, $widget] = $this->conversation->run($chat, $question, $history, $request, $progress);

        Log::info('chat.timing', [
            'chat_id' => $chat->id,
            'request_id' => $request?->request_id,
            'ms' => (int) ((hrtime(true) - $started) / 1_000_000),
            'history_messages' => count($history),
            'answer_chars' => mb_strlen($content),
            'has_widget' => isset($widget['columns']),
            'streamed' => $progress !== null,
        ]);

        return DB::transaction(function () use ($chat, $content, $widget, $request): Message {
            $assistant = $chat->messages()->create([
                'integration_id' => $chat->integration_id,
                'role' => Message::ROLE_ASSISTANT,
                'content' => $content,
                'widget' => $widget,
            ]);

            $request?->update([
                'assistant_message_id' => $assistant->id,
                'status' => ChatMessageRequest::COMPLETED,
                'completed_at' => now(),
            ]);

            return $assistant;
        });
    }

    /**
     * Only the exchange with the currently selected database, so answers about another one never leak in.
     *
     * @return list<array{role: string, content: string}>
     */
    private function history(Chat $chat, ?int $currentMessage): array
    {
        return $chat->messages()
            ->where(fn ($query) => $query->where('integration_id', $chat->integration_id)->orWhereNull('integration_id'))
            ->whereNotNull('content')
            ->when($currentMessage !== null, fn ($query) => $query->where('id', '<', $currentMessage))
            ->latest('id')
            ->limit(self::HISTORY_LIMIT)
            ->get()
            ->reverse()
            ->map(fn (Message $message): array => ['role' => $message->role, 'content' => $message->content,
                'report' => $message->integration_id === $chat->integration_id ? ($message->widget['chat_report'] ?? null) : null,
                'invoice' => $message->integration_id === $chat->integration_id ? ($message->widget['chat_invoice'] ?? null) : null])
            ->values()
            ->all();
    }
}
