<?php

namespace Tests\Unit;

use App\Services\DeepSeekStream;
use App\Services\PushStream;
use PHPUnit\Framework\TestCase;

class DeepSeekStreamTest extends TestCase
{
    public function test_text_is_passed_on_as_soon_as_its_line_is_complete_even_when_pieces_split_lines_and_letters(): void
    {
        $pieces = [];
        $stream = new DeepSeekStream(function (string $piece) use (&$pieces): void {
            $pieces[] = $piece;
        });
        $body = $this->line(['id' => 'a', 'model' => 'm', 'choices' => [['delta' => ['content' => 'Выручка ']]]])
            .$this->line(['choices' => [['delta' => ['content' => 'выросла.']]]]);
        $cut = (int) strpos($body, 'ыручка') + 1;

        $stream->feed(substr($body, 0, $cut));
        $this->assertSame([], $pieces);

        $stream->feed(substr($body, $cut, 40));
        $stream->feed(substr($body, $cut + 40));

        $this->assertSame(['Выручка ', 'выросла.'], $pieces);
        $this->assertSame('Выручка выросла.', $stream->result()['content']);
    }

    public function test_tool_calls_are_assembled_from_fragments_and_usage_from_the_last_event(): void
    {
        $stream = new DeepSeekStream(fn (string $piece) => null);
        $call = fn (array $function, array $extra = []): string => $this->line(['id' => 'cmpl', 'choices' => [['delta' => ['tool_calls' => [['index' => 0] + $extra + ['function' => $function]]]]]]);

        $stream->feed($call(['name' => 'query_1c', 'arguments' => ''], ['id' => 'call_1']));
        $stream->feed($call(['arguments' => '{"entity":']));
        $stream->feed($call(['arguments' => '"X"}']));
        $stream->feed($this->line(['choices' => [['delta' => ['tool_calls' => [['index' => 1, 'id' => 'call_2', 'function' => ['name' => 'search_1c_schema', 'arguments' => '{}']]]]]]]));
        $stream->feed($this->line(['choices' => [], 'usage' => ['prompt_tokens' => 7, 'completion_tokens' => 2, 'total_tokens' => 9]]));
        $stream->feed("data: [DONE]\n\n");

        $result = $stream->result();

        $this->assertSame('', $result['content']);
        $this->assertSame([
            ['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'query_1c', 'arguments' => '{"entity":"X"}']],
            ['id' => 'call_2', 'type' => 'function', 'function' => ['name' => 'search_1c_schema', 'arguments' => '{}']],
        ], $result['tool_calls']);
        $this->assertSame(['id' => 'cmpl', 'usage' => ['prompt_tokens' => 7, 'completion_tokens' => 2, 'total_tokens' => 9]], $result['payload']);
        $this->assertNull($result['first_text_ms']);
    }

    public function test_noise_and_a_last_line_without_a_newline_are_handled(): void
    {
        $pieces = [];
        $stream = new DeepSeekStream(function (string $piece) use (&$pieces): void {
            $pieces[] = $piece;
        });

        $stream->feed(": keep-alive\n\nevent: x\ndata: {broken\n\n");
        $stream->feed(rtrim($this->line(['choices' => [['delta' => ['content' => 'Хвост']]]])));

        $this->assertSame([], $pieces);
        $this->assertSame('Хвост', $stream->result()['content']);
        $this->assertNotNull($stream->result()['first_text_ms']);
    }

    public function test_a_push_stream_hands_every_written_piece_to_its_callback_at_once(): void
    {
        $received = [];
        $sink = PushStream::open(function (string $piece) use (&$received): void {
            $received[] = $piece;
        });

        fwrite($sink, 'первый');
        $this->assertSame(['первый'], $received);

        fwrite($sink, 'второй');
        rewind($sink);
        fclose($sink);

        $this->assertSame(['первый', 'второй'], $received);
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function line(array $event): string
    {
        return 'data: '.json_encode($event, JSON_UNESCAPED_UNICODE)."\n\n";
    }
}
