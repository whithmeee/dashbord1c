<?php

namespace App\Services;

use App\Exceptions\OneCException;
use App\Exceptions\OneCRejectedException;
use App\Models\Integration;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class OneCPages
{
    public function __construct(private readonly Integration $integration) {}

    /**
     * @param  array<string, mixed>  $query
     * @return list<array<string, mixed>>
     */
    public function all(string $entity, array $query, int $maxPages, string $virtualTable = '', ?int $pageSize = null): array
    {
        $pageSize ??= $this->pageSize();
        $query = $this->ordered($entity, $query, $virtualTable);
        $rows = [];

        for ($page = 0; $page < $maxPages; $page++) {
            $chunk = $this->page($entity, $query + ['$top' => $pageSize, '$skip' => $page * $pageSize], $virtualTable);

            array_push($rows, ...$chunk);

            if (count($chunk) < $pageSize) {
                return $rows;
            }
        }

        throw $this->tooMany($entity);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<array<string, mixed>>
     */
    public function page(string $entity, array $query, string $virtualTable = ''): array
    {
        $started = hrtime(true);

        try {
            $request = $this->configure(Http::acceptJson());
            if ($entity === 'Catalog_Организации') {
                $request->retry(2, 150, fn (Throwable $error): bool => $error instanceof RequestException
                    && $error->response->status() === 500, throw: false);
            }

            $result = $request->get($this->url($entity, $query, $virtualTable));
        } catch (ConnectionException $exception) {
            $result = $exception;
        }

        return $this->rows($result, $entity, $query, $started);
    }

    /**
     * Reads several independent selections at once, a few requests at a time; each is read page by page
     * until a short page. The rows come back in the order of the selections.
     *
     * @param  array<int, array<string, mixed>>  $queries
     * @return array<int, list<array<string, mixed>>>
     */
    public function windows(string $entity, array $queries, int $maxPages, int $concurrency): array
    {
        $size = $this->pageSize();
        $queries = array_map(fn (array $query): array => $this->ordered($entity, $query, ''), $queries);
        $results = array_fill_keys(array_keys($queries), []);
        $pending = array_fill_keys(array_keys($queries), 0);

        while ($pending !== []) {
            $started = hrtime(true);
            $responses = Http::pool(function (Pool $pool) use ($entity, $queries, $pending, $size): void {
                foreach ($pending as $window => $page) {
                    $this->configure($pool->as((string) $window))->get($this->url($entity, $queries[$window] + ['$top' => $size, '$skip' => $page * $size]));
                }
            }, max(1, $concurrency));

            foreach ($pending as $window => $page) {
                $rows = $this->rows($responses[$window], $entity, $queries[$window] + ['$skip' => $page * $size], $started);
                $results[$window] = array_merge($results[$window], $rows);

                if (count($rows) < $size) {
                    unset($pending[$window]);
                } elseif ($page + 1 >= $maxPages) {
                    throw $this->tooMany($entity);
                } else {
                    $pending[$window] = $page + 1;
                }
            }
        }

        return $results;
    }

    /**
     * @param  Response|Throwable  $result
     * @param  array<string, mixed>  $query
     * @return list<array<string, mixed>>
     */
    private function rows(mixed $result, string $entity, array $query, int $started): array
    {
        $lookup = $this->lookup($query);
        $elapsed = (int) ((hrtime(true) - $started) / 1_000_000);

        if (! $result instanceof Response) {
            Log::warning('onec.timing', ['entity' => $entity, 'lookup' => $lookup, 'ms' => $elapsed, 'status' => 'connection_error']);

            throw (new OneCException('Не удалось подключиться к 1С: '.$result->getMessage(), 0, $result))->duringRead($entity, $lookup);
        }

        Log::info('onec.timing', [
            'entity' => $entity,
            'lookup' => $lookup,
            'skip' => $query['$skip'] ?? 0,
            'rows' => count($result->json('value') ?? []),
            'bytes' => strlen($result->body()),
            'ms' => $elapsed,
            'status' => $result->status(),
        ]);

        if ($result->failed()) {
            $message = "1С ответила ошибкой {$result->status()} на запрос {$entity}.";
            $error = in_array($result->status(), [400, 404], true)
                ? new OneCRejectedException($message, $result->status())
                : new OneCException($message, $result->status());

            throw $error->duringRead($entity, $lookup);
        }

        return $result->json('value') ?? [];
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function ordered(string $entity, array $query, string $virtualTable): array
    {
        if ($virtualTable !== '' || isset($query['$orderby']) || ! preg_match('/^(Catalog|Document)_/u', $entity)) {
            return $query;
        }

        return $query + ['$orderby' => 'Ref_Key'];
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function lookup(array $query): string
    {
        $filter = (string) ($query['$filter'] ?? '');

        return match (true) {
            str_contains($filter, 'substringof(') => 'substring',
            str_contains($filter, 'Description eq ') => 'exact',
            $filter !== '' => 'filtered',
            default => 'unfiltered',
        };
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function url(string $entity, array $query, string $virtualTable = ''): string
    {
        return rtrim($this->integration->odata_url, '/').'/'.rawurlencode($entity).$virtualTable
            .'?'.http_build_query($query + ['$format' => 'json'], '', '&', PHP_QUERY_RFC3986);
    }

    private function configure(PendingRequest $request): PendingRequest
    {
        return $request->withBasicAuth($this->integration->login, $this->integration->password)
            ->acceptJson()
            ->timeout((int) config('services.onec.timeout'));
    }

    private function pageSize(): int
    {
        return (int) config('services.onec.page_size');
    }

    private function tooMany(string $entity): OneCRejectedException
    {
        return new OneCRejectedException("1С вернула слишком много записей для {$entity}, сузьте период или добавьте отбор.");
    }
}
