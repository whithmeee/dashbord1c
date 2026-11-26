<?php

namespace App\Services;

use App\Exceptions\OneCEmptyPublicationException;
use App\Exceptions\OneCException;
use Illuminate\Support\Facades\Cache;
use XMLReader;

class OneCSchemaIndex
{
    private array $loaded = [];

    public function __construct(
        private readonly OneCSchemaPolicy $policy,
        private readonly OneCReferenceCatalogs $references,
        private readonly OneCEnumMembers $enums,
    ) {}

    public function load(OneCClient $client): array
    {
        return $this->metadata($client)['schema'];
    }

    public function cachedConfiguration(OneCClient $client): ?OneCConfiguration
    {
        $key = $client->cacheKey('metadata');
        $metadata = $this->loaded[$key] ??= $this->readCache($key);

        return OneCConfiguration::detect($metadata['schema'] ?? []);
    }

    public function refresh(OneCClient $client): array
    {
        $key = $client->cacheKey('metadata');
        unset($this->loaded[$key]);

        $metadata = Cache::lock("{$key}:build", 300)->block(240, function () use ($client, $key): array {
            Cache::forget($key);

            return $this->buildAndCache($client, $key);
        });
        $this->loaded[$key] = $metadata;

        return $metadata['schema'];
    }

    public function unitCatalogs(OneCClient $client): array
    {
        return $this->metadata($client)['units'];
    }

    public function warehouseCatalogs(OneCClient $client): array
    {
        return $this->metadata($client)['warehouses'];
    }

    public function enumMembers(OneCClient $client, string $enum): ?array
    {
        return $this->metadata($client)['enums'][$enum] ?? null;
    }

    private function metadata(OneCClient $client): array
    {
        $key = $client->cacheKey('metadata');

        return $this->loaded[$key] ??= $this->cached($client, $key);
    }

    private function cached(OneCClient $client, string $key): array
    {
        $metadata = $this->readCache($key);
        if ($metadata !== null) {
            return $metadata;
        }

        return Cache::lock("{$key}:build", 300)->block(
            240,
            fn (): array => $this->readCache($key) ?? $this->buildAndCache($client, $key),
        );
    }

    private function buildAndCache(OneCClient $client, string $key): array
    {
        $path = tempnam(sys_get_temp_dir(), 'onec-metadata');

        try {
            $client->downloadMetadata($path);
            $schema = $this->parse($path);
            if ($schema === []) {
                throw new OneCEmptyPublicationException('В публикации OData нет доступных объектов. Проверьте состав стандартного интерфейса OData и права пользователя 1С.');
            }

            $metadata = [
                'schema' => $schema,
                'units' => $this->references->read($path),
                'warehouses' => $this->references->readWarehouses($path),
                'enums' => $this->enums->read($path),
            ];
            Cache::put($key, $this->encode($metadata), (int) config('services.onec.schema_cache_ttl'));
        } finally {
            @unlink($path);
        }

        return $metadata;
    }

    private function parse(string $path): array
    {
        $reader = new XMLReader;
        if (! $reader->open($path, null, LIBXML_NONET | LIBXML_COMPACT)) {
            throw new OneCException('Не удалось прочитать описание схемы 1С.');
        }

        $types = [];
        $sets = [];
        $current = null;
        $hasContainer = false;

        while ($reader->read()) {
            if ($reader->nodeType !== XMLReader::ELEMENT) {
                continue;
            }

            if ($reader->localName === 'EntityContainer') {
                $hasContainer = true;
                $current = null;

                continue;
            }

            match ($reader->localName) {
                'EntityType' => $types[$current = (string) $reader->getAttribute('Name')] = [],
                'ComplexType' => $current = null,
                'Property' => $current !== null
                    ? $types[$current][(string) $reader->getAttribute('Name')] = $this->shortType((string) $reader->getAttribute('Type'))
                    : null,
                'EntitySet' => $sets[(string) $reader->getAttribute('Name')] = $this->typeName((string) $reader->getAttribute('EntityType')),
                default => null,
            };
        }
        $reader->close();

        if (! $hasContainer) {
            throw new OneCException('1С вернула некорректное описание схемы OData.');
        }

        return $this->allowed($types, $sets);
    }

    private function allowed(array $types, array $sets): array
    {
        $index = [];

        foreach ($sets as $set => $type) {
            if (! $this->policy->entityAllowed($set) || ! isset($types[$type])) {
                continue;
            }
            $index[$set] = array_filter(
                $types[$type],
                fn (string $kind, string $field): bool => $this->policy->fieldAllowed($field),
                ARRAY_FILTER_USE_BOTH,
            );
        }

        return $index;
    }

    private function typeName(string $qualified): string
    {
        $position = strrpos($qualified, '.');

        return $position === false ? $qualified : substr($qualified, $position + 1);
    }

    private function shortType(string $type): string
    {
        return str_starts_with($type, 'Edm.') ? substr($type, 4) : 'Collection';
    }

    private function encode(array $index): string
    {
        return base64_encode((string) gzencode((string) json_encode($index, JSON_UNESCAPED_UNICODE)));
    }

    private function readCache(string $key): ?array
    {
        $stored = Cache::get($key);
        if (! is_string($stored)) {
            return null;
        }

        $compressed = base64_decode($stored, true);
        $json = $compressed === false ? false : @gzdecode($compressed);
        $decoded = $json === false ? null : json_decode($json, true);

        return isset($decoded['schema'], $decoded['units'], $decoded['warehouses'], $decoded['enums']) ? $decoded : null;
    }
}
