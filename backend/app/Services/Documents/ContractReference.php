<?php

namespace App\Services\Documents;

use App\Services\Documents\Xml\XmlDocumentReader;

class ContractReference
{
    public function read(string $text, array $existing, string $filename = ''): array
    {
        if (XmlDocumentReader::isXml($filename)) {
            return $existing;
        }

        if (preg_match('/\bдоговор(?:а|у|ом|е)?(?:\s+[\p{L}-]+){0,3}\s*№\s*([\p{L}\p{N}][\p{L}\p{N}\/._\-–—]{0,99})(?:\s+от\s+(\d{2})\.(\d{2})\.(\d{4}))?/iu', $text, $parts) !== 1) {
            return $existing;
        }

        $date = isset($parts[4]) && checkdate((int) $parts[3], (int) $parts[2], (int) $parts[4])
            ? "{$parts[4]}-{$parts[3]}-{$parts[2]}"
            : (($existing['number'] ?? '') === $parts[1] ? $existing['date'] ?? '' : '');

        return ['number' => $parts[1], 'date' => $date] + $existing;
    }
}
