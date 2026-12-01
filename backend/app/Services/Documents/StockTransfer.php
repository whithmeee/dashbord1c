<?php

namespace App\Services\Documents;

use App\Exceptions\DocumentException;
use App\Services\OneCClient;
use Illuminate\Support\Facades\Cache;

final class StockTransfer
{
    public const TYPE = 'stock_transfer';

    private const MAP = [
        'accounting' => ['Document_ПеремещениеТоваров', 'Catalog_Склады', 'СкладОтправитель_Key', 'СкладПолучатель_Key', 'Товары', 'ПередачаМеждуСкладами'],
        'unf' => ['Document_ПеремещениеЗапасов', 'Catalog_СтруктурныеЕдиницы', 'СтруктурнаяЕдиница_Key', 'СтруктурнаяЕдиницаПолучатель_Key', 'Запасы', 'Перемещение'],
    ];

    public static function entity(string $profile, array $schema): ?string
    {
        [$entity, $catalog, $source, $destination, $part] = self::MAP[$profile];
        $header = $schema[$entity] ?? [];
        $rows = $schema["{$entity}_{$part}"] ?? [];

        return isset($schema[$catalog]['Ref_Key'], $schema[$catalog]['Description'],
            $header['Date'], $header['Posted'], $header['Организация_Key'], $header['ВидОперации'],
            $header[$source], $header[$destination], $rows['Номенклатура_Key'], $rows['Количество'])
            && ($header[$part] ?? null) === 'Collection' ? $entity : null;
    }

    public function apply(OneCClient $client, string $profile, array $schema, array $data, ?string $entity): array
    {
        $catalog = self::MAP[$profile][1];
        $organization = $data['buyer']['ref_key'] ?? null;
        $data['warehouses'] = $entity === null ? [] : $this->warehouses($client, $catalog, $schema[$catalog], $organization);
        $data['warehouse_mode'] = 'none';
        $names = array_column($data['warehouses'], 'name', 'key');

        foreach (['source', 'destination'] as $side) {
            $requested = $data['transfer']["{$side}_key"] ?? null;
            $name = $data['transfer']["{$side}_name"] ?? '';
            $key = $requested === null ? $this->findByName($names, $name) : (isset($names[$requested]) ? $requested : null);
            $data['transfer']["{$side}_key"] = $key;
            $data['transfer']["{$side}_name"] = $key === null ? $name : $names[$key];
        }

        return $data;
    }

    public static function issues(array $data): array
    {
        $issues = [];
        if (empty($data['buyer']['ref_key'])) {
            $issues['buyer'] = 'Укажите ИНН своей организации или выберите её запись в 1С.';
        }
        $source = $data['transfer']['source_key'] ?? null;
        $destination = $data['transfer']['destination_key'] ?? null;
        if ($source === null) {
            $issues['transfer.source_key'] = 'Выберите склад-отправитель из 1С.';
        }
        if ($destination === null) {
            $issues['transfer.destination_key'] = 'Выберите склад-получатель из 1С.';
        } elseif ($source === $destination) {
            $issues['transfer.destination_key'] = 'Склад-получатель должен отличаться от склада-отправителя.';
        }
        foreach ($data['items'] as $index => $item) {
            if (! is_finite((float) $item['quantity']) || $item['quantity'] <= 0 || ($item['line_type'] ?? null) === 'services') {
                $issues["items.{$index}.quantity"] = 'Для перемещения укажите товар и положительное количество в позиции '.($index + 1).'.';
            }
        }

        return array_map(
            fn (string $field, string $message): array => ['level' => 'error', 'field' => $field, 'message' => $message],
            array_keys($issues), $issues,
        );
    }

    public static function payload(string $profile, array $data, array $schema): array
    {
        if (self::issues($data) !== [] || $data['items'] === [] || empty($data['date'])) {
            throw new DocumentException('Проверьте организацию, склады, дату и позиции перемещения.');
        }

        [$entity, , $source, $destination, $part, $operation] = self::MAP[$profile];
        $rows = $schema["{$entity}_{$part}"];
        $header = $schema[$entity];
        $payload = [
            'Date' => $data['date'].'T00:00:00',
            'Posted' => false,
            'Организация_Key' => $data['buyer']['ref_key'],
            'ВидОперации' => $operation,
            $source => $data['transfer']['source_key'],
            $destination => $data['transfer']['destination_key'],
            $part => array_map(function (array $item, int $index) use ($rows): array {
                if (empty($item['ref_key'])) {
                    throw new DocumentException('Сопоставьте все товары перемещения с номенклатурой 1С.');
                }

                return array_intersect_key(array_filter([
                    'LineNumber' => (string) ($index + 1),
                    'Номенклатура_Key' => $item['ref_key'],
                    'Количество' => $item['quantity'],
                    'ЕдиницаИзмерения_Key' => $item['unit_key'] ?? null,
                    'ЕдиницаИзмерения' => isset($item['unit_type']) ? ($item['unit_key'] ?? null) : null,
                ], fn (mixed $value): bool => $value !== null), $rows)
                    + (isset($rows['ЕдиницаИзмерения'], $item['unit_key'], $item['unit_type'])
                        ? ['ЕдиницаИзмерения_Type' => $item['unit_type']] : []);
            }, $data['items'], array_keys($data['items'])),
        ];
        if (isset($header['Комментарий'])) {
            $payload['Комментарий'] = 'Создан ассистентом из файла (№ '.$data['number'].')';
        }

        return $payload;
    }

    private function warehouses(OneCClient $client, string $catalog, array $fields, ?string $organization): array
    {
        $filters = array_intersect_key([
            'DeletionMark' => 'DeletionMark eq false',
            'IsFolder' => 'IsFolder eq false',
            'Недействителен' => 'Недействителен eq false',
            'ТипСтруктурнойЕдиницы' => "ТипСтруктурнойЕдиницы eq 'Склад'",
        ], $fields);
        $query = ['$select' => 'Ref_Key,Description'.(isset($fields['Организация_Key']) ? ',Организация_Key' : '')];
        if ($filters !== []) {
            $query['$filter'] = implode(' and ', $filters);
        }
        $rows = Cache::remember(
            $client->cacheKey("stock-transfer-warehouses:{$catalog}"),
            (int) config('services.onec.reference_cache_ttl'),
            fn (): array => $client->fetchAll($catalog, $query),
        );

        $options = [];
        foreach ($rows as $row) {
            $owner = $row['Организация_Key'] ?? null;
            if (isset($row['Ref_Key'], $row['Description']) && ($organization === null || $owner === $organization
                || $owner === null || $owner === '00000000-0000-0000-0000-000000000000')) {
                $options[] = ['key' => $row['Ref_Key'], 'name' => $row['Description']];
            }
        }

        return $options;
    }

    private function findByName(array $names, string $name): ?string
    {
        if ($name === '') {
            return null;
        }

        $keys = array_keys(array_filter($names, fn (string $label): bool => mb_strtolower(trim($label)) === mb_strtolower($name)));

        return count($keys) === 1 ? $keys[0] : null;
    }
}
