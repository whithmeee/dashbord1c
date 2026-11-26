<?php

namespace App\Services;

use App\Models\Integration;

class OneCDocumentLink
{
    private const PUBLICATION_SUFFIX = '~/odata/standard\.odata$~i';

    private const GUID = '/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/iD';

    public function document(Integration $integration, string $entity, string $refKey): ?string
    {
        $publication = preg_replace(self::PUBLICATION_SUFFIX, '', rtrim($integration->odata_url, '/'), -1, $matched);

        if ($matched !== 1 || ! str_starts_with($entity, 'Document_') || preg_match(self::GUID, $refKey) !== 1) {
            return null;
        }

        return $publication.'/#e1cib/data/Document.'.substr($entity, strlen('Document_')).'?ref='.$this->reference($refKey);
    }

    private function reference(string $guid): string
    {
        [$first, $second, $third, $fourth, $fifth] = explode('-', strtolower($guid));

        return $fourth.$fifth.$third.$second.$first;
    }
}
