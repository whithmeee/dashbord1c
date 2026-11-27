<?php

namespace App\Services;

use App\Exceptions\OneCException;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;

final class SalesChanges
{
    private const LIMIT = 5;

    public static function amount(mixed $value): BigDecimal
    {
        try {
            $number = BigDecimal::of(str_replace(',', '.', trim((string) $value)));
        } catch (MathException) {
            throw new OneCException('1С вернула документ с некорректной суммой.');
        }

        return $number->getScale() < 2 ? $number->toScale(2) : $number;
    }

    public static function describe(BigDecimal $current, BigDecimal $previous): array
    {
        $delta = $current->minus($previous);

        return [
            'current_amount' => (string) $current,
            'previous_amount' => (string) $previous,
            'change_amount' => (string) $delta,
            'change_percent' => $previous->isZero() ? null : (string) $delta->multipliedBy(100)->dividedBy($previous->abs(), 2, RoundingMode::HalfUp),
        ];
    }

    public static function rank(array $current, array $previous, callable $names): array
    {
        $ranked = ['up' => [], 'down' => []];
        $zero = self::amount(0);
        foreach (array_keys($current + $previous) as $key) {
            $now = $current[$key] ?? $zero;
            $then = $previous[$key] ?? $zero;
            $order = $now->compareTo($then);
            if ($order !== 0) {
                $ranked[$order > 0 ? 'up' : 'down'][] = ['key' => $key, ...self::describe($now, $then)];
            }
        }

        foreach ($ranked as $direction => $rows) {
            usort($rows, function (array $left, array $right) use ($direction): int {
                $order = self::amount($left['change_amount'])->compareTo($right['change_amount']);

                return ($direction === 'up' ? -$order : $order) ?: strcmp($left['key'], $right['key']);
            });
            $ranked[$direction] = array_slice($rows, 0, self::LIMIT);
        }

        $labels = $names(array_column([...$ranked['up'], ...$ranked['down']], 'key'));

        return array_map(fn (array $rows): array => array_map(fn (array $row): array => $row + ['name' => $labels[$row['key']] ?? 'Неизвестно'], $rows), $ranked);
    }
}
