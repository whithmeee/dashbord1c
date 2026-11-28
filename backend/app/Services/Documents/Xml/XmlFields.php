<?php

namespace App\Services\Documents\Xml;

use DOMElement;

final class XmlFields
{
    public static function child(?DOMElement $element, string ...$names): ?DOMElement
    {
        return self::children($element, ...$names)[0] ?? null;
    }

    public static function children(?DOMElement $element, string ...$names): array
    {
        $children = [];
        foreach ($element?->childNodes ?? [] as $child) {
            if ($child instanceof DOMElement && ($names === [] || in_array($child->localName, $names, true))) {
                $children[] = $child;
            }
        }

        return $children;
    }

    public static function value(?DOMElement $element, string ...$names): string
    {
        foreach ($names as $name) {
            $attribute = $element?->getAttribute($name) ?? '';
            $value = trim($attribute !== '' ? $attribute : (self::child($element, $name)?->textContent ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    public static function number(string $value): ?float
    {
        $value = str_replace([' ', "\u{00a0}", ','], ['', '', '.'], $value);

        return is_numeric($value) && is_finite((float) $value) ? (float) $value : null;
    }

    public static function date(string $value): string
    {
        if (preg_match('/^(\d{2})\.(\d{2})\.(\d{4})$/D', $value, $parts) === 1) {
            return checkdate((int) $parts[2], (int) $parts[1], (int) $parts[3]) ? "{$parts[3]}-{$parts[2]}-{$parts[1]}" : '';
        }

        return preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:$|T)/', $value, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? substr($value, 0, 10) : '';
    }

    public static function itemsKind(array $items): string
    {
        $types = array_column($items, 'line_type');
        if (in_array('services', $types, true)) {
            return in_array('goods', $types, true) || in_array(null, $types, true) ? 'mixed' : 'services';
        }

        return 'goods';
    }
}
