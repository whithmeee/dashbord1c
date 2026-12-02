<?php

namespace App\Services;

use App\Exceptions\OneCException;
use App\Exceptions\OneCRejectedException;
use App\Models\Integration;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class OneCClient
{
    private const MAX_PAGES = 50;

    private const EMPTY_REF = '00000000-0000-0000-0000-000000000000';

    public function __construct(private readonly Integration $integration, private readonly ?Closure $guardCreate = null) {}

    private ?OneCPages $pages = null;

    public function fetchAll(string $entity, array $query = [], int $maxPages = self::MAX_PAGES, string $virtualTable = '', ?int $pageSize = null): array
    {
        return $this->pages()->all($entity, $query, $maxPages, $virtualTable, $pageSize);
    }

    public function fetchBounded(string $entity, array $query, int $limit, int $timeout): ?array
    {
        return $this->pages()->bounded($entity, $query, $limit, $timeout);
    }

    public function fetchWindows(string $entity, array $queries, int $maxPages, int $concurrency): array
    {
        return $this->pages()->windows($entity, $queries, $maxPages, $concurrency);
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
        return $this->pages()->page($entity, $query + ['$top' => 1, '$skip' => 0])[0] ?? null;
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

    public function resolveName(array $names, ?string $key): string
    {
        if ($key === null || $key === self::EMPTY_REF) {
            return 'Не указан';
        }

        return $names[$key] ?? 'Неизвестно';
    }

    public function fetchTop(string $entity, array $query, int $top): array
    {
        return $this->pages()->page($entity, $query + ['$top' => $top]);
    }

    public function create(string $entity, array $body): array
    {
        $send = fn (): array => $this->post($entity, $body);

        return $this->guardCreate === null ? $send() : ($this->guardCreate)($entity, $send);
    }

    private function post(string $entity, array $body): array
    {
        $url = rtrim($this->integration->odata_url, '/').'/'.rawurlencode($entity).'?$format=json';

        try {
            $request = $this->request()->asJson();
            if ($this->guardCreate !== null) {
                $request->withoutRedirecting();
            }
            $response = $request->post($url, $body);
        } catch (ConnectionException $exception) {
            throw new OneCException('Не удалось подключиться к 1С: '.$exception->getMessage(), 0, $exception);
        }

        if ($response->failed()) {
            $reason = (new OneCErrorReason)->from($response);

            throw $response->status() < 500 && $response->status() !== 401 && $response->status() !== 403
                ? new OneCRejectedException("1С отклонила запись: {$reason}", $response->status())
                : new OneCException("1С ответила ошибкой {$response->status()} при записи {$entity}.", $response->status());
        }

        return $this->guardCreate === null || $response->successful() ? (array) $response->json() : [];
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

    private function pages(): OneCPages
    {
        return $this->pages ??= new OneCPages($this->integration);
    }

    private function request(): PendingRequest
    {
        return Http::withBasicAuth($this->integration->login, $this->integration->password)
            ->acceptJson()
            ->timeout((int) config('services.onec.timeout'));
    }
}
