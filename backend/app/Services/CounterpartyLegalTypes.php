<?php

namespace App\Services;

use App\Exceptions\OneCRejectedException;

class CounterpartyLegalTypes
{
    public const FIELD = 'ЮридическоеФизическоеЛицо';

    private const UNKNOWN_ITEM = 'не содержит элемент';

    private const NAMES = [
        'legal' => ['ЮридическоеЛицо'],
        'individual' => ['ИндивидуальныйПредприниматель', 'ФизическоеЛицо'],
    ];

    /**
     * @return list<string>
     */
    public function names(string $type): array
    {
        return self::NAMES[$type];
    }

    /**
     * Bases name the entrepreneur type differently, so each known name is tried until 1C accepts one.
     *
     * @template TResult
     *
     * @param  callable(string): TResult  $write
     * @return TResult
     *
     * @throws OneCRejectedException
     */
    public function submit(string $type, callable $write): mixed
    {
        $rejection = null;

        foreach ($this->names($type) as $name) {
            try {
                return $write($name);
            } catch (OneCRejectedException $exception) {
                if (! str_contains($exception->getMessage(), self::UNKNOWN_ITEM)) {
                    throw $exception;
                }

                $rejection = $exception;
            }
        }

        throw $rejection;
    }
}
