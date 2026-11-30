<?php

namespace App\Exceptions;

use RuntimeException;

class OneCException extends RuntimeException
{
    public const CONNECTION_MESSAGE = 'Не удалось подключиться к базе 1С. Попробуйте позже.';

    public ?string $odataEntity = null;

    public ?string $odataLookup = null;

    public function publicMessage(): string
    {
        return $this instanceof OneCRejectedException && $this->odataEntity === null
            ? $this->getMessage()
            : self::CONNECTION_MESSAGE;
    }

    public function duringRead(string $entity, ?string $lookup = null): static
    {
        $this->odataEntity = $entity;
        $this->odataLookup = $lookup;

        return $this;
    }
}
