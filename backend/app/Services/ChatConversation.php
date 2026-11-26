<?php

namespace App\Services;

use App\Exceptions\OneCRejectedException;
use App\Models\Chat;
use App\Models\ChatMessageRequest;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class ChatConversation
{
    private const MAX_ROUNDS = 6;

    private const TOOL_RESULT_LIMIT = 12000;

    private const NO_TOOLS_NOTICE = 'Вызывать инструменты больше нельзя. Ответь пользователю обычным текстом по уже полученным данным. Если данных не хватает, скажи об этом и предложи уточнить вопрос. Не пиши разметку вызовов.';

    private const EMPTY_ANSWER = 'Не удалось сформировать ответ. Переформулируйте вопрос.';

    private const TOOL_STATUS = [
        'search_1c_schema' => 'Ищу нужные данные в 1С…',
        'query_1c' => 'Читаю данные из 1С…',
    ];

    public function __construct(
        private readonly DeepSeekService $deepSeek,
        private readonly OneCToolsService $tools,
        private readonly ChatPrompts $prompts,
    ) {}

    public static function containsToolMarkup(string $content): bool
    {
        return preg_match('/DSML|<\s*\/?\s*invoke\b|<\s*\/?\s*function_calls\b/iu', $content) === 1;
    }

    /**
     * Let the AI call 1C tools until it has enough data to answer; the last table it read is shown to the user.
     * With $progress the user is told what is going on and sees the answer while it is being written.
     *
     * @param  list<array{role: string, content: string}>  $history
     * @return array{0: string, 1: ?array<string, mixed>}
     */
    public function run(Chat $chat, string $question, array $history, ?ChatMessageRequest $request, ?ChatProgress $progress = null): array
    {
        $messages = [
            ['role' => 'system', 'content' => $this->prompts->assistant($chat->integration)],
            ...$history,
            ['role' => 'user', 'content' => $question],
        ];
        $widget = null;
        $progress?->status('thinking', 'Анализирую вопрос…');

        for ($round = 1; $round <= self::MAX_ROUNDS; $round++) {
            $lastRound = $round === self::MAX_ROUNDS;

            if ($lastRound) {
                $messages[] = ['role' => 'system', 'content' => self::NO_TOOLS_NOTICE];
            }

            $answer = $progress === null ? null : new StreamedAnswer($progress);
            $step = $this->deepSeek->complete(
                $messages,
                $lastRound ? [] : $this->tools->definitions(),
                $chat,
                $request,
                $round,
                $answer === null ? null : $answer->push(...),
            );

            if ($step['tool_calls'] === []) {
                return [$this->finalAnswer($step, $messages, $chat, $request, $progress, $answer), $widget];
            }

            $answer?->discard();
            $messages[] = ['role' => 'assistant', 'content' => $step['content'], 'tool_calls' => $step['tool_calls']];

            foreach ($step['tool_calls'] as $index => $toolCall) {
                $progress?->status('reading', self::TOOL_STATUS[$toolCall['function']['name'] ?? ''] ?? 'Читаю данные из 1С…');
                $result = $this->runTool($chat, $toolCall);
                $widget = $result['widget'] ?? $widget;
                $messages[] = [
                    'role' => 'tool',
                    'tool_call_id' => (string) ($toolCall['id'] ?? "call_{$round}_{$index}"),
                    'content' => mb_substr($result['text'], 0, self::TOOL_RESULT_LIMIT),
                ];
            }

            $progress?->status('thinking', 'Анализирую данные…');
        }

        return [self::EMPTY_ANSWER, $widget];
    }

    /**
     * @param  array{content: ?string, tool_calls: list<array<string, mixed>>}  $step
     * @param  list<array<string, mixed>>  $messages
     */
    private function finalAnswer(array $step, array $messages, Chat $chat, ?ChatMessageRequest $request, ?ChatProgress $progress, ?StreamedAnswer $answer): string
    {
        $text = (string) ($step['content'] ?? '');

        if (self::containsToolMarkup($text)) {
            $answer?->discard();
            $text = $this->answerWithoutTools($messages, $chat, $request, $progress);
        } else {
            $answer?->finish();
        }

        return $text === '' ? self::EMPTY_ANSWER : $text;
    }

    /**
     * The model tried to call a tool as plain text, so it is asked to answer from the data already collected.
     *
     * @param  list<array<string, mixed>>  $messages
     */
    private function answerWithoutTools(array $messages, Chat $chat, ?ChatMessageRequest $request, ?ChatProgress $progress): string
    {
        $messages[] = ['role' => 'system', 'content' => self::NO_TOOLS_NOTICE];
        $answer = $progress === null ? null : new StreamedAnswer($progress);
        $step = $this->deepSeek->complete($messages, [], $chat, $request, self::MAX_ROUNDS + 1, $answer === null ? null : $answer->push(...));
        $text = (string) ($step['content'] ?? '');

        if (self::containsToolMarkup($text)) {
            $answer?->discard();

            return '';
        }
        $answer?->finish();

        return $text;
    }

    /**
     * A tool mistake or a refusal from 1C goes back to the AI so it can correct the call.
     *
     * @param  array<string, mixed>  $toolCall
     * @return array{text: string, widget: ?array<string, mixed>}
     */
    private function runTool(Chat $chat, array $toolCall): array
    {
        $name = (string) ($toolCall['function']['name'] ?? '');
        $arguments = json_decode((string) ($toolCall['function']['arguments'] ?? '{}'), true);
        $started = hrtime(true);

        try {
            $result = $this->tools->execute($chat->integration, $name, is_array($arguments) ? $arguments : []);
            Log::info('tool.timing', [
                'chat_id' => $chat->id,
                'tool' => $name,
                'ms' => (int) ((hrtime(true) - $started) / 1_000_000),
                'result_chars' => mb_strlen($result['text']),
                'rows' => count($result['widget']['rows'] ?? []),
            ]);

            return $result;
        } catch (InvalidArgumentException $exception) {
            return ['text' => 'Ошибка вызова: '.$exception->getMessage(), 'widget' => null];
        } catch (OneCRejectedException $exception) {
            return ['text' => '1С отклонила запрос: '.$exception->getMessage().' Проверь имя объекта и условия отбора.', 'widget' => null];
        }
    }
}
