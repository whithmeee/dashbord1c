<?php

namespace App\Services;

use App\Exceptions\OneCException;
use App\Exceptions\OneCRejectedException;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

class SalesRegisterProducts
{
    private const REGISTER = 'AccumulationRegister_Продажи';

    private const RUBLE_CODE = '643';

    private const GUID = '/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/iD';

    private const CACHE_SECONDS = 600;

    public function __construct(private readonly OneCSchemaIndex $schemaIndex) {}

    /**
     * @return array<string, BigDecimal>|null
     */
    public function totals(OneCClient $client, CarbonImmutable $from, CarbonImmutable $to, string $currency): ?array
    {
        $schema = $this->schemaIndex->load($client);
        $fields = $schema[self::REGISTER.'_RecordType'] ?? [];

        if (! isset($schema[self::REGISTER], $fields['Номенклатура_Key'], $fields['Сумма']) || ! $this->isRuble($client, $currency)) {
            return null;
        }

        $key = $client->cacheKey("sales-register-products:v1:{$from->toDateString()}:{$to->toDateString()}");

        try {
            $amounts = Cache::remember($key, self::CACHE_SECONDS, fn (): array => $this->read($client, $from, $to));
        } catch (OneCRejectedException) {
            return null;
        }

        return array_map(fn (string $amount): BigDecimal => SalesChanges::amount($amount), $amounts);
    }

    /**
     * @return array<string, string>
     */
    private function read(OneCClient $client, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $dimensions = rawurlencode("'Номенклатура'");
        $rows = $client->fetchAll(
            self::REGISTER,
            ['$select' => 'Номенклатура_Key,СуммаTurnover'],
            (int) config('services.onec.query_aggregate_max_pages'),
            "/Turnovers(StartPeriod=datetime'{$from->format('Y-m-d\T00:00:00')}',EndPeriod=datetime'{$to->format('Y-m-d\T23:59:59')}',Dimensions={$dimensions})",
        );
        $zero = SalesChanges::amount(0);
        $amounts = [];

        foreach ($rows as $row) {
            $key = (string) ($row['Номенклатура_Key'] ?? '');
            $amounts[$key] = ($amounts[$key] ?? $zero)->plus(SalesChanges::amount($row['СуммаTurnover'] ?? 0));
        }

        return array_map('strval', $amounts);
    }

    private function isRuble(OneCClient $client, string $currency): bool
    {
        if (preg_match(self::GUID, $currency) !== 1) {
            return false;
        }

        try {
            $code = Cache::remember(
                $client->cacheKey("currency-code:{$currency}"),
                (int) config('services.onec.reference_cache_ttl'),
                fn (): string => (string) ($client->fetchTop('Catalog_Валюты', ['$filter' => "Ref_Key eq guid'{$currency}'", '$select' => 'Code'], 1)[0]['Code'] ?? ''),
            );
        } catch (OneCException) {
            return false;
        }

        return $code === self::RUBLE_CODE;
    }
}
