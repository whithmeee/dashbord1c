<?php

namespace App\Services\OrderAnalytics;

use App\Exceptions\OneCException;
use App\Services\OneCClient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

final class UnfOrderData
{
    public const ORDERS = 'Document_ЗаказПокупателя';

    public const STATUSES = 'Catalog_СостоянияЗаказовПокупателей';

    public const DEPARTMENTS = 'Catalog_СтруктурныеЕдиницы';

    public const MANAGERS = 'Catalog_Сотрудники';

    public const PRODUCTS = 'Catalog_Номенклатура';

    public const POSTED = 'Posted eq true and DeletionMark eq false';

    public const EMPTY_KEY = '00000000-0000-0000-0000-000000000000';

    public const PAGE_SIZE = 48;

    public function manufacturer(OneCClient $client, string $name): ?string
    {
        $escaped = str_replace("'", "''", $name);
        $match = $client->fetchTop('Catalog_Контрагенты', [
            '$select' => 'Ref_Key',
            '$filter' => "DeletionMark eq false and Description eq '{$escaped}'",
            '$orderby' => 'Ref_Key',
        ], 2);

        return count($match) === 1 && Str::isUuid($match[0]['Ref_Key'] ?? '') ? $match[0]['Ref_Key'] : null;
    }

    public function orders(OneCClient $client, CarbonImmutable $from, CarbonImmutable $to, string $currency, int $offset): array
    {
        $begin = $from->toDateString().'T00:00:00';
        $end = $to->addDay()->toDateString().'T00:00:00';
        $rows = $client->fetchTop(self::ORDERS, [
            '$select' => 'Ref_Key,Date,Number,СуммаДокумента,СостояниеЗаказа,СтруктурнаяЕдиницаПродажи_Key,Ответственный_Key',
            '$filter' => "DeletionMark eq false and ВидОперации eq 'ЗаказНаПродажу'"
                ." and Date ge datetime'{$begin}' and Date lt datetime'{$end}' and ВалютаДокумента_Key eq guid'{$currency}'",
            '$orderby' => 'Date desc,Ref_Key',
            '$skip' => $offset,
        ], self::PAGE_SIZE);

        foreach ($rows as $row) {
            if (! Str::isUuid($row['Ref_Key'] ?? '')) {
                throw new OneCException('1С вернула заказ покупателя без корректного идентификатора.');
            }
        }

        return array_column($rows, null, 'Ref_Key');
    }

    public function linked(
        OneCClient $client,
        string $entity,
        string $field,
        array $keys,
        string $select,
        string $filter = '',
        string $order = 'Ref_Key',
        ?string $referenceType = null,
    ): array {
        $keys = array_values(array_filter(array_unique($keys), fn (string $key): bool => $key !== self::EMPTY_KEY && Str::isUuid($key)));
        if ($keys === []) {
            return [];
        }

        $queries = [];
        foreach (array_chunk($keys, 6) as $chunk) {
            $matches = implode(' or ', array_map(
                fn (string $key): string => $referenceType === null
                    ? "{$field} eq guid'{$key}'"
                    : "{$field} eq cast(guid'{$key}', '{$referenceType}')",
                $chunk,
            ));
            $queries[] = [
                '$select' => $select,
                '$filter' => $filter === '' ? $matches : "({$matches}) and {$filter}",
                '$orderby' => $order,
            ];
        }

        return array_merge(...$client->fetchWindows($entity, $queries, 25, 4));
    }
}
