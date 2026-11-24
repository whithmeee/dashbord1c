<?php

namespace App\Services\Connection;

use App\Exceptions\OneCException;
use App\Services\OneCClient;

class ReadAccessProbe
{
    private const ORGANIZATIONS = 'Catalog_Организации';

    private const ORGANIZATION_SAMPLE = 50;

    private const CATALOGS = [
        self::ORGANIZATIONS => ['Организации', true, ''],
        'Catalog_Контрагенты' => ['Контрагенты', true, ''],
        'Catalog_Номенклатура' => ['Номенклатура', true, ''],
        'Catalog_ДоговорыКонтрагентов' => ['Договоры контрагентов', false, 'Договор не будет подставляться в документы.'],
    ];

    /**
     * @param  array<string, array<string, string>>  $schema
     * @return list<ConnectionCheck>
     */
    public function checks(OneCClient $client, array $schema): array
    {
        $checks = [];

        foreach (self::CATALOGS as $entity => [$title, $required, $consequence]) {
            $level = $required ? ConnectionCheck::ERROR : ConnectionCheck::WARNING;

            if (! isset($schema[$entity])) {
                $checks[] = new ConnectionCheck("read:{$entity}", $level, $title, trim("Справочник не опубликован в OData. {$consequence}"));

                continue;
            }

            try {
                $rows = $client->fetchTop($entity, $this->query($entity, $schema), $entity === self::ORGANIZATIONS ? self::ORGANIZATION_SAMPLE : 1);
            } catch (OneCException $exception) {
                $checks[] = new ConnectionCheck("read:{$entity}", $level, $title, trim($this->failure($exception).' '.$consequence));

                continue;
            }

            $checks[] = new ConnectionCheck("read:{$entity}", ConnectionCheck::OK, $title, 'Чтение разрешено.');

            if ($entity === self::ORGANIZATIONS) {
                $checks[] = $this->organizations($rows);
            }
        }

        return $checks;
    }

    /**
     * @param  array<string, array<string, string>>  $schema
     * @return array<string, string>
     */
    private function query(string $entity, array $schema): array
    {
        if ($entity !== self::ORGANIZATIONS) {
            return ['$select' => 'Ref_Key'];
        }

        return [
            '$select' => isset($schema[$entity]['ИНН']) ? 'Ref_Key,Description,ИНН' : 'Ref_Key,Description',
            '$filter' => 'DeletionMark eq false',
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function organizations(array $rows): ConnectionCheck
    {
        $title = 'Организации клиента';

        if ($rows === []) {
            return new ConnectionCheck('organizations', ConnectionCheck::WARNING, $title, 'В справочнике нет ни одной организации: по ним определяется, покупка это или продажа.');
        }

        $duplicates = $this->duplicatedTaxNumbers($rows);

        if ($duplicates === []) {
            return new ConnectionCheck('organizations', ConnectionCheck::OK, $title, 'Организаций в базе: '.count($rows).', повторов ИНН нет.');
        }

        return new ConnectionCheck('organizations', ConnectionCheck::WARNING, $title, 'Есть организации с одинаковым ИНН ('.implode(', ', $duplicates).'): при загрузке документов придётся выбирать нужную вручную.');
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<string>
     */
    private function duplicatedTaxNumbers(array $rows): array
    {
        $numbers = array_filter(array_map(fn (array $row): string => trim((string) ($row['ИНН'] ?? '')), $rows));
        $counts = array_count_values($numbers);

        return array_map('strval', array_keys(array_filter($counts, fn (int $count): bool => $count > 1)));
    }

    private function failure(OneCException $exception): string
    {
        return match ($exception->getCode()) {
            401 => 'Логин или пароль не подошли.',
            403 => 'У пользователя нет прав на чтение справочника.',
            404 => 'Справочник не отдаётся: он не опубликован в OData или нет прав.',
            default => $exception->getMessage(),
        };
    }
}
