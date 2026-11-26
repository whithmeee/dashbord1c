<?php

namespace App\Services;

final class StreamedAnswer
{
    private const OPENING_CHARACTERS = 24;

    private string $text = '';

    private bool $shown = false;

    private bool $leaking = false;

    public function __construct(private readonly ChatProgress $progress) {}

    /**
     * Text reaches the user only after it has proved to be an answer: the model sometimes writes a tool call
     * as plain text and that markup must never be shown.
     */
    public function push(string $piece): void
    {
        $this->text .= $piece;

        if ($this->leaking) {
            return;
        }

        if (ChatConversation::containsToolMarkup($this->text)) {
            $this->leaking = true;

            return;
        }

        if ($this->shown) {
            $this->progress->text($piece);
        } elseif (mb_strlen($this->text) >= self::OPENING_CHARACTERS) {
            $this->shown = true;
            $this->progress->text($this->text);
        }
    }

    public function finish(): void
    {
        if (! $this->shown && ! $this->leaking && $this->text !== '') {
            $this->shown = true;
            $this->progress->text($this->text);
        }
    }

    public function discard(): void
    {
        if ($this->shown) {
            $this->progress->reset();
            $this->shown = false;
        }
    }
}
