<?php

namespace App\Services;

use App\Exceptions\OneCRejectedException;

class CounterpartyLegalTypes
{
    public const FIELD = 'ЮридическоеФизическоеЛицо';

    private const ENUM = 'ЮридическоеФизическоеЛицо';

    private const UNKNOWN_ITEM = 'не содержит элемент';

    private const FALLBACK_NAMES = [
        'legal' => ['ЮридическоеЛицо'],
        'individual' => ['ИндивидуальныйПредприниматель', 'ФизическоеЛицо'],
    ];

    private const PATTERNS = [
        'legal' => ['/^ЮридическоеЛицо$/u', '/^Юридическ(?!.*Нерезидент)/u'],
        'individual' => ['/^ИндивидуальныйПредприниматель$/u', '/Предпринимател/u', '/^ФизическоеЛицо$/u', '/^Физическ/u'],
    ];

    public function __construct(private readonly OneCSchemaIndex $schemaIndex) {}

    public static function classify(string $name): ?string
    {
        $name = trim($name);

        return match (true) {
            $name === '' => null,
            str_contains($name, 'Нерезидент') => 'other',
            str_contains($name, 'Предпринимател') => 'entrepreneur',
            str_starts_with($name, 'Физическ') => 'person',
            str_starts_with($name, 'Юридическ') => 'legal',
            default => 'other',
        };
    }

    /**
     * @return list<string>
     */
    public function names(OneCClient $client, string $type): array
    {
        $members = $this->schemaIndex->enumMembers($client, self::ENUM) ?? [];

        foreach (self::PATTERNS[$type] as $pattern) {
            $found = array_values(array_filter($members, fn (string $member): bool => preg_match($pattern, $member) === 1));

            if ($found !== []) {
                return [$found[0]];
            }
        }

        return self::FALLBACK_NAMES[$type];
    }

    /**
     * Sends the value the base itself lists for the type; when the base does not list its values, known names are tried until 1C accepts one.
     *
     * @template TResult
     *
     * @param  callable(string): TResult  $write
     * @return TResult
     *
     * @throws OneCRejectedException
     */
    public function submit(OneCClient $client, string $type, callable $write): mixed
    {
        $rejection = null;

        foreach ($this->names($client, $type) as $name) {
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
