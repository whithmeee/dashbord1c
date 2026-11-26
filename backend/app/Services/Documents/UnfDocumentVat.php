<?php

namespace App\Services\Documents;

use App\Exceptions\DocumentException;
use App\Services\OneCClient;
use Illuminate\Support\Facades\Cache;

class UnfDocumentVat
{
    public function prepare(OneCClient $client, array $data): array
    {
        $catalog = Cache::remember(
            $client->cacheKey('unf-vat-rates'),
            (int) config('services.onec.reference_cache_ttl'),
            fn (): array => $client->fetchAll('Catalog_СтавкиНДС', [
                '$select' => 'Ref_Key,Ставка,НеОблагается,Расчетная,Predefined',
                '$filter' => 'DeletionMark eq false',
            ]),
        );
        $rows = [];
        $taxed = false;
        foreach ($data['items'] as $item) {
            $rate = $this->rate($item['vat_rate'], $data['vat_total']);
            $taxed = $taxed || $rate !== null;
            $factor = 1 + ($rate ?? 0) / 100;
            $gross = $item['amount'];
            $net = round($gross / $factor, 2);
            $rows[] = [
                'key' => $this->findRate($catalog, $rate),
                'price' => round($item['price'] / $factor, 4),
                'net' => $net,
                'amount' => round($gross - $net, 2),
            ];
        }

        if ($data['vat_total'] > 0 && abs($data['vat_total'] - array_sum(array_column($rows, 'amount'))) > 0.011) {
            throw new DocumentException('Сумма НДС по ставкам строк не совпадает с НДС документа.');
        }

        return ['taxation' => $taxed ? 'ОблагаетсяНДС' : 'НеОблагаетсяНДС', 'rows' => $rows];
    }

    private function rate(string $text, float $vatTotal): ?float
    {
        $normalized = mb_strtolower(trim($text));
        if (in_array($normalized, ['без ндс', 'безндс', 'не облагается'], true) || ($normalized === '' && $vatTotal === 0.0)) {
            return null;
        }
        if (preg_match('/^(\d+(?:[.,]\d+)?)\s*%?$/u', $normalized, $matches) !== 1) {
            throw new DocumentException('Проверьте ставку НДС в каждой строке документа.');
        }

        return (float) str_replace(',', '.', $matches[1]);
    }

    private function findRate(array $catalog, ?float $rate): string
    {
        $matches = array_filter($catalog, function (array $row) use ($rate): bool {
            if (empty($row['Ref_Key']) || ($row['Расчетная'] ?? false) === true) {
                return false;
            }

            return $rate === null
                ? ($row['НеОблагается'] ?? false) === true
                : ($row['НеОблагается'] ?? false) === false && isset($row['Ставка']) && (float) $row['Ставка'] === $rate;
        });
        $predefined = array_filter($matches, fn (array $row): bool => ($row['Predefined'] ?? false) === true);
        $matches = $predefined === [] ? $matches : $predefined;
        if (count($matches) !== 1) {
            $label = $rate === null ? 'Без НДС' : "{$rate}%";
            throw new DocumentException("В УНФ не удалось однозначно подобрать ставку НДС «{$label}».");
        }

        return (string) reset($matches)['Ref_Key'];
    }
}
