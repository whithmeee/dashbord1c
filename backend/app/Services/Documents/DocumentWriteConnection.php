<?php

namespace App\Services\Documents;

use App\Exceptions\DocumentException;
use App\Models\DocumentDraft;
use App\Models\Integration;

final class DocumentWriteConnection
{
    public static function active(DocumentDraft $draft): Integration
    {
        $integration = $draft->integration()->first();
        if (! $integration?->is_active) {
            throw new DocumentException('Подключение к базе 1С отключено. Включите его перед записью.');
        }

        return $integration;
    }

    public static function baseFingerprint(Integration $integration): string
    {
        return hash('sha256', rtrim($integration->odata_url, '/'));
    }
}
