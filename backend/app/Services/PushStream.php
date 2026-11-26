<?php

namespace App\Services;

use Closure;

/**
 * A write-only PHP stream that hands every written piece to a callback at once. Passed as the sink of an HTTP
 * request it receives the body as it arrives, while reading a response stream would wait for the whole body.
 */
final class PushStream
{
    private const PROTOCOL = 'pushstream';

    /** @var resource|null set by PHP when the stream is opened with a context */
    public $context;

    private ?Closure $push = null;

    /**
     * @param  Closure(string): void  $push
     * @return resource
     */
    public static function open(Closure $push)
    {
        if (! in_array(self::PROTOCOL, stream_get_wrappers(), true)) {
            stream_wrapper_register(self::PROTOCOL, self::class);
        }

        return fopen(self::PROTOCOL.'://body', 'w', false, stream_context_create([self::PROTOCOL => ['push' => $push]]));
    }

    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
    {
        $push = stream_context_get_options($this->context)[self::PROTOCOL]['push'] ?? null;
        $this->push = $push instanceof Closure ? $push : null;

        return $this->push !== null;
    }

    public function stream_write(string $data): int
    {
        ($this->push)($data);

        return strlen($data);
    }

    public function stream_read(int $count): string
    {
        return '';
    }

    public function stream_eof(): bool
    {
        return true;
    }

    public function stream_tell(): int
    {
        return 0;
    }

    public function stream_seek(int $offset, int $whence): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function stream_stat(): array
    {
        return [];
    }
}
