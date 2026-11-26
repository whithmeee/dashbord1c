<?php

namespace App\Services;

use Closure;

final class ChatProgress
{
    /**
     * @param  Closure(string, array<string, mixed>): void  $emit  receives an event name and its data
     */
    public function __construct(private readonly Closure $emit) {}

    public function status(string $stage, string $label): void
    {
        ($this->emit)('status', ['stage' => $stage, 'label' => $label]);
    }

    public function text(string $piece): void
    {
        ($this->emit)('delta', ['text' => $piece]);
    }

    public function reset(): void
    {
        ($this->emit)('reset', []);
    }
}
