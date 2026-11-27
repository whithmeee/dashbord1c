<?php

namespace App\Services;

use App\Models\Integration;

class OneCDocumentLink
{
    private const PUBLICATION_SUFFIX = '~/odata/standard\.odata$~i';

    private const GUID = '/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/iD';

    public function document(Integration $integration, string $entity, string $refKey): ?string
    {
        if (! str_starts_with($entity, 'Document_')) {
            return null;
        }

        return $this->link($integration, 'Document.'.substr($entity, strlen('Document_')), $refKey);
    }

    public function counterparty(Integration $integration, string $refKey): ?string
    {
        return $this->link($integration, 'Catalog.Контрагенты', $refKey);
    }

    private function link(Integration $integration, string $entity, string $refKey): ?string
    {
        $publication = preg_replace(self::PUBLICATION_SUFFIX, '', rtrim($integration->odata_url, '/'), -1, $matched);

        if ($matched !== 1 || preg_match(self::GUID, $refKey) !== 1 || $refKey === '00000000-0000-0000-0000-000000000000') {
            return null;
        }

        $address = parse_url($publication);
        if (! isset($address['host']) || ! in_array(strtolower($address['scheme'] ?? ''), ['http', 'https'], true)
            || isset($address['user']) || isset($address['pass'])) {
            return null;
        }

        return $publication.'/#e1cib/data/'.$entity.'?ref='.$this->reference($refKey);
    }

    private function reference(string $guid): string
    {
        [$first, $second, $third, $fourth, $fifth] = explode('-', strtolower($guid));

        return $fourth.$fifth.$third.$second.$first;
    }
}
