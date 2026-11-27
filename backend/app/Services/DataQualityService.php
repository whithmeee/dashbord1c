<?php

namespace App\Services;

use App\Models\Integration;
use Illuminate\Support\Facades\Cache;
use Throwable;

class DataQualityService
{
    private const CACHE_SECONDS = 300;

    public function __construct(
        private readonly DataQualityInspector $inspector,
        private readonly OneCDocumentLink $links,
    ) {}

    public function forget(Integration $integration): void
    {
        Cache::forget($this->key($integration));
    }

    public function snapshot(Integration $integration, bool $refresh): DataQualitySnapshot
    {
        $key = $this->key($integration);
        if ($refresh) {
            Cache::forget($key);
        }

        $cached = Cache::get($key);
        if (is_array($cached)) {
            try {
                return DataQualitySnapshot::fromCacheArray($cached);
            } catch (Throwable) {
                Cache::forget($key);
            }
        } elseif ($cached !== null) {
            Cache::forget($key);
        }

        $snapshot = $this->inspector->inspect($integration);
        Cache::put($key, $snapshot->toCacheArray(), self::CACHE_SECONDS);

        return $snapshot;
    }

    public function issues(Integration $integration, bool $refresh, ?string $severity, ?string $category): array
    {
        $report = $this->snapshot($integration, $refresh)->issueList($severity, $category);
        $report['items'] = array_map(fn (array $issue): array => $issue + [
            'open_url' => $issue['entity'] === 'Catalog_Контрагенты'
                ? $this->links->counterparty($integration, $issue['object_id'])
                : null,
        ], $report['items']);

        return $report;
    }

    private function key(Integration $integration): string
    {
        return $integration->onecCacheKey('data-quality');
    }
}
