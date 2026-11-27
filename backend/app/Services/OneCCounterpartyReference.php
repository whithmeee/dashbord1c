<?php

namespace App\Services;

final class OneCCounterpartyReference
{
    private const KEY = 'Контрагент_Key';

    private const REFERENCE = 'Контрагент';

    private const TYPE = 'Контрагент_Type';

    private const CATALOG_TYPE = 'StandardODATA.Catalog_Контрагенты';

    public static function fields(array $schema): array
    {
        return match (true) {
            isset($schema[self::KEY]) => [self::KEY],
            ($schema[self::REFERENCE] ?? null) === 'String' => [self::REFERENCE, self::TYPE],
            default => [],
        };
    }

    public static function key(array $row): string
    {
        $key = $row[self::KEY] ?? null;
        if (is_string($key)) {
            return $key;
        }

        $reference = $row[self::REFERENCE] ?? null;

        return ($row[self::TYPE] ?? null) === self::CATALOG_TYPE && is_string($reference) ? $reference : '';
    }
}
