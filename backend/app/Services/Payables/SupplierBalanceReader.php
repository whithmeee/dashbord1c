<?php

namespace App\Services\Payables;

use App\Exceptions\OneCRejectedException;
use App\Services\OneCClient;
use App\Services\OneCConfiguration;
use App\Services\Receivables\AccountingSettlementBalances;
use App\Services\Receivables\UnfSettlementBalances;
use Carbon\CarbonImmutable;

final class SupplierBalanceReader
{
    public function __construct(
        private readonly AccountingSettlementBalances $accounting,
        private readonly UnfSettlementBalances $unf,
    ) {}

    public function configuration(array $schema): OneCConfiguration
    {
        return OneCConfiguration::detect($schema)
            ?? throw new OneCRejectedException('Не удалось определить конфигурацию 1С. Поддерживаются УНФ и Бухгалтерия предприятия.');
    }

    public function read(OneCClient $client, array $schema, CarbonImmutable $date, bool $documents = false): array
    {
        $source = match ($this->configuration($schema)) {
            OneCConfiguration::Unf => $this->unf,
            OneCConfiguration::Accounting => $this->accounting,
        };

        return $source->read($client, $date, suppliers: true, documents: $documents);
    }
}
