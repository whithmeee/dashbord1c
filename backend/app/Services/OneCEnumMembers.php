<?php

namespace App\Services;

use XMLReader;

class OneCEnumMembers
{
    /**
     * @return array<string, list<string>>
     */
    public function read(string $path): array
    {
        $reader = new XMLReader;
        if (! @$reader->open($path, null, LIBXML_NONET | LIBXML_COMPACT)) {
            return [];
        }

        $enums = [];
        $current = null;

        while ($reader->read()) {
            if ($reader->nodeType !== XMLReader::ELEMENT) {
                continue;
            }

            match ($reader->localName) {
                'EnumType' => $enums[$current = (string) $reader->getAttribute('Name')] = [],
                'EntityType', 'ComplexType', 'EntityContainer' => $current = null,
                'Member' => $current !== null ? $enums[$current][] = (string) $reader->getAttribute('Name') : null,
                default => null,
            };
        }
        $reader->close();

        return $enums;
    }
}
