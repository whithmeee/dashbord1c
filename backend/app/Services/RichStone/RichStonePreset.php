<?php

namespace App\Services\RichStone;

use App\Models\Integration;
use Illuminate\Support\Str;

class RichStonePreset
{
    public function matches(Integration $integration): bool
    {
        $companyId = (int) config('rich-stone.company_id');
        $integrationId = (int) config('rich-stone.integration_id');

        return $companyId > 0
            && $integrationId > 0
            && $companyId === (int) $integration->company_id
            && $integrationId === (int) $integration->id;
    }

    public function organizations(): array
    {
        $configured = json_decode((string) config('rich-stone.organizations'), true);

        return array_filter(is_array($configured) ? $configured : [], fn ($name, $id): bool => is_string($id)
            && Str::isUuid($id)
            && $id === strtolower($id)
            && is_string($name)
            && trim($name) !== '', ARRAY_FILTER_USE_BOTH);
    }
}
