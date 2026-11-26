<?php

namespace App\Services\Connection;

use App\Exceptions\DocumentException;
use App\Exceptions\OneCEmptyPublicationException;
use App\Exceptions\OneCException;
use App\Models\Integration;
use App\Services\Documents\ConfigurationProfile;
use App\Services\Documents\ConfigurationProfiles;
use App\Services\Documents\Kinds\DocumentKinds;
use App\Services\OneCClient;
use App\Services\OneCConfiguration;
use App\Services\OneCSchemaIndex;

class ConnectionInspector
{
    public function __construct(
        private readonly OneCSchemaIndex $schemaIndex,
        private readonly ConfigurationProfiles $profiles,
        private readonly ReadAccessProbe $reads,
    ) {}

    public function inspect(Integration $integration): array
    {
        $client = new OneCClient($integration);

        try {
            $schema = $this->schemaIndex->refresh($client);
        } catch (OneCEmptyPublicationException $exception) {
            return $this->report(null, [
                new ConnectionCheck('connection', ConnectionCheck::OK, 'Связь с 1С', 'Сервис OData ответил на запрос.'),
                new ConnectionCheck('publication', ConnectionCheck::ERROR, 'Публикация OData', $exception->getMessage()),
            ]);
        } catch (OneCException $exception) {
            return $this->report(null, [new ConnectionCheck('connection', ConnectionCheck::ERROR, 'Связь с 1С', $this->connectionFailure($exception))]);
        }

        $connection = new ConnectionCheck('connection', ConnectionCheck::OK, 'Связь с 1С', 'Схема данных получена, объектов: '.count($schema).'.');

        try {
            $profile = $this->profiles->detect($schema);
        } catch (DocumentException) {
            if (OneCConfiguration::detect($schema) === OneCConfiguration::Unf) {
                $configuration = OneCConfiguration::Unf;

                return $this->report(['key' => $configuration->value, 'label' => $configuration->label()], [
                    $connection,
                    new ConnectionCheck('configuration', ConnectionCheck::OK, 'Конфигурация', $configuration->label()),
                    ...$this->reads->checks($client, $schema),
                    ...$this->references($client),
                    new ConnectionCheck('write', ConnectionCheck::WARNING, 'Запись документов', 'Опубликуйте реквизиты документов и справочники, необходимые для записи в УНФ.'),
                ]);
            }

            $missing = implode(', ', $this->profiles->missing($schema));

            return $this->report(null, [
                $connection,
                new ConnectionCheck('configuration', ConnectionCheck::ERROR, 'Конфигурация', "Не распознана. Не опубликованы объекты: {$missing}."),
            ]);
        }

        return $this->report(['key' => $profile->key(), 'label' => $profile->label()], [
            $connection,
            new ConnectionCheck('configuration', ConnectionCheck::OK, 'Конфигурация', $profile->label()),
            $this->documents($profile, $schema),
            ...$this->reads->checks($client, $schema),
            ...$this->references($client),
            new ConnectionCheck('write', ConnectionCheck::INFO, 'Запись документов', 'Права на запись заранее не проверяются, чтобы не создавать лишних документов: это покажет первая загрузка. Документы создаются непроведёнными.'),
        ]);
    }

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

    private function references(OneCClient $client): array
    {
        return [
            $this->reference('units', 'Единицы измерения', $this->schemaIndex->unitCatalogs($client), 'Выбор единиц в документах будет недоступен.'),
            $this->reference('warehouses', 'Склады', $this->schemaIndex->warehouseCatalogs($client), 'Выбор склада в документах будет недоступен.'),
        ];
    }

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

    private function report(?array $configuration, array $checks): array
    {
        $levels = array_map(fn (ConnectionCheck $check): string => $check->level, $checks);

        return [
            'status' => match (true) {
                in_array(ConnectionCheck::ERROR, $levels, true) => ConnectionCheck::ERROR,
                in_array(ConnectionCheck::WARNING, $levels, true) => ConnectionCheck::WARNING,
                default => ConnectionCheck::OK,
            },
            'configuration' => $configuration,
            'checks' => array_map(fn (ConnectionCheck $check): array => $check->toArray(), $checks),
        ];
    }
}
