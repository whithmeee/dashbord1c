<?php

namespace App\Services\Documents;

use App\Exceptions\DocumentException;
use App\Services\OneCClient;

class ConfigurationProfiles
{
    public function __construct(
        private readonly AccountingProfile $accounting,
        private readonly UnfProfile $unf,
        private readonly ReconciliationWriter $reconciliation,
    ) {}

    public function entity(ConfigurationProfile $profile, string $type, array $schema): ?string
    {
        return match ($type) {
            'reconciliation' => $this->reconciliation->entity($profile->key(), $schema),
            StockTransfer::TYPE => StockTransfer::entity($profile->key(), $schema),
            default => $profile->entity($type, $schema),
        };
    }

    public function payload(ConfigurationProfile $profile, OneCClient $client, array $data, array $fields, array $refs): array
    {
        return $data['type'] === 'reconciliation'
            ? $this->reconciliation->payload($client, $profile->key(), $data, $fields, $refs)
            : $profile->payload($client, $data['type'], $data, $fields, $refs);
    }

    public function detect(array $schema): ConfigurationProfile
    {
        foreach ($this->all() as $profile) {
            if ($profile->supports($schema)) {
                return $profile;
            }
        }

        throw new DocumentException('Конфигурация этой базы 1С пока не поддерживается для загрузки документов.');
    }

    public function missing(array $schema): array
    {
        return array_values(array_diff($this->all()[0]->requiredEntities(), array_keys($schema)));
    }

    public function byKey(string $key): ConfigurationProfile
    {
        foreach ($this->all() as $profile) {
            if ($profile->key() === $key) {
                return $profile;
            }
        }

        throw new DocumentException('Профиль конфигурации не найден.');
    }

    private function all(): array
    {
        return [$this->accounting, $this->unf];
    }
}
