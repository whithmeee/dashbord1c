<?php

namespace App\Exceptions;

use RuntimeException;

class OneCException extends RuntimeException
{
    public ?string $odataEntity = null;

    public ?string $odataLookup = null;

    public function duringRead(string $entity, ?string $lookup = null): static
    {
        $this->odataEntity = $entity;
        $this->odataLookup = $lookup;

        return $this;
    }
}
