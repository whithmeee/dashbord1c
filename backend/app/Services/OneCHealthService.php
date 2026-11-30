<?php

namespace App\Services;

use App\Models\Integration;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class OneCHealthService
{
    private const CATALOG_UNAVAILABLE = [400, 403, 404, 405, 501];

    private const TEMPORARY_FAILURE = [408, 500, 502, 503, 504];

    public const REASON_DISABLED = 'disabled';

    public const REASON_UNREACHABLE = 'unreachable';

    public function check(Collection $integrations): array
    {
        $ttl = (int) config('services.onec.health_cache_ttl');
        $results = [];
        $toProbe = [];

        foreach ($integrations as $integration) {
            if (! $integration->is_active) {
                $results[$integration->id] = $this->result(false, self::REASON_DISABLED);

                continue;
            }

            $cached = Cache::get($this->cacheKey($integration));
            if ($cached !== null) {
                $results[$integration->id] = $cached;

                continue;
            }

            $toProbe[] = $integration;
        }

        foreach ($this->probe($toProbe) as $id => $reachable) {
            $results[$id] = $this->result($reachable, $reachable ? null : self::REASON_UNREACHABLE);
            Cache::put($this->cacheKey($integrations->firstWhere('id', $id)), $results[$id], $ttl);
        }

        return $results;
    }

    public function isReachable(Integration $integration): bool
    {
        return $this->probe([$integration])[$integration->id];
    }

    private function probe(array $integrations): array
    {
        $urls = [];
        foreach ($integrations as $integration) {
            $urls[$integration->id] = rtrim($integration->odata_url, '/')
                .'/'.rawurlencode('Catalog_Контрагенты').'?$top=1&$select=Ref_Key&$format=json';
        }

        $responses = $this->request($integrations, $urls);
        $followUpUrls = [];
        foreach ($integrations as $integration) {
            $response = $responses[$integration->id];
            if ($response instanceof Response && in_array($response->status(), self::CATALOG_UNAVAILABLE, true)) {
                $followUpUrls[$integration->id] = rtrim($integration->odata_url, '/').'/?$format=json';
            } elseif ($response instanceof ConnectionException
                || ($response instanceof Response && in_array($response->status(), self::TEMPORARY_FAILURE, true))) {
                $followUpUrls[$integration->id] = $urls[$integration->id];
            }
        }

        $responses = array_replace($responses, $this->request($integrations, $followUpUrls));

        return array_map(
            fn (mixed $response): bool => $response instanceof Response && $response->successful(),
            $responses,
        );
    }

    private function request(array $integrations, array $urls): array
    {
        if ($urls === []) {
            return [];
        }

        $timeout = (int) config('services.onec.health_timeout');

        return Http::pool(function (Pool $pool) use ($integrations, $urls, $timeout): void {
            foreach ($integrations as $integration) {
                if (isset($urls[$integration->id])) {
                    $pool->as((string) $integration->id)
                        ->withBasicAuth($integration->login, $integration->password)
                        ->acceptJson()
                        ->connectTimeout($timeout)
                        ->timeout($timeout)
                        ->get($urls[$integration->id]);
                }
            }
        });
    }

    private function result(bool $active, ?string $reason): array
    {
        return [
            'status' => $active ? 'active' : 'inactive',
            'reason' => $reason,
            'checked_at' => now()->toIso8601String(),
        ];
    }

    private function cacheKey(Integration $integration): string
    {
        return "onec:health:{$integration->id}:{$integration->updated_at?->timestamp}";
    }
}
