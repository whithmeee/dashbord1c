<?php

namespace App\Services\Documents\Xml;

use App\Exceptions\DocumentException;
use DOMDocument;
use DOMElement;

final class XmlDocumentReader
{
    public static function isXml(string $filename): bool
    {
        return strtolower(pathinfo($filename, PATHINFO_EXTENSION)) === 'xml';
    }

    public function read(string $path): string
    {
        $source = file_get_contents($path);
        $document = $this->parse($source === false ? '' : $source);
        $document->encoding = 'UTF-8';

        return $document->saveXML($document->documentElement) ?: '';
    }

    public function parse(string $source): DOMDocument
    {
        $document = new DOMDocument;
        if ($source === '' || ! $document->loadXML($source, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NOBLANKS)) {
            throw new DocumentException('XML повреждён или имеет неподдерживаемую кодировку.');
        }
        if ($document->doctype !== null || ! $document->documentElement instanceof DOMElement) {
            throw new DocumentException('XML с DTD или объявлениями сущностей не поддерживается.');
        }

        return $document;
    }
}
