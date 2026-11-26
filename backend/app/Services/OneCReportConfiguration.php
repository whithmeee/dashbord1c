<?php

namespace App\Services;

use App\Exceptions\OneCException;
use App\Exceptions\OneCRejectedException;
use Closure;

class OneCReportConfiguration
{
    public function __construct(private readonly OneCSchemaIndex $schema) {}

    public function read(OneCClient $client, Closure $accounting, Closure $unf): ?array
    {
        $configuration = $this->schema->cachedConfiguration($client);
        if ($configuration === OneCConfiguration::Unf) {
            return $unf();
        }

        try {
            return $accounting();
        } catch (OneCRejectedException $exception) {
            if ($configuration !== null || ! in_array($exception->getCode(), [400, 404], true) || ! $this->isUnf($client)) {
                throw $exception;
            }

            return $unf();
        }
    }

    private function isUnf(OneCClient $client): bool
    {
        try {
            return OneCConfiguration::detect($this->schema->load($client)) === OneCConfiguration::Unf;
        } catch (OneCException) {
            return false;
        }
    }
}
