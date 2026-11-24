<?php

namespace App\Services;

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
        $id = $client->integrationId();

        return $this->loaded[$id] ??= $this->cached($client, "onec:{$id}:schema");
    }

    public function refresh(OneCClient $client): array
    {
        $id = $client->integrationId();

        foreach (['schema', 'schema-refs', 'schema-warehouse-refs-v1', 'schema-enums-v1'] as $suffix) {
            Cache::forget("onec:{$id}:{$suffix}");
        }

        unset($this->loaded[$id]);

        return $this->load($client);
    }

    public function unitCatalogs(OneCClient $client): array
    {
        return $this->stored($client, 'schema-refs');
    }

    public function warehouseCatalogs(OneCClient $client): array
    {
        return $this->stored($client, 'schema-warehouse-refs-v1');
    }

    public function enumMembers(OneCClient $client, string $enum): ?array
    {
        return $this->stored($client, 'schema-enums-v1')[$enum] ?? null;
    }

    private function stored(OneCClient $client, string $suffix): array
    {
        $key = "onec:{$client->integrationId()}:{$suffix}";
        $stored = Cache::get($key);

        if (! is_string($stored)) {
            Cache::lock("{$key}:build", 300)->block(240, function () use ($client, $key): void {
                if (! is_string(Cache::get($key))) {
                    $this->build($client);
                }
            });
            $stored = Cache::get($key);
        }

        $decoded = is_string($stored) ? json_decode($stored, true) : null;

        return is_array($decoded) ? $decoded : [];
    }

    private function cached(OneCClient $client, string $key): array
    {
        $stored = Cache::get($key);
        if (is_string($stored)) {
            return $this->decode($stored);
        }

        return Cache::lock("{$key}:build", 300)->block(240, function () use ($client, $key): array {
            $stored = Cache::get($key);
            if (is_string($stored)) {
                return $this->decode($stored);
            }

            $index = $this->build($client);
            Cache::put($key, $this->encode($index), (int) config('services.onec.schema_cache_ttl'));

            return $index;
        });
    }

    private function build(OneCClient $client): array
    {
        $path = tempnam(sys_get_temp_dir(), 'onec-metadata');

        try {
            $client->downloadMetadata($path);
            $index = $this->parse($path);
            Cache::put(
                "onec:{$client->integrationId()}:schema-refs",
                (string) json_encode($this->references->read($path), JSON_UNESCAPED_UNICODE),
                (int) config('services.onec.schema_cache_ttl'),
            );
            Cache::put(
                "onec:{$client->integrationId()}:schema-warehouse-refs-v1",
                (string) json_encode($this->references->readWarehouses($path), JSON_UNESCAPED_UNICODE),
                (int) config('services.onec.schema_cache_ttl'),
            );
            Cache::put(
                "onec:{$client->integrationId()}:schema-enums-v1",
                (string) json_encode($this->enums->read($path), JSON_UNESCAPED_UNICODE),
                (int) config('services.onec.schema_cache_ttl'),
            );
        } finally {
            @unlink($path);
        }

        if ($index === []) {
            throw new OneCException('1С не отдала описание схемы данных.');
        }

        return $index;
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

        while ($reader->read()) {
            if ($reader->nodeType !== XMLReader::ELEMENT) {
                continue;
            }

            match ($reader->localName) {
                'EntityType' => $types[$current = (string) $reader->getAttribute('Name')] = [],
                'ComplexType', 'EntityContainer' => $current = null,
                'Property' => $current !== null
                    ? $types[$current][(string) $reader->getAttribute('Name')] = $this->shortType((string) $reader->getAttribute('Type'))
                    : null,
                'EntitySet' => $sets[(string) $reader->getAttribute('Name')] = $this->typeName((string) $reader->getAttribute('EntityType')),
                default => null,
            };
        }
        $reader->close();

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

    private function decode(string $stored): array
    {
        $decoded = json_decode((string) gzdecode((string) base64_decode($stored, true)), true);

        return is_array($decoded) ? $decoded : [];
    }
}
