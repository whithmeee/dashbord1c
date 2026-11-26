<?php

namespace App\Services;

use App\Exceptions\OneCException;
use App\Exceptions\OneCRejectedException;
use App\Models\Integration;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class OneCClient
{
    private const MAX_PAGES = 50;

    private const EMPTY_REF = '00000000-0000-0000-0000-000000000000';

    public function __construct(private readonly Integration $integration) {}

    public function fetchAll(string $entity, array $query = [], int $maxPages = self::MAX_PAGES, string $virtualTable = ''): array
    {
        $pageSize = (int) config('services.onec.page_size');
        $rows = [];

        for ($page = 0; $page < $maxPages; $page++) {
            $chunk = $this->fetchPage($entity, $query + [
                '$top' => $pageSize,
                '$skip' => $page * $pageSize,
            ], $virtualTable);

            array_push($rows, ...$chunk);

            if (count($chunk) < $pageSize) {
                return $rows;
            }
        }

        throw new OneCRejectedException("1С вернула слишком много записей для {$entity}, сузьте период или добавьте отбор.");
    }

    public function cacheKey(string $suffix): string
    {
        return $this->integration->onecCacheKey($suffix);
    }

    public function downloadMetadata(string $path): void
    {
        $url = rtrim($this->integration->odata_url, '/').'/$metadata';

        try {
            $response = $this->request()
                ->accept('application/xml')
                ->timeout((int) config('services.onec.metadata_timeout'))
                ->withOptions(['sink' => $path])
                ->get($url);
        } catch (ConnectionException $exception) {
            throw (new OneCException('Не удалось подключиться к 1С: '.$exception->getMessage(), 0, $exception))->duringRead('$metadata');
        }

        if ($response->failed()) {
            throw (new OneCException("1С ответила ошибкой {$response->status()} на запрос описания схемы.", $response->status()))->duringRead('$metadata');
        }
    }

    public function fetchOne(string $entity, array $query = []): ?array
    {
        return $this->fetchPage($entity, $query + ['$top' => 1, '$skip' => 0])[0] ?? null;
    }

    public function catalogNames(string $catalog): array
    {
        return Cache::remember(
            $this->cacheKey("catalog:{$catalog}"),
            (int) config('services.onec.reference_cache_ttl'),
            function () use ($catalog): array {
                $names = [];

                foreach ($this->fetchAll($catalog, ['$select' => 'Ref_Key,Description']) as $row) {
                    $names[$row['Ref_Key']] = (string) ($row['Description'] ?? '');
                }

                return $names;
            },
        );
    }

    /**
     * Adds the names the cached catalog does not know by asking the base for each missing record directly.
     *
     * @param  array<string, string>  $names
     * @param  list<string>  $keys
     * @return array<string, string>
     */
    public function completeNames(string $catalog, array $names, array $keys): array
    {
        foreach (array_unique($keys) as $key) {
            if (isset($names[$key]) || preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i', $key) !== 1) {
                continue;
            }

            try {
                $row = $this->fetchOne($catalog, ['$filter' => "Ref_Key eq guid'{$key}'", '$select' => 'Ref_Key,Description']);
            } catch (OneCException) {
                continue;
            }

            if ($row !== null) {
                $names[$key] = (string) ($row['Description'] ?? '');
            }
        }

        return $names;
    }

    public function resolveName(array $names, ?string $key): string
    {
        if ($key === null || $key === self::EMPTY_REF) {
            return 'Не указан';
        }

        return $names[$key] ?? 'Неизвестно';
    }

    public static function pingUrl(Integration $integration): string
    {
        return rtrim($integration->odata_url, '/').'/?$format=json';
    }

    public function isReachable(): bool
    {
        try {
            return $this->request()->get(self::pingUrl($this->integration))->successful();
        } catch (ConnectionException) {
            return false;
        }
    }

    private function fetchPage(string $entity, array $query, string $virtualTable = ''): array
    {
        $filter = (string) ($query['$filter'] ?? '');
        $lookup = match (true) {
            str_contains($filter, 'substringof(') => 'substring',
            str_contains($filter, 'Description eq ') => 'exact',
            $filter !== '' => 'filtered',
            default => 'unfiltered',
        };
        $url = rtrim($this->integration->odata_url, '/').'/'.rawurlencode($entity).$virtualTable
            .'?'.http_build_query($query + ['$format' => 'json'], '', '&', PHP_QUERY_RFC3986);

        $started = hrtime(true);

        try {
            $request = $this->request();
            if ($entity === 'Catalog_Организации') {
                $request->retry(2, 150, fn (Throwable $error): bool => $error instanceof RequestException
                    && $error->response->status() === 500, throw: false);
            }

            $response = $request->get($url);
        } catch (ConnectionException $exception) {
            Log::warning('onec.timing', ['entity' => $entity, 'lookup' => $lookup, 'ms' => (int) ((hrtime(true) - $started) / 1_000_000), 'status' => 'connection_error']);

            throw (new OneCException('Не удалось подключиться к 1С: '.$exception->getMessage(), 0, $exception))->duringRead($entity, $lookup);
        }

        Log::info('onec.timing', [
            'entity' => $entity,
            'lookup' => $lookup,
            'skip' => $query['$skip'] ?? 0,
            'rows' => count($response->json('value') ?? []),
            'bytes' => strlen($response->body()),
            'ms' => (int) ((hrtime(true) - $started) / 1_000_000),
            'status' => $response->status(),
        ]);

        if ($response->failed()) {
            $message = "1С ответила ошибкой {$response->status()} на запрос {$entity}.";
            $error = in_array($response->status(), [400, 404], true)
                ? new OneCRejectedException($message, $response->status())
                : new OneCException($message, $response->status());

            throw $error->duringRead($entity, $lookup);
        }

        return $response->json('value') ?? [];
    }

    public function fetchTop(string $entity, array $query, int $top): array
    {
        return $this->fetchPage($entity, $query + ['$top' => $top]);
    }

    public function create(string $entity, array $body): array
    {
        $url = rtrim($this->integration->odata_url, '/').'/'.rawurlencode($entity).'?$format=json';

        try {
            $response = $this->request()->asJson()->post($url, $body);
        } catch (ConnectionException $exception) {
            throw new OneCException('Не удалось подключиться к 1С: '.$exception->getMessage(), 0, $exception);
        }

        if ($response->failed()) {
            $reason = (new OneCErrorReason)->from($response);

            throw $response->status() < 500 && $response->status() !== 401 && $response->status() !== 403
                ? new OneCRejectedException("1С отклонила запись: {$reason}")
                : new OneCException("1С ответила ошибкой {$response->status()} при записи {$entity}.");
        }

        return (array) $response->json();
    }

    public function update(string $entity, string $refKey, array $body): void
    {
        $url = rtrim($this->integration->odata_url, '/').'/'.rawurlencode($entity)."(guid'{$refKey}')?\$format=json";

        try {
            $response = $this->request()->asJson()->patch($url, $body);
        } catch (ConnectionException $exception) {
            throw new OneCException('Не удалось подключиться к 1С: '.$exception->getMessage(), 0, $exception);
        }

        if ($response->failed()) {
            $reason = (new OneCErrorReason)->from($response);

            throw $response->status() < 500 && $response->status() !== 401 && $response->status() !== 403
                ? new OneCRejectedException("1С отклонила изменение: {$reason}")
                : new OneCException("1С ответила ошибкой {$response->status()} при изменении {$entity}.");
        }
    }

    private function request(): PendingRequest
    {
        return Http::withBasicAuth($this->integration->login, $this->integration->password)
            ->acceptJson()
            ->timeout((int) config('services.onec.timeout'));
    }
}
