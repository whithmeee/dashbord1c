<?php

namespace App\Services\Receivables;

use App\Exceptions\OneCRejectedException;
use App\Services\OneCClient;
use Carbon\CarbonImmutable;

final class UnfSettlementBalances
{
    private const REGISTER = 'AccumulationRegister_РасчетыСПокупателями';

    public function read(OneCClient $client, CarbonImmutable $asOf): array
    {
        $period = $asOf->addDay()->format('Y-m-d\T00:00:00');
        $dimensions = rawurlencode("'Организация,Контрагент,Договор,ТипРасчетов'");
        $rows = $client->fetchAll(self::REGISTER, [
            '$select' => 'Организация_Key,Контрагент_Key,Договор_Key,ТипРасчетов,СуммаРегBalance',
        ], (int) config('services.onec.query_max_pages'), "/Balance(Period=datetime'{$period}',Dimensions={$dimensions})");

        $balances = [];
        foreach ($rows as $row) {
            $type = $row['ТипРасчетов'] ?? null;
            if ($type === null) {
                throw new OneCRejectedException('Разрез долга и авансов УНФ недоступен.');
            }
            if (! in_array($type, ['Долг', 'Аванс'], true)) {
                continue;
            }

            $amount = $row['СуммаРегBalance'] ?? null;
            if (! is_numeric($amount) || ! isset($row['Контрагент_Key'], $row['Организация_Key']) || ! array_key_exists('Договор_Key', $row)) {
                throw new OneCRejectedException('УНФ вернула неполные остатки по покупателям.');
            }
            $balances[] = [
                'buyer' => $row['Контрагент_Key'],
                'organization' => $row['Организация_Key'],
                'contract' => $row['Договор_Key'] ?? '',
                'scope' => '',
                'debt' => $type === 'Долг' ? max(0, (float) $amount) : 0,
                'advance' => $type === 'Аванс' ? max(0, -(float) $amount) : 0,
            ];
        }

        return $balances;
    }
}
