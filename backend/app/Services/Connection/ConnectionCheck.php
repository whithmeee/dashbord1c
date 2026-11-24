<?php

namespace App\Services\Connection;

final readonly class ConnectionCheck
{
    public const OK = 'ok';

    public const INFO = 'info';

    public const WARNING = 'warning';

    public const ERROR = 'error';

    public function __construct(
        public string $key,
        public string $level,
        public string $title,
        public string $message,
    ) {}

    /**
     * @return array{key: string, level: string, title: string, message: string}
     */
    public function toArray(): array
    {
        return ['key' => $this->key, 'level' => $this->level, 'title' => $this->title, 'message' => $this->message];
    }
}
