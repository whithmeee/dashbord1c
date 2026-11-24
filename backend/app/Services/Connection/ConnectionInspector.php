<?php

namespace App\Services\Connection;

use App\Exceptions\DocumentException;
use App\Exceptions\OneCException;
use App\Models\Integration;
use App\Services\Documents\ConfigurationProfile;
use App\Services\Documents\ConfigurationProfiles;
use App\Services\Documents\Kinds\DocumentKinds;
use App\Services\OneCClient;
use App\Services\OneCSchemaIndex;

class ConnectionInspector
{
    public function __construct(
        private readonly OneCSchemaIndex $schemaIndex,
        private readonly ConfigurationProfiles $profiles,
        private readonly ReadAccessProbe $reads,
    ) {}

    /**
     * Check what the base of a customer allows: connection, configuration, published objects and read rights.
     *
     * @return array{status: string, configuration: ?array{key: string, label: string}, checks: list<array<string, string>>}
     */
    public function inspect(Integration $integration): array
    {
        $client = new OneCClient($integration);

        try {
            $schema = $this->schemaIndex->refresh($client);
        } catch (OneCException $exception) {
            return $this->report(null, [new ConnectionCheck('connection', ConnectionCheck::ERROR, 'Связь с 1С', $this->connectionFailure($exception))]);
        }

        $connection = new ConnectionCheck('connection', ConnectionCheck::OK, 'Связь с 1С', 'Схема данных получена, объектов: '.count($schema).'.');

        try {
            $profile = $this->profiles->detect($schema);
        } catch (DocumentException) {
            $missing = implode(', ', $this->profiles->missing($schema));

            return $this->report(null, [
                $connection,
                new ConnectionCheck('configuration', ConnectionCheck::ERROR, 'Конфигурация', "Не распознана. Не опубликованы объекты: {$missing}."),
            ]);
        }

        return $this->report($profile, [
            $connection,
            new ConnectionCheck('configuration', ConnectionCheck::OK, 'Конфигурация', $profile->label()),
            $this->documents($profile, $schema),
            ...$this->reads->checks($client, $schema),
            ...$this->references($client),
            new ConnectionCheck('write', ConnectionCheck::INFO, 'Запись документов', 'Права на запись заранее не проверяются, чтобы не создавать лишних документов: это покажет первая загрузка. Документы создаются непроведёнными.'),
        ]);
    }

    /**
     * @param  array<string, array<string, string>>  $schema
     */
    private function documents(ConfigurationProfile $profile, array $schema): ConnectionCheck
    {
        $missing = [];

        foreach (DocumentKinds::all() as $kind) {
            if ($profile->entity($kind->key, $schema) === null) {
                $missing[] = $kind->label;
            }
        }

        if ($missing === []) {
            return new ConnectionCheck('documents', ConnectionCheck::OK, 'Виды документов', 'Опубликованы документы для всех видов: '.count(DocumentKinds::all()).'.');
        }

        return new ConnectionCheck('documents', ConnectionCheck::WARNING, 'Виды документов', 'Не опубликованы документы, поэтому недоступны виды: '.implode(', ', $missing).'.');
    }

    /**
     * @return list<ConnectionCheck>
     */
    private function references(OneCClient $client): array
    {
        return [
            $this->reference('units', 'Единицы измерения', $this->schemaIndex->unitCatalogs($client), 'Выбор единиц в документах будет недоступен.'),
            $this->reference('warehouses', 'Склады', $this->schemaIndex->warehouseCatalogs($client), 'Выбор склада в документах будет недоступен.'),
        ];
    }

    /**
     * @param  array<string, mixed>  $catalogs
     */
    private function reference(string $key, string $title, array $catalogs, string $consequence): ConnectionCheck
    {
        if ($catalogs === []) {
            return new ConnectionCheck($key, ConnectionCheck::WARNING, $title, "Справочник не опубликован или не найден в схеме. {$consequence}");
        }

        return new ConnectionCheck($key, ConnectionCheck::OK, $title, 'Справочник найден в схеме.');
    }

    private function connectionFailure(OneCException $exception): string
    {
        return match ($exception->getCode()) {
            401 => 'Логин или пароль не подошли. Проверьте учётные данные.',
            403 => 'У пользователя нет прав на доступ к OData.',
            404 => 'Адрес OData не найден: проверьте адрес публикации базы.',
            default => $exception->getMessage(),
        };
    }

    /**
     * @param  list<ConnectionCheck>  $checks
     * @return array{status: string, configuration: ?array{key: string, label: string}, checks: list<array<string, string>>}
     */
    private function report(?ConfigurationProfile $profile, array $checks): array
    {
        $levels = array_map(fn (ConnectionCheck $check): string => $check->level, $checks);

        return [
            'status' => match (true) {
                in_array(ConnectionCheck::ERROR, $levels, true) => ConnectionCheck::ERROR,
                in_array(ConnectionCheck::WARNING, $levels, true) => ConnectionCheck::WARNING,
                default => ConnectionCheck::OK,
            },
            'configuration' => $profile === null ? null : ['key' => $profile->key(), 'label' => $profile->label()],
            'checks' => array_map(fn (ConnectionCheck $check): array => $check->toArray(), $checks),
        ];
    }
}
