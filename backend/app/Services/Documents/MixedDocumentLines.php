<?php

namespace App\Services\Documents;

final class MixedDocumentLines
{
    public static function split(array $items): array
    {
        return [
            array_values(array_filter($items, fn (array $item): bool => ($item['line_type'] ?? null) === 'goods')),
            array_values(array_filter($items, fn (array $item): bool => ($item['line_type'] ?? null) === 'services')),
        ];
    }

    public static function issues(array $items): array
    {
        $issues = [];
        foreach ($items as $index => $item) {
            if (! in_array($item['line_type'] ?? null, ['goods', 'services'], true)) {
                $number = $index + 1;
                $issues[] = ['level' => 'error', 'field' => "items.{$index}.line_type", 'message' => "Выберите тип позиции {$number}: товар или услуга."];
            }
        }

        [$goods, $services] = self::split($items);
        if ($goods === [] || $services === []) {
            $issues[] = ['level' => 'error', 'field' => 'items', 'message' => 'Для смешанного документа нужна хотя бы одна товарная строка и одна строка услуги. Для однотипных строк выберите соответствующий вид документа.'];
        }

        return $issues;
    }
}
