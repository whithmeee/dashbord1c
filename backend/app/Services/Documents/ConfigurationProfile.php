<?php

namespace App\Services\Documents;

use App\Services\OneCClient;

interface ConfigurationProfile
{
    public function key(): string;

    public function label(): string;

    public function requiredEntities(): array;

    public function supports(array $schema): bool;

    public function entity(string $type, array $schema): ?string;

    public function payload(OneCClient $client, string $type, array $data, array $fields, array $refs): array;
}
