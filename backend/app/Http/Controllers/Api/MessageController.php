<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\HandlesMessageOperations;
use App\Http\Controllers\Controller;
use App\Http\Requests\SendMessageRequest;
use App\Http\Resources\MessageResource;
use App\Models\Chat;
use App\Models\ChatMessageRequest;
use App\Models\Message;
use App\Services\ChatService;
use App\Services\ChatSpreadsheet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class MessageController extends Controller
{
    use HandlesMessageOperations;

    public function index(Chat $chat): AnonymousResourceCollection
    {
        Gate::authorize('view', $chat);

        return MessageResource::collection($chat->messages()->orderBy('id')->get());
    }

    /**
     * Ask a question: returns the assistant's reply with the computed `widget` table and AI `content`.
     */
    public function store(SendMessageRequest $request, Chat $chat, ChatService $chatService): MessageResource|JsonResponse
    {
        Gate::authorize('view', $chat);

        if (! $chat->integration->is_active) {
            abort(response()->json([
                'message' => 'Выбранная база 1С отключена. Переключитесь на другую базу.',
                'code' => 'integration_inactive',
            ], 409));
        }

        $key = $request->header('Idempotency-Key');
        if ($key === null || $key === '') {
            return new MessageResource($chatService->ask($chat, $request->validated('content')));
        }

        if (! Str::isUuid($key)) {
            return response()->json(['message' => 'Idempotency-Key должен быть UUID.', 'code' => 'invalid_idempotency_key'], 422);
        }

        $content = $request->validated('content');
        $operation = $this->findOrCreateOperation($chat, $key, $content);
        if ($operation instanceof MessageResource || $operation instanceof JsonResponse) {
            return $operation;
        }

        try {
            return new MessageResource($chatService->ask($chat, $content, $operation));
        } catch (Throwable $exception) {
            $operation->update(['status' => ChatMessageRequest::UNKNOWN]);
            throw $exception;
        }
    }

    public function export(Chat $chat, int $message, ChatSpreadsheet $spreadsheet): Response
    {
        Gate::authorize('view', $chat);
        $answer = $chat->messages()->where('role', Message::ROLE_ASSISTANT)->findOrFail($message);
        $widget = $answer->widget ?? [];
        abort_if(empty($widget['columns']) || ! isset($widget['rows']), 404);

        return response($spreadsheet->render($widget), 200, [
            'Content-Type' => ChatSpreadsheet::CONTENT_TYPE,
            'Content-Disposition' => 'attachment; filename="chat-report-'.$message.'.xlsx"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function status(Request $request, Chat $chat, string $requestId): JsonResponse
    {
        Gate::authorize('view', $chat);
        abort_unless(Str::isUuid($requestId), 404);

        $operation = ChatMessageRequest::query()
            ->where('chat_id', $chat->id)
            ->where('request_id', $requestId)
            ->with('assistantMessage')
            ->firstOrFail();

        return response()->json($this->statusPayload($request, $operation));
    }
}
