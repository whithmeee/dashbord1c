<?php

namespace App\Services\Documents;

use App\Exceptions\DocumentException;

class ConfigurationProfiles
{
    public function __construct(
        private readonly AccountingProfile $accounting,
        private readonly UnfProfile $unf,
    ) {}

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
