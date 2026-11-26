<?php

namespace App\Services;

use Closure;

/**
 * Assembles a chat completion from its server-sent event stream. Pieces of the stream are fed in as they arrive,
 * every piece of answer text goes to the callback at once and the whole message is what a normal response would carry.
 */
final class DeepSeekStream
{
    private string $buffer = '';

    private string $content = '';

    /** @var array<int, array<string, mixed>> */
    private array $calls = [];

    /** @var array<string, mixed> */
    private array $payload = [];

    private ?int $firstTextMs = null;

    private readonly int $started;

    /**
     * @param  Closure(string): void  $onText
     */
    public function __construct(private readonly Closure $onText)
    {
        $this->started = hrtime(true);
    }

    public function feed(string $piece): void
    {
        $this->buffer .= $piece;

        while (($end = strpos($this->buffer, "\n")) !== false) {
            $line = trim(substr($this->buffer, 0, $end));
            $this->buffer = substr($this->buffer, $end + 1);
            $this->line($line);
        }
    }

    /**
     * @return array{content: string, tool_calls: list<array<string, mixed>>, payload: array<string, mixed>, first_text_ms: ?int}
     */
    public function result(): array
    {
        $this->line(trim($this->buffer));
        $this->buffer = '';
        ksort($this->calls);

        return [
            'content' => $this->content,
            'tool_calls' => array_values($this->calls),
            'payload' => $this->payload,
            'first_text_ms' => $this->firstTextMs,
        ];
    }

    private function line(string $line): void
    {
        if (! str_starts_with($line, 'data:')) {
            return;
        }

        $event = json_decode(trim(substr($line, 5)), true);
        if (! is_array($event)) {
            return;
        }

        $this->payload = array_filter([
            'id' => $event['id'] ?? $this->payload['id'] ?? null,
            'model' => $event['model'] ?? $this->payload['model'] ?? null,
            'usage' => $event['usage'] ?? $this->payload['usage'] ?? null,
        ], fn (mixed $value): bool => $value !== null);

        $delta = $event['choices'][0]['delta'] ?? [];
        $text = (string) ($delta['content'] ?? '');

        if ($text !== '') {
            $this->firstTextMs ??= (int) ((hrtime(true) - $this->started) / 1_000_000);
            $this->content .= $text;
            ($this->onText)($text);
        }

        foreach ((array) ($delta['tool_calls'] ?? []) as $fragment) {
            $this->merge((array) $fragment);
        }
    }

    /**
     * @param  array<string, mixed>  $fragment
     */
    private function merge(array $fragment): void
    {
        $index = (int) ($fragment['index'] ?? 0);
        $this->calls[$index] ??= ['id' => null, 'type' => 'function', 'function' => ['name' => '', 'arguments' => '']];

        if (isset($fragment['id'])) {
            $this->calls[$index]['id'] = $fragment['id'];
        }

        $this->calls[$index]['function']['name'] .= (string) ($fragment['function']['name'] ?? '');
        $this->calls[$index]['function']['arguments'] .= (string) ($fragment['function']['arguments'] ?? '');
    }
}
